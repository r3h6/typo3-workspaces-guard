<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

/**
 * Finds the tokens two token lists have in common, in order: the common
 * prefix and suffix plus a Myers shortest edit script of the middle. When
 * the middle needs more edits than the limit, only prefix and suffix match.
 */
final readonly class TokenDiff
{
    public const DEFAULT_EDIT_LIMIT = 1000;

    public function __construct(
        private int $editLimit = self::DEFAULT_EDIT_LIMIT,
    ) {}

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{int, int}> pairs of equal tokens: index in $a, index in $b
     */
    public function matches(array $a, array $b): array
    {
        $lengthA = count($a);
        $lengthB = count($b);
        $prefix = 0;
        while ($prefix < $lengthA && $prefix < $lengthB && $a[$prefix] === $b[$prefix]) {
            $prefix++;
        }
        $suffix = 0;
        while ($suffix < $lengthA - $prefix && $suffix < $lengthB - $prefix && $a[$lengthA - 1 - $suffix] === $b[$lengthB - 1 - $suffix]) {
            $suffix++;
        }

        $matches = [];
        for ($i = 0; $i < $prefix; $i++) {
            $matches[] = [$i, $i];
        }
        $middleA = array_slice($a, $prefix, $lengthA - $prefix - $suffix);
        $middleB = array_slice($b, $prefix, $lengthB - $prefix - $suffix);
        foreach ($this->middleMatches($middleA, $middleB) ?? [] as [$i, $j]) {
            $matches[] = [$i + $prefix, $j + $prefix];
        }
        for ($i = $suffix; $i > 0; $i--) {
            $matches[] = [$lengthA - $i, $lengthB - $i];
        }
        return $matches;
    }

    /**
     * Myers O(ND) diff; null when the edit distance exceeds the limit.
     *
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{int, int}>|null
     */
    private function middleMatches(array $a, array $b): ?array
    {
        $lengthA = count($a);
        $lengthB = count($b);
        $furthest = [1 => 0];
        $trace = [];
        for ($edits = 0; $edits <= min($lengthA + $lengthB, $this->editLimit); $edits++) {
            $trace[] = $furthest;
            for ($diagonal = -$edits; $diagonal <= $edits; $diagonal += 2) {
                $x = $this->goesDown($furthest, $diagonal, $edits) ? $furthest[$diagonal + 1] : $furthest[$diagonal - 1] + 1;
                $y = $x - $diagonal;
                while ($x < $lengthA && $y < $lengthB && $a[$x] === $b[$y]) {
                    $x++;
                    $y++;
                }
                $furthest[$diagonal] = $x;
                if ($x >= $lengthA && $y >= $lengthB) {
                    return $this->backtrack($trace, $lengthA, $lengthB);
                }
            }
        }
        return null;
    }

    /**
     * @param array<int, int> $furthest
     */
    private function goesDown(array $furthest, int $diagonal, int $edits): bool
    {
        return $diagonal === -$edits || ($diagonal !== $edits && $furthest[$diagonal - 1] < $furthest[$diagonal + 1]);
    }

    /**
     * @param list<array<int, int>> $trace furthest x per diagonal before each edit count
     * @return list<array{int, int}>
     */
    private function backtrack(array $trace, int $x, int $y): array
    {
        $matches = [];
        for ($edits = count($trace) - 1; $edits >= 0; $edits--) {
            $furthest = $trace[$edits];
            $diagonal = $x - $y;
            $previousDiagonal = $this->goesDown($furthest, $diagonal, $edits) ? $diagonal + 1 : $diagonal - 1;
            $previousX = $furthest[$previousDiagonal];
            $previousY = $previousX - $previousDiagonal;
            while ($x > $previousX && $y > $previousY) {
                $x--;
                $y--;
                $matches[] = [$x, $y];
            }
            $x = $previousX;
            $y = $previousY;
        }
        return array_reverse($matches);
    }
}
