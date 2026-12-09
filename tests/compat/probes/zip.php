<?php

declare(strict_types=1);

$zip = new ZipArchive();

if ($zip->open('archive.zip')) {
    echo "ok\n";
} else {
    echo "erreur\n";
}
