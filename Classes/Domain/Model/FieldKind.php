<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * What a field to decide holds, which decides how it is merged and shown.
 */
enum FieldKind: string
{
    case RichText = 'richText';
    case MultiLineText = 'multiLineText';
    case SingleLineText = 'singleLineText';
    /** Records or items: categories, multiple select, group */
    case List = 'list';
    /** Child records: inline and file */
    case Child = 'child';
    case Value = 'value';

    public function isText(): bool
    {
        return in_array($this, [self::RichText, self::MultiLineText, self::SingleLineText], true);
    }

    /**
     * The kinds whose preview has a switch to a merge view.
     */
    public function hasMergeView(): bool
    {
        return in_array($this, [self::RichText, self::MultiLineText, self::List], true);
    }
}
