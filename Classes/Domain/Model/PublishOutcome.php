<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * What happened to one record of a publish that the publishing user is told
 * about, resolved to display texts when it happened: the record may be
 * published or changed by the time the summary is shown.
 */
final readonly class PublishOutcome
{
    public const BLOCKED = 'blocked';
    public const OVERRIDDEN = 'overridden';

    /**
     * @param self::BLOCKED|self::OVERRIDDEN $kind
     * @param list<string> $fields labels of the conflicting fields
     * @param string $blockedBy title of the blocked record this one is published with, or ''
     */
    public function __construct(
        public string $kind,
        public string $key,
        public string $record,
        public string $workspace,
        public array $fields,
        public bool $unverifiable,
        public string $blockedBy,
    ) {}

    /**
     * @param array{kind: self::BLOCKED|self::OVERRIDDEN, key: string, record: string, workspace: string, fields: list<string>, unverifiable: bool, blockedBy: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['kind'], $data['key'], $data['record'], $data['workspace'], $data['fields'], $data['unverifiable'], $data['blockedBy']);
    }

    /**
     * @return array{kind: self::BLOCKED|self::OVERRIDDEN, key: string, record: string, workspace: string, fields: list<string>, unverifiable: bool, blockedBy: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'key' => $this->key,
            'record' => $this->record,
            'workspace' => $this->workspace,
            'fields' => $this->fields,
            'unverifiable' => $this->unverifiable,
            'blockedBy' => $this->blockedBy,
        ];
    }
}
