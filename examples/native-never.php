<?php

function fail(string $message): never
{
    throw new RuntimeException($message);
}

class Guard
{
    public static function stop(string $message): never
    {
        throw new RuntimeException($message);
    }
}

try {
    fail("erreur fatale");
} catch (RuntimeException $exception) {
    echo $exception->getMessage(), "\n";
}

try {
    Guard::stop("arrêt");
} catch (RuntimeException $exception) {
    echo $exception->getMessage(), "\n";
}
