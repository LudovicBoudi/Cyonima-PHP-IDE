<?php

declare(strict_types=1);

/**
 * Ops natif Windows : PowerShell-over-SSH.
 *
 *   PKG_CONFIG_PATH=/chemin/libssh2/lib/pkgconfig \
 *   bin/cyonima-compile --project=. --php=examples/native-ops-windows.php --emit=elf
 *   LD_LIBRARY_PATH=/chemin/libssh2/lib ./dist/native-ops-windows
 */

use Cyonima\Ops\RemoteCommandOutput;
use Cyonima\Ops\WindowsOps;

final class DryRunWindowsOps extends WindowsOps
{
    public function remoteExec(string $command): RemoteCommandOutput
    {
        echo 'Windows> ', $command, "\n";

        return new RemoteCommandOutput('', '', 0);
    }
}

$ops = new DryRunWindowsOps();
$ops->getWindowsVersion();
$ops->getService('Spooler');
$ops->manageService('Spooler', 'restart');
$ops->installPackage('Git.Git');
$ops->addFirewallRuleAllow('web', 'Web', 'Inbound', 'TCP', '443');
$ops->addUser('alice', 'secret');
