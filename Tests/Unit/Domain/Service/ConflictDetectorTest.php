<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\ComparableFields;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Service\ConflictDetector;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ConflictDetectorTest extends UnitTestCase
{
    private const NOW = 1764500000;

    /**
     * Rows: version values, live values, recorded changes (field => original,
     * null = unknown), expected changes, expected conflicts, expected
     * unverifiable. Field Y and Z are plain fields, C holds categories.
     *
     * @return iterable<string, list<mixed>>
     */
    public static function scenarios(): iterable
    {
        $live = ['Y' => 'a', 'Z' => 'a', 'C' => '1'];

        yield 'first change of a field in the workspace' => [
            ['Y' => 'b'] + $live, $live, ['Y' => 'a'],
            ['Y' => 'a'], [], false,
        ];
        yield 'later changes keep the original value' => [
            ['Y' => 'c'] + $live, $live, ['Y' => 'a'],
            ['Y' => 'a'], [], false,
        ];
        yield 'field set back to its original value' => [
            $live, $live, ['Y' => 'a'],
            [], [], false,
        ];
        yield 'both sides changed the same field differently' => [
            ['Y' => 'b'] + $live, ['Y' => 'c'] + $live, ['Y' => 'a'],
            ['Y' => 'a'], ['Y'], false,
        ];
        yield 'both sides made the same change' => [
            ['Y' => 'b'] + $live, ['Y' => 'b'] + $live, ['Y' => 'a'],
            ['Y' => 'a'], [], false,
        ];
        yield 'live changed a field the workspace did not change' => [
            ['Y' => 'b'] + $live, ['Z' => 'c'] + $live, ['Y' => 'a'],
            ['Y' => 'a'], [], false,
        ];
        yield 'live changed after keep workspace rebased the original' => [
            ['Y' => 'b'] + $live, ['Y' => 'd'] + $live, ['Y' => 'c'],
            ['Y' => 'c'], ['Y'], false,
        ];
        yield 'NULL original differs from empty live value' => [
            ['Y' => 'b'] + $live, ['Y' => ''] + $live, ['Y' => null],
            ['Y' => null], ['Y'], false,
        ];
        yield 'category added on live' => [
            $live, ['C' => '1,2'] + $live, [],
            [], ['C'], false,
        ];
        yield 'category replaced on live' => [
            $live, ['C' => '2'] + $live, [],
            [], ['C'], false,
        ];
        yield 'category replaced in the workspace, live unchanged' => [
            ['C' => '2'] + $live, $live, ['C' => '1'],
            ['C' => '1'], [], false,
        ];
        yield 'categories changed differently on both sides' => [
            ['C' => '2'] + $live, ['C' => '3'] + $live, ['C' => '1'],
            ['C' => '1'], ['C'], false,
        ];
        yield 'unknown changes without difference to live' => [
            $live, $live, null,
            [], [], false,
        ];
        yield 'unknown changes with a differing field' => [
            ['Z' => 'b'] + $live, $live, null,
            null, [], true,
        ];
        yield 'unknown changes with a differing relation' => [
            ['C' => '2'] + $live, $live, null,
            null, [], true,
        ];
    }

    /**
     * @param array<string, string|null> $version
     * @param array<string, string|null> $live
     * @param array<string, string|null>|null $changed
     * @param array<string, string|null>|null $expectedChanged
     * @param list<string> $expectedConflicts
     */
    #[Test]
    #[DataProvider('scenarios')]
    public function detectsConflicts(array $version, array $live, ?array $changed, ?array $expectedChanged, array $expectedConflicts, bool $expectedUnverifiable): void
    {
        $fields = new ComparableFields(['Y', 'Z', 'C'], ['C']);

        $state = (new ConflictDetector())->detect($version, $live, $changed, $fields, self::NOW);

        self::assertEquals(new VersionState($expectedChanged, $expectedConflicts, $expectedUnverifiable, self::NOW), $state);
    }
}
