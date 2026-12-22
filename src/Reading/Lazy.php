<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use Closure;
use LogicException;

/** A value counted only when the front asks for its field. */
final class Lazy
{
    private bool $counted = false;
    private mixed $value = null;

    /** @param null|Closure(): mixed $count */
    private function __construct(private readonly ?Closure $count) {}

    /** @param Closure(): mixed $count */
    public static function of(Closure $count): self
    {
        return new self($count);
    }

    /** The method saw in Selection that nobody asks for the field, and did not fetch it. */
    public static function skipped(): self
    {
        return new self(null);
    }

    public function value(): mixed
    {
        if ($this->count === null) {
            throw new LogicException('The field was skipped, but the front asks for it: check Selection::has().');
        }

        if (!$this->counted) {
            $this->value = ($this->count)();
            $this->counted = true;
        }

        return $this->value;
    }
}
