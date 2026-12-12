<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A field the user has to decide, with the values to decide between. Text
 * and list fields come with the merge of their workspace and live value;
 * the kind tells what the field holds.
 */
final readonly class ResolvableField
{
    /**
     * Identifies the live value shown, so a decision on it can be checked
     * against the live value when it is saved.
     */
    public string $liveFingerprint;

    public function __construct(
        public string $field,
        public bool $originalKnown,
        public ?string $original,
        public ?string $live,
        public ?string $workspace,
        public bool $onlyKeepWorkspace,
        public ?MergeResult $merge = null,
        public FieldKind $kind = FieldKind::Value,
    ) {
        $this->liveFingerprint = self::fingerprint($live);
    }

    public static function fingerprint(?string $value): string
    {
        return hash('sha256', serialize($value));
    }
}
