<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use Arbeaute\Env;

final readonly class DatabaseConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        public string $password,
    ) {
    }

    public static function fromEnvironment(string $prefix = 'DB_'): self
    {
        return new self(
            host: Env::get($prefix . 'HOST') ?? 'localhost',
            port: (int) (Env::get($prefix . 'PORT') ?? '3306'),
            name: Env::require($prefix . 'NAME'),
            user: Env::require($prefix . 'USER'),
            password: Env::get($prefix . 'PASSWORD') ?? '',
        );
    }
}
