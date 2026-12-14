<?php

namespace Psr\Log {
    interface LoggerInterface
    {
        /**
         * @param array<string,string> $context
         */
        public function emergency(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function alert(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function critical(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function error(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function warning(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function notice(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function info(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function debug(string|\Stringable $message, array $context = []): void;

        /**
         * @param array<string,string> $context
         */
        public function log(string|int $level, string|\Stringable $message, array $context = []): void;
    }
}

namespace {
    final class LogMessage implements Stringable
    {
        public function __construct(private string $text)
        {
        }

        public function __toString(): string
        {
            return $this->text;
        }
    }

    final class ArrayLogger implements Psr\Log\LoggerInterface
    {
        /** @var array<string> */
        private array $lines = [];

        /**
         * @param array<string,string> $context
         */
        public function emergency(string|\Stringable $message, array $context = []): void
        {
            $this->add('emergency', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function alert(string|\Stringable $message, array $context = []): void
        {
            $this->add('alert', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function critical(string|\Stringable $message, array $context = []): void
        {
            $this->add('critical', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function error(string|\Stringable $message, array $context = []): void
        {
            $this->add('error', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function warning(string|\Stringable $message, array $context = []): void
        {
            $this->add('warning', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function notice(string|\Stringable $message, array $context = []): void
        {
            $this->add('notice', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function info(string|\Stringable $message, array $context = []): void
        {
            $this->add('info', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function debug(string|\Stringable $message, array $context = []): void
        {
            $this->add('debug', $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        public function log(string|int $level, string|\Stringable $message, array $context = []): void
        {
            if (is_int($level)) {
                $this->add(strval($level), $message, $context);

                return;
            }

            $this->add($level, $message, $context);
        }

        /**
         * @param array<string,string> $context
         */
        private function add(string $level, string|\Stringable $message, array $context = []): void
        {
            $id = $context['id'] ?? '?';

            if (is_string($message)) {
                $text = $message;
            } else {
                $text = '' . $message;
            }

            $this->lines[] = $level . ':' . $text . ':' . $id;
        }

        /** @return array<string> */
        public function lines(): array
        {
            return $this->lines;
        }
    }

    $logger = new ArrayLogger();
    $logger->info('hello', ['id' => 'a']);
    $logger->log(3, new LogMessage('objet'), ['id' => 'b']);
    $logger->info('sans', []);

    foreach ($logger->lines() as $line) {
        echo $line, "\n";
    }
}
