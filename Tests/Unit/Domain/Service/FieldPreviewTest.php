<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\FieldKind;
use R3H6\WorkspacesGuard\Domain\Model\ResolvableField;
use R3H6\WorkspacesGuard\Domain\Service\FieldPreview;
use R3H6\WorkspacesGuard\Domain\Service\ListMerge;
use R3H6\WorkspacesGuard\Domain\Service\TextMerge;
use R3H6\WorkspacesGuard\Domain\Service\TextTokenizer;
use R3H6\WorkspacesGuard\Domain\Service\TokenDiff;
use TYPO3\CMS\Core\Html\SanitizerBuilderFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FieldPreviewTest extends UnitTestCase
{
    /**
     * Rows: original, workspace, live, expected workspace HTML, expected
     * live HTML.
     */
    public static function sides(): iterable
    {
        yield 'changed word marked inside formatting' => [
            '<p>one <strong>two</strong></p>', '<p>one <strong>2</strong></p>', '<p>one <strong>two</strong></p>',
            '<p>one <strong><mark class="workspacesguard-ws">2</mark></strong></p>',
            '<p>one <strong>two</strong></p>',
        ];
        yield 'tag and attribute value never marked' => [
            '<p>Hello</p>', '<p class="lead big">Hello</p>', '<p>Hello world</p>',
            '<p class="lead big">Hello</p>',
            '<p>Hello <mark class="workspacesguard-live">world</mark></p>',
        ];
        yield 'attribute value with greater-than sign never marked' => [
            '<p>one</p>', '<p>one <a title="a > b" href="/x">link</a></p>', '<p>one</p>',
            '<p>one <a title="a > b" href="/x"><mark class="workspacesguard-ws">link</mark></a></p>',
            '<p>one</p>',
        ];
        yield 'less-than sign never marked' => [
            'one', 'one < two', 'one',
            'one < <mark class="workspacesguard-ws">two</mark>',
            'one',
        ];
        yield 'element opened in a changed chunk and closed in another' => [
            '<p>one</p>', '<p>one</p><ul><li>a b</li></ul>', '<p>one</p>',
            '<p>one</p><ul><li><mark class="workspacesguard-ws">a</mark> <mark class="workspacesguard-ws">b</mark></li></ul>',
            '<p>one</p>',
        ];
        yield 'conflict marked on both sides' => [
            '<p>one two three</p>', '<p>one 2 three</p>', '<p>one zwei three</p>',
            '<p>one <mark class="workspacesguard-ws">2</mark> three</p>',
            '<p>one <mark class="workspacesguard-live">zwei</mark> three</p>',
        ];
        yield 'plain text without changes' => [
            'one two', 'one two', 'one two',
            'one two',
            'one two',
        ];
    }

    #[Test]
    #[DataProvider('sides')]
    public function marksTheTextEachSideChanged(string $original, string $workspace, string $live, string $expectedWorkspace, string $expectedLive): void
    {
        $merge = $this->textMerge()->merge($original, $workspace, $live);
        $fieldPreview = $this->fieldPreview();

        self::assertSame($expectedWorkspace, $fieldPreview->workspace($merge), 'workspace HTML');
        self::assertSame($expectedLive, $fieldPreview->live($merge), 'live HTML');
        self::assertSame($workspace, self::withoutMarks($fieldPreview->workspace($merge)), 'workspace HTML without marks is the workspace value');
        self::assertSame($live, self::withoutMarks($fieldPreview->live($merge)), 'live HTML without marks is the live value');
    }

    #[Test]
    public function resultHasAPlaceholderPerConflictChunk(): void
    {
        $merge = $this->textMerge()->merge('<p>one two three</p>', '<p>one 2 three</p>', '<p>one zwei three</p>');
        $fieldPreview = $this->fieldPreview();

        self::assertSame('<p>one ' . FieldPreview::placeholder(1) . ' three</p>', $fieldPreview->result($merge), 'conflict chunk is a numbered placeholder in the result');
        $conflicts = array_values(array_filter($fieldPreview->chunks($merge), static fn(array $chunk): bool => $chunk['conflict']));
        self::assertSame(
            [['conflict' => true, 'result' => FieldPreview::placeholder(1), 'workspace' => '<mark class="workspacesguard-ws">2</mark>', 'live' => '<mark class="workspacesguard-live">zwei</mark>']],
            $conflicts,
            'conflict chunk comes with the marked HTML of both sides'
        );
    }

    #[Test]
    public function resultMarksTheChangesOfBothSides(): void
    {
        $merge = $this->textMerge()->merge('<p>one two three</p>', '<p>one 2 three</p>', '<p>one two <em>3</em></p>');
        $fieldPreview = $this->fieldPreview();

        self::assertSame('<p>one <mark class="workspacesguard-ws">2</mark> <em><mark class="workspacesguard-live">3</mark></em></p>', $fieldPreview->result($merge), 'merged result marks the workspace change and the live change in their colours');
        self::assertSame(
            [false, false, false, false, false],
            array_column($fieldPreview->chunks($merge), 'conflict'),
            'merged chunks are no conflicts'
        );
        self::assertNull($fieldPreview->chunks($merge)[0]['workspace'], 'merged chunk has no side HTML to decide');
    }

    #[Test]
    public function plainTextIsEscapedAndMarkedPerSide(): void
    {
        $field = $this->plainTextField('An apple a day', 'An pear a day', 'One apple a day');
        $preview = $this->fieldPreview()->preview('tt_content', $field);

        self::assertSame(
            '<mark class="workspacesguard-live">One</mark> <mark class="workspacesguard-ws">pear</mark> a day',
            $preview['result'],
            'result of "An pear" vs "One apple": "One" marked live, "pear" marked workspace, unchanged text unmarked'
        );
        self::assertSame('An <mark class="workspacesguard-ws">pear</mark> a day', $preview['workspace'], 'workspace column marks only its change');
        self::assertSame('<mark class="workspacesguard-live">One</mark> apple a day', $preview['live'], 'live column marks only its change');
        self::assertSame('An apple a day', $preview['original'], 'original is the escaped text');
        self::assertSame(0, $preview['undecided'], 'non-overlapping changes: nothing to decide');
    }

    #[Test]
    public function plainTextMarksATagLikeChangeAsEscapedText(): void
    {
        $preview = $this->fieldPreview()->preview('tt_content', $this->plainTextField('one', 'one <two>', 'one'));

        self::assertSame('one <mark class="workspacesguard-ws">&lt;two&gt;</mark>', $preview['workspace'], 'a "<" in plain text is escaped, never markup');
        self::assertStringNotContainsString('<two>', $preview['result'], 'result of plain text has no unescaped markup');
    }

    private function plainTextField(string $original, string $workspace, string $live): ResolvableField
    {
        return new ResolvableField('header', true, $original, $live, $workspace, false, $this->textMerge()->merge($original, $workspace, $live), FieldKind::SingleLineText);
    }

    private static function withoutMarks(string $html): string
    {
        return preg_replace('#<mark class="[^"]*">|</mark>#', '', $html);
    }

    private function textMerge(): TextMerge
    {
        return new TextMerge(new TextTokenizer(), new TokenDiff());
    }

    private function fieldPreview(): FieldPreview
    {
        return new FieldPreview(new TextTokenizer(), new SanitizerBuilderFactory([]), $this->createStub(TcaSchemaFactory::class), new ListMerge());
    }
}
