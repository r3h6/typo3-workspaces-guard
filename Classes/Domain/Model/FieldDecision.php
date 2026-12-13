<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * How a user resolves one field of a version. The live fingerprint names the
 * live value the decision was made on; null skips that check.
 */
final readonly class FieldDecision
{
    public function __construct(
        public string $field,
        public Resolution $resolution,
        public ?string $mergedValue = null,
        public ?string $liveFingerprint = null,
    ) {
        if ($resolution === Resolution::Merge && $mergedValue === null) {
            throw new \InvalidArgumentException(sprintf('Field "%s" needs a merged value to be resolved by its merge result', $field), 1764500003);
        }
    }
}
