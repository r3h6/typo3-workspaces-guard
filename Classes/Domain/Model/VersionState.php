<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * Conflict state of one workspace version of an existing live record.
 *
 * `changed` maps each field the workspace changed to the value it held
 * before the first change in the workspace (NULL is a value, distinct from
 * the empty string). `changed === null` means the changes are unknown.
 * `conflicts` and `unverifiable` are derived from `changed` and the current
 * live record.
 */
final readonly class VersionState
{
    /**
     * @param array<string, string|null>|null $changed
     * @param list<string> $conflicts
     */
    public function __construct(
        public ?array $changed,
        public array $conflicts,
        public bool $unverifiable,
        public int $checked,
    ) {}

    public function isBlocked(): bool
    {
        return $this->unverifiable || $this->conflicts !== [];
    }

    /**
     * @param array{changed: array<string, array{original: string|null}>|null, conflicts: list<string>, unverifiable: bool, checked: int} $data
     */
    public static function fromArray(array $data): self
    {
        $changed = null;
        if (is_array($data['changed'])) {
            $changed = array_map(static fn(array $field): ?string => $field['original'], $data['changed']);
        }
        return new self($changed, $data['conflicts'], $data['unverifiable'], $data['checked']);
    }

    /**
     * @return array{changed: array<string, array{original: string|null}>|\stdClass|null, conflicts: list<string>, unverifiable: bool, checked: int}
     */
    public function toArray(): array
    {
        $changed = null;
        if ($this->changed !== null) {
            $changed = array_map(static fn(?string $original): array => ['original' => $original], $this->changed);
        }
        return [
            // An empty object keeps "no changes" distinct from the list type in JSON.
            'changed' => $changed === [] ? new \stdClass() : $changed,
            'conflicts' => $this->conflicts,
            'unverifiable' => $this->unverifiable,
            'checked' => $this->checked,
        ];
    }
}
