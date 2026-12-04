<?php

declare(strict_types=1);

/**
 * Ops natif BSD et macOS : construction de commandes.
 *
 *   PKG_CONFIG_PATH=/chemin/libssh2/lib/pkgconfig \
 *   bin/cyonima-compile --project=. --php=examples/native-ops-unix.php --emit=elf
 *   LD_LIBRARY_PATH=/chemin/libssh2/lib ./dist/native-ops-unix
 */

use Cyonima\Ops\FreeBsdOps;
use Cyonima\Ops\MacOsOps;
use Cyonima\Ops\RemoteCommandOutput;

final class DryRunFreeBsdOps extends FreeBsdOps
{
    public function remoteExec(string $command): RemoteCommandOutput
    {
        echo 'FreeBSD> ', $command, "\n";

        return new RemoteCommandOutput('', '', 0);
    }
}

final class DryRunMacOsOps extends MacOsOps
{
    public function remoteExec(string $command): RemoteCommandOutput
    {
        echo 'macOS> ', $command, "\n";

        return new RemoteCommandOutput('', '', 0);
    }
}

$free = new DryRunFreeBsdOps();
$free->installPackage('nginx');
$free->getService('nginx');
$free->manageService('nginx', 'restart');
$free->addFirewallRule('pass in on em0 proto tcp to port 443');

$mac = new DryRunMacOsOps();
$mac->installPackage('wget');
$mac->getService('nginx');
$mac->manageService('nginx', 'start');
$mac->addUser('alice', 'secret');
