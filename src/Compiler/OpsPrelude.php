<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude Ops natif : SSH, gestion Linux et inventaire système.
 *
 * Portée volontairement limitée au système (Linux d’abord) : les classes
 * Network, cloud, Docker, Kubernetes, bases de données et serveurs web de la
 * bibliothèque d’origine ne sont pas incluses.
 */
final class OpsPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Ops;

        use RuntimeException;

        class OpsException extends RuntimeException
        {
        }

        class ConnectionException extends OpsException
        {
        }

        class AuthenticationException extends OpsException
        {
        }

        class ExecutionException extends OpsException
        {
        }

        class RemoteCommandOutput
        {
            private string $stdout;
            private string $stderr;
            private int $exitCode;

            public function __construct(string $stdout, string $stderr, int $exitCode)
            {
                $this->stdout = $stdout;
                $this->stderr = $stderr;
                $this->exitCode = $exitCode;
            }

            public function getStdout(): string
            {
                return $this->stdout;
            }

            public function getStderr(): string
            {
                return $this->stderr;
            }

            public function getExitCode(): int
            {
                return $this->exitCode;
            }

            public function isSuccessful(): bool
            {
                return $this->exitCode === 0;
            }

            public function failed(): bool
            {
                return !$this->isSuccessful();
            }

            public function getTrimmedOutput(): string
            {
                return trim($this->stdout);
            }

            public function contains(string $needle): bool
            {
                return str_contains($this->stdout, $needle)
                    || str_contains($this->stderr, $needle);
            }

            public function throwIfFailed(): void
            {
                if ($this->failed()) {
                    $message = $this->stderr;

                    if ($message === '') {
                        $message = 'commande échouée (code ' . strval($this->exitCode) . ')';
                    }

                    throw new ExecutionException(trim($message));
                }
            }
        }

        abstract class AbstractOps
        {
            private int $sshPort;
            private int $sshTimeout;
            private string $host;
            private string $username;
            private string $password;
            private string $privateKey;
            private string $publicKey;
            private string $authMode;
            private int $handle;
            private bool $connected;

            public function __construct()
            {
                $this->sshPort = 22;
                $this->sshTimeout = 30;
                $this->host = '';
                $this->username = '';
                $this->password = '';
                $this->privateKey = '';
                $this->publicKey = '';
                $this->authMode = 'password';
                $this->handle = 0;
                $this->connected = false;
            }

            public function setHost(string $host): AbstractOps
            {
                if ($host === '') {
                    throw new OpsException('hôte vide');
                }

                $this->host = $host;

                return $this;
            }

            public function setSshPort(int $port): AbstractOps
            {
                if ($port < 1 || $port > 65535) {
                    throw new OpsException('port SSH invalide : ' . strval($port));
                }

                $this->sshPort = $port;

                return $this;
            }

            public function setSshTimeout(int $seconds): AbstractOps
            {
                if ($seconds < 1) {
                    $seconds = 1;
                }

                $this->sshTimeout = $seconds;

                return $this;
            }

            public function setCredentials(string $username, string $password): AbstractOps
            {
                if ($username === '') {
                    throw new OpsException('utilisateur vide');
                }

                $this->username = $username;
                $this->password = $password;
                $this->authMode = 'password';

                return $this;
            }

            public function setRsaAuthentication(
                string $username,
                string $privateKey,
                string $publicKey
            ): AbstractOps {
                if ($username === '') {
                    throw new OpsException('utilisateur vide');
                }

                if ($privateKey === '' || $publicKey === '') {
                    throw new OpsException('clés RSA incomplètes');
                }

                $this->username = $username;
                $this->privateKey = $privateKey;
                $this->publicKey = $publicKey;
                $this->authMode = 'key';

                return $this;
            }

            public function openConnection(): void
            {
                if ($this->host === '') {
                    throw new ConnectionException('hôte non défini');
                }

                if ($this->username === '') {
                    throw new ConnectionException('utilisateur non défini');
                }

                $handle = ssh2_connect($this->host, $this->sshPort);

                if ($handle === 0) {
                    throw new ConnectionException(
                        'connexion SSH impossible : ' . ssh2_error(0)
                    );
                }

                $authenticated = false;

                if ($this->authMode === 'key') {
                    $authenticated = ssh2_auth_pubkey_file(
                        $handle,
                        $this->username,
                        $this->publicKey,
                        $this->privateKey,
                        ''
                    );
                } else {
                    $authenticated = ssh2_auth_password(
                        $handle,
                        $this->username,
                        $this->password
                    );
                }

                if (!$authenticated) {
                    $error = ssh2_error($handle);
                    ssh2_disconnect($handle);
                    throw new AuthenticationException(
                        'authentification SSH refusée : ' . $error
                    );
                }

                $this->handle = $handle;
                $this->connected = true;
            }

            public function closeConnection(): void
            {
                if ($this->connected) {
                    ssh2_disconnect($this->handle);
                    $this->handle = 0;
                    $this->connected = false;
                }
            }

            public function isConnected(): bool
            {
                return $this->connected;
            }

            public function remoteExec(string $command): RemoteCommandOutput
            {
                if (!$this->connected) {
                    throw new ExecutionException('non connecté : appelez openConnection()');
                }

                $result = ssh2_exec_result($this->handle, $command);

                return new RemoteCommandOutput(
                    $result['stdout'],
                    $result['stderr'],
                    intval($result['exit_code'])
                );
            }

            protected function executeWithSudo(string $command): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'sudo -n bash -lc ' . self::escapeShellArgument($command)
                );
            }

            protected function executeWithSudoPassword(
                string $command,
                string $password
            ): RemoteCommandOutput {
                $encoded = base64_encode($password);
                $path = '/tmp/._sudo_' . ops_token();
                $quotedPath = self::escapeShellArgument($path);
                $script = 'echo ' . self::escapeShellArgument($encoded)
                    . ' | base64 --decode > ' . $quotedPath
                    . ' && chmod 400 ' . $quotedPath
                    . ' && sudo -S bash -lc ' . self::escapeShellArgument($command)
                    . ' < ' . $quotedPath
                    . '; __rc=$?; rm -f ' . $quotedPath . '; exit $__rc';

                return $this->remoteExec($script);
            }

            protected static function escapeShellArgument(string $argument): string
            {
                return shell_escape($argument);
            }
        }

        abstract class AbstractLinuxOps extends AbstractOps
        {
            abstract public function installPackage(string $package): RemoteCommandOutput;

            abstract public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput;

            abstract public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput;

            abstract public function uninstallPackage(string $package): RemoteCommandOutput;

            abstract public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput;

            abstract public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput;

            abstract public function upgradePackages(): RemoteCommandOutput;

            abstract public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput;

            abstract public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput;

            public function readFile(string $path): RemoteCommandOutput
            {
                return $this->remoteExec('cat ' . self::escapeShellArgument($path));
            }

            public function writeFile(string $path, string $content): RemoteCommandOutput
            {
                $encoded = base64_encode($content);

                return $this->remoteExec(
                    'echo ' . self::escapeShellArgument($encoded)
                    . ' | base64 --decode > ' . self::escapeShellArgument($path)
                );
            }

            public function writeFileWithPrivilege(
                string $path,
                string $content,
                string $sudoPassword
            ): RemoteCommandOutput {
                $encoded = base64_encode($content);
                $command = 'echo ' . self::escapeShellArgument($encoded)
                    . ' | base64 --decode > ' . self::escapeShellArgument($path);

                return $this->executeWithSudoPassword($command, $sudoPassword);
            }

            public function copyFile(
                string $source,
                string $destination
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'cp -p ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination)
                );
            }

            public function copyFileWithPrivilege(
                string $source,
                string $destination,
                string $sudoPassword
            ): RemoteCommandOutput {
                $command = 'cp -p ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination);

                return $this->executeWithSudoPassword($command, $sudoPassword);
            }

            public function moveFile(
                string $source,
                string $destination
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'mv ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination)
                );
            }

            public function moveFileWithPrivilege(
                string $source,
                string $destination,
                string $sudoPassword
            ): RemoteCommandOutput {
                $command = 'mv ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination);

                return $this->executeWithSudoPassword($command, $sudoPassword);
            }

            public function removeFile(string $path): RemoteCommandOutput
            {
                return $this->remoteExec('rm -rf ' . self::escapeShellArgument($path));
            }

            public function removeFileWithPrivilege(
                string $path,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'rm -rf ' . self::escapeShellArgument($path),
                    $sudoPassword
                );
            }

            public function makeDirectory(
                string $path,
                string $mode
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'mkdir -p -m ' . self::escapeShellArgument($mode)
                    . ' ' . self::escapeShellArgument($path)
                );
            }

            public function makeDirectoryDefault(string $path): RemoteCommandOutput
            {
                return $this->makeDirectory($path, '0755');
            }

            public function makeDirectoryWithPrivilege(
                string $path,
                string $mode,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'mkdir -p -m ' . self::escapeShellArgument($mode)
                    . ' ' . self::escapeShellArgument($path),
                    $sudoPassword
                );
            }

            public function changePermissions(
                string $path,
                string $mode
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'chmod ' . self::escapeShellArgument($mode)
                    . ' ' . self::escapeShellArgument($path)
                );
            }

            public function changePermissionsWithPrivilege(
                string $path,
                string $mode,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'chmod ' . self::escapeShellArgument($mode)
                    . ' ' . self::escapeShellArgument($path),
                    $sudoPassword
                );
            }

            public function changeOwner(
                string $path,
                string $owner,
                string $group
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'chown ' . self::escapeShellArgument($owner . ':' . $group)
                    . ' ' . self::escapeShellArgument($path)
                );
            }

            public function changeOwnerUser(
                string $path,
                string $owner
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'chown ' . self::escapeShellArgument($owner)
                    . ' ' . self::escapeShellArgument($path)
                );
            }

            public function changeOwnerWithPrivilege(
                string $path,
                string $owner,
                string $group,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'chown ' . self::escapeShellArgument($owner . ':' . $group)
                    . ' ' . self::escapeShellArgument($path),
                    $sudoPassword
                );
            }

            public function listProcesses(): RemoteCommandOutput
            {
                return $this->remoteExec('ps -ef');
            }

            public function listProcessesFiltered(string $filter): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'ps -ef | grep -E ' . self::escapeShellArgument($filter)
                    . ' | grep -v grep || true'
                );
            }

            public function killProcess(int $pid): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'kill -15 ' . self::escapeShellArgument(strval($pid))
                );
            }

            public function killProcessByName(string $name): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'pkill -f ' . self::escapeShellArgument($name)
                );
            }

            public function getTopProcesses(int $count): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'ps -eo pid,comm,%cpu,%mem --sort=-%cpu | head -n '
                    . self::escapeShellArgument(strval($count))
                );
            }

            public function readLogFile(string $path, int $lines): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'tail -n ' . self::escapeShellArgument(strval($lines))
                    . ' ' . self::escapeShellArgument($path)
                );
            }

            public function readJournalLog(
                string $unit,
                int $lines
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'journalctl -u ' . self::escapeShellArgument($unit)
                    . ' -n ' . self::escapeShellArgument(strval($lines))
                    . ' --no-pager'
                );
            }

            public function systemctl(
                string $service,
                string $action
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'systemctl ' . self::escapeShellArgument($action)
                    . ' ' . self::escapeShellArgument($service)
                );
            }

            public function systemctlWithPrivilege(
                string $service,
                string $action,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'systemctl ' . self::escapeShellArgument($action)
                    . ' ' . self::escapeShellArgument($service),
                    $sudoPassword
                );
            }

            public function systemctlWithPrivilegeNoPwd(
                string $service,
                string $action
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'systemctl ' . self::escapeShellArgument($action)
                    . ' ' . self::escapeShellArgument($service)
                );
            }

            public function addUser(
                string $username,
                string $password
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'useradd -m -s /bin/bash ' . self::escapeShellArgument($username)
                    . ' && echo ' . self::escapeShellArgument($username . ':' . $password)
                    . ' | chpasswd'
                );
            }

            public function addUserInGroup(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'useradd -m -s /bin/bash ' . self::escapeShellArgument($username)
                    . ' -g ' . self::escapeShellArgument($group)
                    . ' && echo ' . self::escapeShellArgument($username . ':' . $password)
                    . ' | chpasswd'
                );
            }

            public function addUserWithPrivilege(
                string $username,
                string $password,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'useradd -m -s /bin/bash ' . self::escapeShellArgument($username)
                    . ' && echo ' . self::escapeShellArgument($username . ':' . $password)
                    . ' | chpasswd',
                    $sudoPassword
                );
            }

            public function deleteUser(string $username): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'userdel -r ' . self::escapeShellArgument($username)
                );
            }

            public function deleteUserWithPrivilege(
                string $username,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'userdel -r ' . self::escapeShellArgument($username),
                    $sudoPassword
                );
            }

            public function changePassword(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'echo ' . self::escapeShellArgument($username . ':' . $newPassword)
                    . ' | chpasswd'
                );
            }

            public function changePasswordWithPrivilege(
                string $username,
                string $newPassword,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'echo ' . self::escapeShellArgument($username . ':' . $newPassword)
                    . ' | chpasswd',
                    $sudoPassword
                );
            }

            public function getNetworkInterfaces(): RemoteCommandOutput
            {
                return $this->remoteExec('ip addr show || ifconfig -a');
            }

            public function getRoutingTable(): RemoteCommandOutput
            {
                return $this->remoteExec('ip route show || netstat -rn');
            }

            public function addNetworkRoute(
                string $destination,
                string $gateway,
                string $device
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'ip route add ' . self::escapeShellArgument($destination)
                    . ' via ' . self::escapeShellArgument($gateway)
                    . ' dev ' . self::escapeShellArgument($device)
                );
            }

            public function addNetworkRouteSimple(
                string $destination,
                string $gateway
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'ip route add ' . self::escapeShellArgument($destination)
                    . ' via ' . self::escapeShellArgument($gateway)
                );
            }

            public function getFirewallStatus(): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'if command -v ufw >/dev/null 2>&1; then ufw status verbose; '
                    . 'elif command -v firewall-cmd >/dev/null 2>&1; '
                    . 'then firewall-cmd --state; '
                    . 'else echo "No supported firewall manager found."; exit 1; fi'
                );
            }

            public function enableFirewall(): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'if command -v ufw >/dev/null 2>&1; then ufw --force enable; '
                    . 'elif command -v firewall-cmd >/dev/null 2>&1; '
                    . 'then firewall-cmd --set-default-zone=public; firewall-cmd --reload; '
                    . 'else echo "No supported firewall manager found."; exit 1; fi'
                );
            }

            public function disableFirewall(): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'if command -v ufw >/dev/null 2>&1; then ufw disable; '
                    . 'elif command -v firewall-cmd >/dev/null 2>&1; '
                    . 'then firewall-cmd --panic-off; firewall-cmd --reload; '
                    . 'else echo "No supported firewall manager found."; exit 1; fi'
                );
            }

            public function addFirewallRule(
                string $port,
                string $protocol
            ): RemoteCommandOutput {
                $rule = $port . '/' . $protocol;

                return $this->executeWithSudo(
                    'if command -v ufw >/dev/null 2>&1; then '
                    . 'ufw allow ' . self::escapeShellArgument($rule) . '; '
                    . 'elif command -v firewall-cmd >/dev/null 2>&1; then '
                    . 'firewall-cmd --permanent --add-port='
                    . self::escapeShellArgument($rule)
                    . ' && firewall-cmd --reload; '
                    . 'else echo "No supported firewall manager found."; exit 1; fi'
                );
            }

            public function addFirewallRuleTcp(string $port): RemoteCommandOutput
            {
                return $this->addFirewallRule($port, 'tcp');
            }

            public function getSelinuxStatus(): RemoteCommandOutput
            {
                return $this->remoteExec('getenforce || true');
            }

            public function setSelinuxMode(string $mode): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'setenforce ' . self::escapeShellArgument($mode)
                );
            }

            public function getAppArmorStatus(): RemoteCommandOutput
            {
                return $this->remoteExec('apparmor_status || true');
            }

            public function enforceAppArmorProfile(string $profile): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'aa-enforce ' . self::escapeShellArgument($profile)
                );
            }
        }

        abstract class AptOps extends AbstractLinuxOps
        {
            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'apt install -y ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'apt install -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'apt install -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'apt remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'apt remove -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'apt remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('apt update && apt upgrade -y');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'apt update && apt upgrade -y',
                    $sudoPassword
                );
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('apt update && apt upgrade -y');
            }
        }

        class UbuntuOps extends AptOps
        {
        }

        class DebianOps extends AptOps
        {
        }

        class LinuxMintOps extends AptOps
        {
        }

        class ZorinOps extends AptOps
        {
        }

        abstract class YumOps extends AbstractLinuxOps
        {
            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'yum install -y ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'yum install -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'yum install -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'yum remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'yum remove -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'yum remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('yum upgrade -y');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'yum upgrade -y',
                    $sudoPassword
                );
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('yum upgrade -y');
            }
        }

        class RedhatOps extends YumOps
        {
        }

        class CentosOps extends YumOps
        {
        }

        abstract class DnfOps extends AbstractLinuxOps
        {
            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'dnf install -y ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'dnf install -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'dnf install -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'dnf remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'dnf remove -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'dnf remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('dnf upgrade -y');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'dnf upgrade -y',
                    $sudoPassword
                );
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('dnf upgrade -y');
            }
        }

        class RockyOps extends DnfOps
        {
        }

        class FedoraOps extends DnfOps
        {
        }

        abstract class ZypperOps extends AbstractLinuxOps
        {
            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'zypper install -y ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'zypper install -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'zypper install -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'zypper remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'zypper remove -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'zypper remove -y ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('zypper refresh && zypper update -y');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'zypper refresh && zypper update -y',
                    $sudoPassword
                );
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('zypper refresh && zypper update -y');
            }
        }

        class SuseOps extends ZypperOps
        {
        }

        class SystemOps extends AbstractOps
        {
            public function getCpuInfo(): RemoteCommandOutput
            {
                return $this->remoteExec('cat /proc/cpuinfo');
            }

            public function getMemoryInfo(): RemoteCommandOutput
            {
                return $this->remoteExec('free -m');
            }

            public function getDiskUsage(): RemoteCommandOutput
            {
                return $this->remoteExec('df -h');
            }

            public function getOsInfo(): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'cat /etc/os-release 2>/dev/null || cat /etc/*release 2>/dev/null'
                );
            }

            public function getKernelVersion(): RemoteCommandOutput
            {
                return $this->remoteExec('uname -r');
            }

            public function getUptime(): RemoteCommandOutput
            {
                return $this->remoteExec('uptime');
            }

            public function getHostname(): RemoteCommandOutput
            {
                return $this->remoteExec('hostname');
            }

            public function getRunningServices(): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'systemctl list-units --type=service --state=running --no-pager'
                );
            }

            public function getInstalledPackages(int $limit): RemoteCommandOutput
            {
                return $this->remoteExec(
                    '(dpkg -l 2>/dev/null || rpm -qa 2>/dev/null) | tail -n '
                    . self::escapeShellArgument(strval($limit))
                );
            }

            public function getInstalledPackagesAll(): RemoteCommandOutput
            {
                return $this->remoteExec('dpkg -l 2>/dev/null || rpm -qa 2>/dev/null');
            }

            public function getNetworkConnections(): RemoteCommandOutput
            {
                return $this->remoteExec('ss -tuln');
            }

            public function getLoggedInUsers(): RemoteCommandOutput
            {
                return $this->remoteExec('who');
            }

            public function getDnsResolution(string $hostname): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'dig ' . self::escapeShellArgument($hostname)
                    . ' +short 2>/dev/null || nslookup '
                    . self::escapeShellArgument($hostname) . ' 2>/dev/null'
                );
            }

            public function getProcessListAll(): RemoteCommandOutput
            {
                return $this->remoteExec('ps aux');
            }

            public function getProcessListFiltered(string $filter): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'ps aux | grep ' . self::escapeShellArgument($filter)
                );
            }

            public function getDiskUsageByDirectory(string $path): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'du -sh ' . self::escapeShellArgument($path) . '/*'
                );
            }

            public function getFileSystemType(string $path): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'df -T ' . self::escapeShellArgument($path) . ' | tail -1'
                );
            }

            public function getEnvironmentVariables(): RemoteCommandOutput
            {
                return $this->remoteExec('env');
            }

            public function getListeningPorts(): RemoteCommandOutput
            {
                return $this->remoteExec('ss -tlnp');
            }

            public function getPartitionTable(): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'lsblk -o NAME,SIZE,TYPE,MOUNTPOINT,FSTYPE'
                );
            }

            public function getLoadAverage(): RemoteCommandOutput
            {
                return $this->remoteExec('cat /proc/loadavg');
            }
        }
        PHP;
}
