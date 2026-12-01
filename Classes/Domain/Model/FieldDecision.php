<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * How a user resolves one field of a version.
 */
final readonly class FieldDecision
{
    public function __construct(
        public string $field,
        public Resolution $resolution,
        public ?string $manualValue = null,
    ) {
        if ($resolution === Resolution::Manual && $manualValue === null) {
            throw new \InvalidArgumentException(sprintf('Field "%s" needs a value to be resolved manually', $field), 1764500003);
        }
    }
}
