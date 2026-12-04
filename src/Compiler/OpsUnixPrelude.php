<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude Ops Unix : gestion BSD et macOS via SSH.
 *
 * Les traits de la bibliothèque d’origine sont aplatis en méthodes de classe
 * pour rester dans le sous-ensemble PHP natif.
 */
final class OpsUnixPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Ops;

        use InvalidArgumentException;

        abstract class AbstractBsdOps extends AbstractOps
        {
            abstract public function getDistribution(): string;

            public function getBsdVersion(): RemoteCommandOutput
            {
                return $this->remoteExec('uname -sr');
            }

            public function readFile(string $path): RemoteCommandOutput
            {
                return $this->remoteExec('cat ' . self::escapeShellArgument($path));
            }

            public function writeFile(string $path, string $content): RemoteCommandOutput
            {
                $encoded = base64_encode($content);

                return $this->remoteExec(
                    'echo ' . self::escapeShellArgument($encoded)
                    . ' | base64 -d > ' . self::escapeShellArgument($path)
                );
            }

            public function writeFileWithPrivilege(
                string $path,
                string $content,
                string $sudoPassword
            ): RemoteCommandOutput {
                $encoded = base64_encode($content);
                $command = 'echo ' . self::escapeShellArgument($encoded)
                    . ' | base64 -d > ' . self::escapeShellArgument($path);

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
                return $this->executeWithSudoPassword(
                    'cp -p ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination),
                    $sudoPassword
                );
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
                return $this->executeWithSudoPassword(
                    'mv ' . self::escapeShellArgument($source)
                    . ' ' . self::escapeShellArgument($destination),
                    $sudoPassword
                );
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

            public function getService(string $serviceName): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'service ' . self::escapeShellArgument($serviceName) . ' status'
                );
            }

            public function manageService(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                $normalized = strtolower($action);

                if ($normalized !== 'start'
                    && $normalized !== 'stop'
                    && $normalized !== 'restart'
                    && $normalized !== 'status') {
                    throw new InvalidArgumentException(
                        'action de service non supportée : ' . $action
                    );
                }

                return $this->remoteExec(
                    'service ' . self::escapeShellArgument($serviceName)
                    . ' ' . self::escapeShellArgument($normalized)
                );
            }

            public function manageServiceWithPrivilege(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                return $this->manageService($serviceName, $action);
            }

            public function manageServiceWithPrivilegeNoPwd(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                return $this->manageService($serviceName, $action);
            }

            public function addUser(string $username, string $password): RemoteCommandOutput
            {
                $escapedUser = self::escapeShellArgument($username);
                $escapedPassword = self::escapeShellArgument($username . ':' . $password);
                $script = 'if command -v pw >/dev/null 2>&1; then '
                    . 'pw useradd -n ' . $escapedUser . ' -m -s /bin/sh && '
                    . 'echo ' . $escapedPassword . ' | chpasswd '
                    . 'elif command -v useradd >/dev/null 2>&1; then '
                    . 'useradd -m -s /bin/sh ' . $escapedUser . ' && '
                    . 'echo ' . $escapedPassword . ' | chpasswd '
                    . 'else echo "No supported user creation tool found."; exit 1; fi';

                return $this->remoteExec($script);
            }

            public function addUserInGroup(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                return $this->addUser($username, $password);
            }

            public function deleteUser(string $username): RemoteCommandOutput
            {
                $escapedUser = self::escapeShellArgument($username);
                $script = 'if command -v pw >/dev/null 2>&1; then '
                    . 'pw userdel -n ' . $escapedUser . ' -r '
                    . 'elif command -v userdel >/dev/null 2>&1; then '
                    . 'userdel -r ' . $escapedUser . ' '
                    . 'else echo "No supported user deletion tool found."; exit 1; fi';

                return $this->remoteExec($script);
            }

            public function changePassword(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                $escapedUser = self::escapeShellArgument($username);
                $escapedPassword = self::escapeShellArgument(
                    $username . ':' . $newPassword
                );
                $script = 'if command -v chpasswd >/dev/null 2>&1; then '
                    . 'echo ' . $escapedPassword . ' | chpasswd '
                    . 'elif command -v passwd >/dev/null 2>&1; then '
                    . 'printf "%s\n%s\n" '
                    . self::escapeShellArgument($newPassword) . ' '
                    . self::escapeShellArgument($newPassword)
                    . ' | passwd ' . $escapedUser . ' '
                    . 'else echo "No supported password management tool found."; exit 1; fi';

                return $this->remoteExec($script);
            }

            public function getNetworkInterfaces(): RemoteCommandOutput
            {
                return $this->remoteExec('ifconfig -a');
            }

            public function getRoutingTable(): RemoteCommandOutput
            {
                return $this->remoteExec('netstat -rn');
            }

            public function addNetworkRoute(
                string $destination,
                string $gateway,
                string $interface
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'route add -net ' . self::escapeShellArgument($destination)
                    . ' ' . self::escapeShellArgument($gateway)
                    . ' -iface ' . self::escapeShellArgument($interface)
                );
            }

            public function addNetworkRouteSimple(
                string $destination,
                string $gateway
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'route add -net ' . self::escapeShellArgument($destination)
                    . ' ' . self::escapeShellArgument($gateway)
                );
            }

            public function getFirewallStatus(): RemoteCommandOutput
            {
                return $this->remoteExec('pfctl -s info || true');
            }

            public function enableFirewall(): RemoteCommandOutput
            {
                return $this->executeWithSudo('pfctl -e');
            }

            public function disableFirewall(): RemoteCommandOutput
            {
                return $this->executeWithSudo('pfctl -d');
            }

            public function addFirewallRule(string $rule): RemoteCommandOutput
            {
                return $this->executeWithSudo(
                    'echo ' . self::escapeShellArgument($rule) . ' | pfctl -f -'
                );
            }

            protected function executeWithSudo(string $command): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'sudo -n sh -lc ' . self::escapeShellArgument($command)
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
                    . ' | base64 -d > ' . $quotedPath
                    . ' && chmod 400 ' . $quotedPath
                    . ' && sudo -S sh -lc ' . self::escapeShellArgument($command)
                    . ' < ' . $quotedPath
                    . '; __rc=$?; rm -f ' . $quotedPath . '; exit $__rc';

                return $this->remoteExec($script);
            }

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
        }

        class FreeBsdOps extends AbstractBsdOps
        {
            public function getDistribution(): string
            {
                return 'FreeBSD';
            }

            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'pkg install -y ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'pkg install -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'pkg install -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'pkg delete -y ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'pkg delete -y ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'pkg delete -y ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('pkg update && pkg upgrade -y');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'pkg update && pkg upgrade -y',
                    $sudoPassword
                );
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('pkg update && pkg upgrade -y');
            }
        }

        class OpenBsdOps extends AbstractBsdOps
        {
            public function getDistribution(): string
            {
                return 'OpenBSD';
            }

            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'pkg_add ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'pkg_add ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function installPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'pkg_add ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'pkg_delete ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package,
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword(
                    'pkg_delete ' . self::escapeShellArgument($package),
                    $sudoPassword
                );
            }

            public function uninstallPackageWithPrivilegeNoPwd(
                string $package
            ): RemoteCommandOutput {
                return $this->executeWithSudo(
                    'pkg_delete ' . self::escapeShellArgument($package)
                );
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('pkg_add -u');
            }

            public function upgradePackagesWithPrivilege(
                string $sudoPassword
            ): RemoteCommandOutput {
                return $this->executeWithSudoPassword('pkg_add -u', $sudoPassword);
            }

            public function upgradePackagesWithPrivilegeNoPwd(): RemoteCommandOutput
            {
                return $this->executeWithSudo('pkg_add -u');
            }
        }

        abstract class AbstractMacOsOps extends AbstractOps
        {
            public function getMacOsVersion(): RemoteCommandOutput
            {
                return $this->remoteExec('sw_vers -productVersion');
            }

            public function getService(string $serviceName): RemoteCommandOutput
            {
                $pattern = '^' . $serviceName . '[[:space:]]';

                return $this->remoteExec(
                    'brew services list | grep -E '
                    . self::escapeShellArgument($pattern) . ' || true'
                );
            }

            public function manageService(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                $normalized = strtolower($action);

                if ($normalized === 'status') {
                    return $this->getService($serviceName);
                }

                if ($normalized !== 'start'
                    && $normalized !== 'stop'
                    && $normalized !== 'restart') {
                    throw new InvalidArgumentException(
                        'action de service non supportée : ' . $action
                    );
                }

                return $this->remoteExec(
                    'brew services ' . self::escapeShellArgument($normalized)
                    . ' ' . self::escapeShellArgument($serviceName)
                );
            }

            public function manageServiceWithPrivilege(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                return $this->manageService($serviceName, $action);
            }

            public function manageServiceWithPrivilegeNoPwd(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                return $this->manageService($serviceName, $action);
            }

            public function addUser(
                string $username,
                string $password
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'sudo sysadminctl -addUser ' . self::escapeShellArgument($username)
                    . ' -password ' . self::escapeShellArgument($password)
                    . ' -home ' . self::escapeShellArgument('/Users/' . $username)
                    . ' -admin'
                );
            }

            public function addUserInGroup(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                if (strtolower($group) === 'admin') {
                    return $this->addUser($username, $password);
                }

                $command = 'sudo sysadminctl -addUser '
                    . self::escapeShellArgument($username)
                    . ' -password ' . self::escapeShellArgument($password)
                    . ' -home ' . self::escapeShellArgument('/Users/' . $username)
                    . ' && sudo dscl . -append /Groups/'
                    . self::escapeShellArgument($group)
                    . ' GroupMembership ' . self::escapeShellArgument($username);

                return $this->remoteExec($command);
            }

            public function addUserWithPrivilege(
                string $username,
                string $password
            ): RemoteCommandOutput {
                return $this->addUser($username, $password);
            }

            public function deleteUser(string $username): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'sudo sysadminctl -deleteUser '
                    . self::escapeShellArgument($username)
                );
            }

            public function deleteUserWithPrivilege(string $username): RemoteCommandOutput
            {
                return $this->deleteUser($username);
            }

            public function changePassword(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                return $this->remoteExec(
                    'sudo sysadminctl -resetPasswordFor '
                    . self::escapeShellArgument($username)
                    . ' -newPassword ' . self::escapeShellArgument($newPassword)
                );
            }

            public function changePasswordWithPrivilege(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                return $this->changePassword($username, $newPassword);
            }

            public function installPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'brew install ' . self::escapeShellArgument($package)
                );
            }

            public function installPackageWithPrivilege(
                string $package
            ): RemoteCommandOutput {
                return $this->installPackage($package);
            }

            public function uninstallPackage(string $package): RemoteCommandOutput
            {
                return $this->remoteExec(
                    'brew uninstall ' . self::escapeShellArgument($package)
                );
            }

            public function uninstallPackageWithPrivilege(
                string $package
            ): RemoteCommandOutput {
                return $this->uninstallPackage($package);
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                return $this->remoteExec('brew update && brew upgrade');
            }

            public function upgradePackagesWithPrivilege(): RemoteCommandOutput
            {
                return $this->upgradePackages();
            }
        }

        class MacOsOps extends AbstractMacOsOps
        {
        }
        PHP;
}
