<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude Ops Windows : gestion via PowerShell-over-SSH.
 *
 * WinRM n’est pas encore porté ; cette couche utilise le même transport SSH
 * que Linux/BSD/macOS et exécute PowerShell sur l’hôte Windows.
 */
final class OpsWindowsPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Ops;

        use InvalidArgumentException;

        abstract class AbstractWindowsOps extends AbstractOps
        {
            public function getWindowsVersion(): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-CimInstance Win32_OperatingSystem | Select-Object Caption, Version, BuildNumber | ConvertTo-Json -Compress'
                ));
            }

            public function getService(string $serviceName): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-Service -Name ' . self::escapePowerShellArgument($serviceName)
                    . ' | Select-Object Name, DisplayName, Status | ConvertTo-Json -Compress'
                ));
            }

            public function getServiceWithPrivilege(string $serviceName): RemoteCommandOutput
            {
                return $this->getService($serviceName);
            }

            public function manageService(
                string $serviceName,
                string $action
            ): RemoteCommandOutput {
                $normalized = strtolower($action);
                $safeService = self::escapePowerShellArgument($serviceName);
                $safeAction = self::escapePowerShellArgument($normalized);
                $script = 'switch (' . $safeAction . ') {'
                    . "'start' { Start-Service -Name " . $safeService
                    . '; Get-Service -Name ' . $safeService . ' | Select-Object Name, Status }'
                    . "'stop' { Stop-Service -Name " . $safeService
                    . '; Get-Service -Name ' . $safeService . ' | Select-Object Name, Status }'
                    . "'restart' { Restart-Service -Name " . $safeService
                    . '; Get-Service -Name ' . $safeService . ' | Select-Object Name, Status }'
                    . "'status' { Get-Service -Name " . $safeService
                    . ' | Select-Object Name, Status }'
                    . "default { Write-Error 'Unsupported action: ' + " . $safeAction
                    . '; exit 1 } }';

                return $this->remoteExec($this->toPowerShellCommand($script));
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
                return $this->addUserBuild($username, $password, '');
            }

            public function addUserInGroup(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                return $this->addUserBuild($username, $password, $group);
            }

            public function addUserWithPrivilege(
                string $username,
                string $password
            ): RemoteCommandOutput {
                return $this->addUser($username, $password);
            }

            public function addUserInGroupWithPrivilege(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                return $this->addUserInGroup($username, $password, $group);
            }

            private function addUserBuild(
                string $username,
                string $password,
                string $group
            ): RemoteCommandOutput {
                $safeUsername = self::escapePowerShellArgument($username);
                $safePassword = self::escapePowerShellArgument($password);
                $script = 'New-LocalUser -Name ' . $safeUsername
                    . ' -Password (ConvertTo-SecureString ' . $safePassword
                    . ' -AsPlainText -Force)'
                    . ' -PasswordNeverExpires:$true -UserMayNotChangePassword:$false';

                if ($group !== '') {
                    $script = $script
                        . ' ; Add-LocalGroupMember -Group '
                        . self::escapePowerShellArgument($group)
                        . ' -Member ' . $safeUsername;
                }

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function deleteUser(string $username): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Remove-LocalUser -Name '
                    . self::escapePowerShellArgument($username) . ' -Force'
                ));
            }

            public function deleteUserWithPrivilege(string $username): RemoteCommandOutput
            {
                return $this->deleteUser($username);
            }

            public function changePassword(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Set-LocalUser -Name ' . self::escapePowerShellArgument($username)
                    . ' -Password (ConvertTo-SecureString '
                    . self::escapePowerShellArgument($newPassword)
                    . ' -AsPlainText -Force)'
                ));
            }

            public function changePasswordWithPrivilege(
                string $username,
                string $newPassword
            ): RemoteCommandOutput {
                return $this->changePassword($username, $newPassword);
            }

            public function joinDomain(
                string $domain,
                string $credentialUser,
                string $credentialPassword
            ): RemoteCommandOutput {
                return $this->joinDomainBuild(
                    $domain,
                    $credentialUser,
                    $credentialPassword,
                    ''
                );
            }

            public function joinDomainWithOu(
                string $domain,
                string $credentialUser,
                string $credentialPassword,
                string $ou
            ): RemoteCommandOutput {
                return $this->joinDomainBuild(
                    $domain,
                    $credentialUser,
                    $credentialPassword,
                    $ou
                );
            }

            private function joinDomainBuild(
                string $domain,
                string $credentialUser,
                string $credentialPassword,
                string $ou
            ): RemoteCommandOutput {
                $script = '$pass = ConvertTo-SecureString '
                    . self::escapePowerShellArgument($credentialPassword)
                    . ' -AsPlainText -Force; '
                    . '$cred = New-Object System.Management.Automation.PSCredential('
                    . self::escapePowerShellArgument($credentialUser) . ', $pass); '
                    . 'Add-Computer -DomainName '
                    . self::escapePowerShellArgument($domain)
                    . ' -Credential $cred -Restart:$false';

                if ($ou !== '') {
                    $script = $script . ' -OUPath '
                        . self::escapePowerShellArgument($ou);
                }

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function createAdUser(
                string $samAccountName,
                string $displayName,
                string $password
            ): RemoteCommandOutput {
                return $this->createAdUserBuild(
                    $samAccountName,
                    $displayName,
                    $password,
                    ''
                );
            }

            public function createAdUserInOu(
                string $samAccountName,
                string $displayName,
                string $password,
                string $ouPath
            ): RemoteCommandOutput {
                return $this->createAdUserBuild(
                    $samAccountName,
                    $displayName,
                    $password,
                    $ouPath
                );
            }

            private function createAdUserBuild(
                string $samAccountName,
                string $displayName,
                string $password,
                string $ouPath
            ): RemoteCommandOutput {
                $script = 'Import-Module ActiveDirectory; '
                    . 'New-ADUser -Name ' . self::escapePowerShellArgument($displayName)
                    . ' -SamAccountName '
                    . self::escapePowerShellArgument($samAccountName)
                    . ' -AccountPassword (ConvertTo-SecureString '
                    . self::escapePowerShellArgument($password)
                    . ' -AsPlainText -Force) -Enabled $true';

                if ($ouPath !== '') {
                    $script = $script . ' -Path '
                        . self::escapePowerShellArgument($ouPath);
                }

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function addAdUserToGroup(
                string $samAccountName,
                string $groupName
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Import-Module ActiveDirectory; Add-ADGroupMember -Identity '
                    . self::escapePowerShellArgument($groupName)
                    . ' -Members '
                    . self::escapePowerShellArgument($samAccountName)
                ));
            }

            public function createOrganizationalUnit(
                string $ouName
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Import-Module ActiveDirectory; New-ADOrganizationalUnit -Name '
                    . self::escapePowerShellArgument($ouName)
                ));
            }

            public function createOrganizationalUnitInParent(
                string $ouName,
                string $parentDn
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Import-Module ActiveDirectory; New-ADOrganizationalUnit -Name '
                    . self::escapePowerShellArgument($ouName)
                    . ' -Path ' . self::escapePowerShellArgument($parentDn)
                ));
            }

            public function readFile(string $path): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-Content -Path ' . self::escapePowerShellArgument($path)
                    . ' -Raw | Out-String'
                ));
            }

            public function writeFile(string $path, string $content): RemoteCommandOutput
            {
                $encoded = base64_encode($content);
                $script = '$decoded = [System.Text.Encoding]::UTF8.GetString('
                    . '[System.Convert]::FromBase64String('
                    . self::escapePowerShellArgument($encoded) . ')); '
                    . 'Set-Content -Path ' . self::escapePowerShellArgument($path)
                    . ' -Value $decoded -Force';

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function copyFile(
                string $source,
                string $destination
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Copy-Item -Path ' . self::escapePowerShellArgument($source)
                    . ' -Destination ' . self::escapePowerShellArgument($destination)
                    . ' -Force'
                ));
            }

            public function moveFile(
                string $source,
                string $destination
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Move-Item -Path ' . self::escapePowerShellArgument($source)
                    . ' -Destination ' . self::escapePowerShellArgument($destination)
                    . ' -Force'
                ));
            }

            public function removeFile(string $path): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Remove-Item -Path ' . self::escapePowerShellArgument($path)
                    . ' -Recurse -Force'
                ));
            }

            public function getProcessesAll(): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-Process | Select-Object Id, ProcessName, CPU, WorkingSet | ConvertTo-Json -Compress'
                ));
            }

            public function getProcessesByName(string $name): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-Process -Name ' . self::escapePowerShellArgument($name)
                    . ' | Select-Object Id, ProcessName, CPU, WorkingSet | ConvertTo-Json -Compress'
                ));
            }

            public function killProcessById(int $pid): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Stop-Process -Id ' . self::escapePowerShellArgument(strval($pid))
                    . ' -Force'
                ));
            }

            public function killProcessByName(string $name): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-Process -Name ' . self::escapePowerShellArgument($name)
                    . ' | Stop-Process -Force'
                ));
            }

            public function getEventLog(
                string $logName,
                int $maxEvents
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-EventLog -LogName ' . self::escapePowerShellArgument($logName)
                    . ' -Newest ' . self::escapePowerShellArgument(strval($maxEvents))
                    . ' | ConvertTo-Json -Compress'
                ));
            }

            public function getEventLogDefault(): RemoteCommandOutput
            {
                return $this->getEventLog('Application', 100);
            }

            public function getWinEvent(
                string $query,
                int $maxEvents
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-WinEvent -FilterXPath ' . self::escapePowerShellArgument($query)
                    . ' -MaxEvents ' . self::escapePowerShellArgument(strval($maxEvents))
                    . ' | ConvertTo-Json -Compress'
                ));
            }

            public function getWinEventDefault(): RemoteCommandOutput
            {
                return $this->getWinEvent('*', 100);
            }

            public function getNetworkInterfaces(): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-NetIPAddress | Select-Object InterfaceAlias,IPAddress,PrefixLength,AddressFamily | ConvertTo-Json -Compress'
                ));
            }

            public function getNetworkRoutes(): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-NetRoute | Select-Object DestinationPrefix,NextHop,InterfaceAlias,RouteMetric | ConvertTo-Json -Compress'
                ));
            }

            public function addNetworkRoute(
                string $destinationPrefix,
                string $nextHop,
                string $interfaceAlias
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'New-NetRoute -DestinationPrefix '
                    . self::escapePowerShellArgument($destinationPrefix)
                    . ' -NextHop ' . self::escapePowerShellArgument($nextHop)
                    . ' -InterfaceAlias '
                    . self::escapePowerShellArgument($interfaceAlias)
                ));
            }

            public function addNetworkRouteSimple(
                string $destinationPrefix,
                string $nextHop
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'New-NetRoute -DestinationPrefix '
                    . self::escapePowerShellArgument($destinationPrefix)
                    . ' -NextHop ' . self::escapePowerShellArgument($nextHop)
                ));
            }

            public function getFirewallRules(): RemoteCommandOutput
            {
                return $this->remoteExec($this->toPowerShellCommand(
                    'Get-NetFirewallRule | Select-Object Name,DisplayName,Enabled,Direction,Action | ConvertTo-Json -Compress'
                ));
            }

            public function addFirewallRule(
                string $name,
                string $displayName,
                string $direction,
                string $protocol,
                string $localPort,
                string $action
            ): RemoteCommandOutput {
                return $this->remoteExec($this->toPowerShellCommand(
                    'New-NetFirewallRule -Name ' . self::escapePowerShellArgument($name)
                    . ' -DisplayName ' . self::escapePowerShellArgument($displayName)
                    . ' -Direction ' . self::escapePowerShellArgument($direction)
                    . ' -Action ' . self::escapePowerShellArgument($action)
                    . ' -Protocol ' . self::escapePowerShellArgument($protocol)
                    . ' -LocalPort ' . self::escapePowerShellArgument($localPort)
                    . ' -Enabled True'
                ));
            }

            public function addFirewallRuleAllow(
                string $name,
                string $displayName,
                string $direction,
                string $protocol,
                string $localPort
            ): RemoteCommandOutput {
                return $this->addFirewallRule(
                    $name,
                    $displayName,
                    $direction,
                    $protocol,
                    $localPort,
                    'Allow'
                );
            }

            public function setFirewallEnabled(bool $enabled): RemoteCommandOutput
            {
                if ($enabled) {
                    return $this->remoteExec($this->toPowerShellCommand(
                        'Set-NetFirewallProfile -Profile Domain,Public,Private -Enabled True'
                    ));
                }

                return $this->remoteExec($this->toPowerShellCommand(
                    'Set-NetFirewallProfile -Profile Domain,Public,Private -Enabled False'
                ));
            }

            public function installPackage(string $packageId): RemoteCommandOutput
            {
                $safe = self::escapePowerShellArgument($packageId);
                $script = 'if (Get-Command winget -ErrorAction SilentlyContinue) { '
                    . 'winget install --accept-source-agreements '
                    . '--accept-package-agreements --id ' . $safe . ' -e '
                    . '} elseif (Get-Command choco -ErrorAction SilentlyContinue) { '
                    . 'choco install ' . $safe . ' -y '
                    . '} else { Write-Error "No supported Windows package manager found."; exit 1 }';

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function installPackageWithPrivilege(
                string $packageId
            ): RemoteCommandOutput {
                return $this->installPackage($packageId);
            }

            public function uninstallPackage(string $packageId): RemoteCommandOutput
            {
                $safe = self::escapePowerShellArgument($packageId);
                $script = 'if (Get-Command winget -ErrorAction SilentlyContinue) { '
                    . 'winget uninstall --id ' . $safe . ' -e '
                    . '} elseif (Get-Command choco -ErrorAction SilentlyContinue) { '
                    . 'choco uninstall ' . $safe . ' -y '
                    . '} else { Write-Error "No supported Windows package manager found."; exit 1 }';

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function uninstallPackageWithPrivilege(
                string $packageId
            ): RemoteCommandOutput {
                return $this->uninstallPackage($packageId);
            }

            public function upgradePackages(): RemoteCommandOutput
            {
                $script = 'if (Get-Command winget -ErrorAction SilentlyContinue) { '
                    . 'winget upgrade --all --accept-source-agreements '
                    . '--accept-package-agreements '
                    . '} elseif (Get-Command choco -ErrorAction SilentlyContinue) { '
                    . 'choco upgrade all -y '
                    . '} else { Write-Error "No supported Windows package manager found."; exit 1 }';

                return $this->remoteExec($this->toPowerShellCommand($script));
            }

            public function upgradePackagesWithPrivilege(): RemoteCommandOutput
            {
                return $this->upgradePackages();
            }

            protected function toPowerShellCommand(string $script): string
            {
                return 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command '
                    . self::escapeShellArgument($script);
            }

            protected static function escapePowerShellArgument(string $argument): string
            {
                return powershell_escape($argument);
            }
        }

        class WindowsOps extends AbstractWindowsOps
        {
        }
        PHP;
}
