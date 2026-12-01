<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A field the user has to decide, with the values to decide between.
 */
final readonly class ResolvableField
{
    public function __construct(
        public string $field,
        public bool $originalKnown,
        public ?string $original,
        public ?string $live,
        public ?string $workspace,
        public bool $onlyKeepWorkspace,
    ) {}
}
