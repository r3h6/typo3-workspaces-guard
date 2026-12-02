<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A field the user has to decide, with the values to decide between. Text
 * fields come with the merge of their workspace and live value; rich text
 * is HTML edited in the RTE.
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
        public bool $richText = false,
    ) {
        $this->liveFingerprint = self::fingerprint($live);
    }

    public static function fingerprint(?string $value): string
    {
        return hash('sha256', serialize($value));
    }
}
