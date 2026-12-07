<?php

declare(strict_types=1);

namespace F4\Pechkin\DataType;

use InvalidArgumentException;
use F4\Pechkin\DataType\AbstractDataType;

use function 
    mb_strlen,
    preg_match;

readonly class BotCommand extends AbstractDataType
{
    public function __construct(
        public readonly string $command,
        public readonly string $description,
        public readonly ?bool $is_ephemeral = null,
    ) {
        // 1-32 characters: lowercase English letters, digits and underscores, without the leading "/"
        if (1 !== preg_match('~^[a-z0-9_]{1,32}$~D', $this->command)) {
            throw new InvalidArgumentException('Command must be 1-32 characters of lowercase English letters, digits and underscores');
        }
        $descriptionLength = mb_strlen($this->description);
        if ($descriptionLength < 1 || $descriptionLength > 256) {
            throw new InvalidArgumentException('Description must be 1-256 characters');
        }
    }
}
