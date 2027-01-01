<?php

namespace Arakne\Swf\Avm\Api;

use ArrayAccess;
use JsonSerializable;
use Override;
use Stringable;

use function mb_ord;
use function mb_strlen;
use function mb_substr;

/**
 * Implementation of AMV1 string object
 */
final class ScriptString implements ArrayAccess, Stringable, JsonSerializable
{
    /**
     * @var non-negative-int
     */
    public int $length {
        get => mb_strlen($this->value);
    }

    private array $properties = [];

    public function __construct(
        private readonly string $value,
    ) {}

    #[Override]
    public function offsetExists(mixed $offset): bool
    {
        return $offset === 'length' || isset($this->properties[$offset]);
    }

    #[Override]
    public function offsetGet(mixed $offset): mixed
    {
        if ($offset === 'length') {
            return $this->length;
        }

        return $this->properties[$offset] ?? null;
    }

    #[Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->properties[$offset] = $value;
    }

    public function __set(string $name, $value): void
    {
        $this->properties[$name] = $value;
    }

    public function __get(string $name): mixed
    {
        return $this->properties[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->properties[$name]);
    }

    public function __unset(string $name): void
    {
        unset($this->properties[$name]);
    }

    #[Override]
    public function offsetUnset(mixed $offset): void
    {
        unset($this->properties[$offset]);
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }

    #[Override]
    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function charCodeAt(int $offset): int|float
    {
        if ($offset < 0 || $offset >= mb_strlen($this->value)) {
            return NAN;
        }

        return mb_ord(mb_substr($this->value, $offset, 1));
    }

    public function charAt(int $offset): string
    {
        if ($offset < 0) {
            return '';
        }

        return mb_substr($this->value, $offset, 1);
    }
}
