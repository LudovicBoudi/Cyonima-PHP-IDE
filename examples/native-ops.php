<?php

declare(strict_types=1);

/**
 * Ops natif : construction de commandes Linux et SSH.
 *
 *   PKG_CONFIG_PATH=/chemin/libssh2/lib/pkgconfig \
 *   bin/cyonima-compile --project=. --php=examples/native-ops.php --emit=elf
 *   LD_LIBRARY_PATH=/chemin/libssh2/lib ./dist/native-ops
 *
 * L’exemple utilise une sous-classe « dry-run » pour afficher les commandes
 * sans se connecter. Pour une exécution réelle, utilisez UbuntuOps et appelez
 * openConnection() avec un hôte et des identifiants valides.
 */

use Cyonima\Ops\RemoteCommandOutput;
use Cyonima\Ops\UbuntuOps;

final class DryRunUbuntuOps extends UbuntuOps
{
    public function remoteExec(string $command): RemoteCommandOutput
    {
        echo '> ', $command, "\n";

        return new RemoteCommandOutput('', '', 0);
    }
}

$ops = new DryRunUbuntuOps();

$ops->installPackage('nginx');
$ops->listProcessesFiltered('nginx');
$ops->systemctl('nginx', 'restart');
$ops->addFirewallRuleTcp('443');
$ops->changeOwnerUser('/var/www', 'www-data');

// Exécution réelle (décommenter avec un hôte accessible) :
//
// $remote = (new UbuntuOps())
//     ->setHost('192.0.2.10')
//     ->setSshPort(22)
//     ->setCredentials('deploy', 'secret');
// $remote->openConnection();
// $output = $remote->installPackageWithPrivilegeNoPwd('nginx');
// echo $output->getStdout();
// $remote->closeConnection();
