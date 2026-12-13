<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Service\TokenDiff;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TokenDiffTest extends UnitTestCase
{
    /**
     * Rows: tokens a, tokens b, edit limit, expected matches.
     *
     * @return iterable<string, array{list<string>, list<string>, int, list<array{int, int}>}>
     */
    public static function tokenLists(): iterable
    {
        yield 'identical input' => [['a', 'b', 'c'], ['a', 'b', 'c'], 10, [[0, 0], [1, 1], [2, 2]]];
        yield 'empty input' => [[], [], 10, []];
        yield 'everything inserted' => [[], ['a', 'b'], 10, []];
        yield 'insert in the middle' => [['a', 'c'], ['a', 'b', 'c'], 10, [[0, 0], [1, 2]]];
        yield 'delete at the start' => [['a', 'b', 'c'], ['b', 'c'], 10, [[1, 0], [2, 1]]];
        yield 'replace' => [['a', 'b', 'c'], ['a', 'x', 'c'], 10, [[0, 0], [2, 2]]];
        yield 'matches inside the middle' => [['p', 'a', 'c', 'd', 's'], ['p', 'b', 'c', 'e', 's'], 10, [[0, 0], [2, 2], [4, 4]]];
        yield 'middle exceeds the edit limit' => [['p', 'a', 'c', 'd', 's'], ['p', 'b', 'c', 'e', 's'], 2, [[0, 0], [4, 4]]];
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @param list<array{int, int}> $expectedMatches
     */
    #[Test]
    #[DataProvider('tokenLists')]
    public function findsTheCommonTokens(array $a, array $b, int $editLimit, array $expectedMatches): void
    {
        self::assertSame($expectedMatches, (new TokenDiff($editLimit))->matches($a, $b));
    }

    #[Test]
    public function findsAShortestEditScript(): void
    {
        $a = str_split('abcabba');
        $b = str_split('cbabac');

        $matches = (new TokenDiff())->matches($a, $b);

        self::assertCount(4, $matches, 'longest common subsequence of abcabba and cbabac has 4 tokens');
        foreach ($matches as [$i, $j]) {
            self::assertSame($a[$i], $b[$j], sprintf('a[%d] equals b[%d]', $i, $j));
        }
    }
}
