<?php

namespace App {
    final class Service
    {
        public function __construct(public string $name)
        {
        }
    }
}

namespace Psr\Container {
    interface ContainerInterface
    {
        public function get(string $id): string|\App\Service;

        public function has(string $id): bool;
    }
}

namespace {
    final class Registry implements Psr\Container\ContainerInterface
    {
        /** @var array<string,string> */
        private array $values;

        public function __construct()
        {
            $this->values = ['db' => 'pdo'];
        }

        public function get(string $id): string|App\Service
        {
            if (!isset($this->values[$id])) {
                return new App\Service($id);
            }

            return $this->values[$id];
        }

        public function has(string $id): bool
        {
            return isset($this->values[$id]);
        }
    }

    $registry = new Registry();

    if ($registry->has('db')) {
        $value = $registry->get('db');

        if (is_string($value)) {
            echo $value, "\n";
        }
    }

    $service = $registry->get('mailer');

    if ($service instanceof App\Service) {
        echo $service->name, "\n";
    }
}
