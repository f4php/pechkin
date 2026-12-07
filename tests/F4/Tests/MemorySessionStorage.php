<?php

declare(strict_types=1);

namespace F4\Tests;

use SessionHandlerInterface,
    SessionIdInterface,
    SessionUpdateTimestampHandlerInterface;

use function
    bin2hex,
    random_bytes;

/**
 * A custom session store that keeps records in memory, as a stand-in for a database.
 * PHP 8.6 warns about stores without create_sid() and validateId(), and PHP 9 requires them.
 */
final class MemorySessionStorage implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    /** @var array<string, string> */
    public array $records = [];

    public function open(string $path, string $name): bool
    {
        return true;
    }
    public function close(): bool
    {
        return true;
    }
    public function read(string $id): string|false
    {
        return $this->records[$id] ?? '';
    }
    public function write(string $id, string $data): bool
    {
        $this->records[$id] = $data;
        return true;
    }
    public function destroy(string $id): bool
    {
        unset($this->records[$id]);
        return true;
    }
    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }
    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }
    public function validateId(string $id): bool
    {
        return isset($this->records[$id]);
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        return true;
    }
}
