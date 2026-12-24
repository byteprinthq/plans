<?php

declare(strict_types=1);

namespace Plans;

use RuntimeException;

/** Somebody else saved in the meantime. */
final class Conflict extends RuntimeException
{
    public function __construct(public readonly string $book)
    {
        parent::__construct("plans: $book was saved in the meantime");
    }
}
