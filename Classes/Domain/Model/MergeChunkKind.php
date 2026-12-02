<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * Which side changed a part of a text compared to the original value.
 */
enum MergeChunkKind: string
{
    case Unchanged = 'unchanged';
    case Workspace = 'workspace';
    case Live = 'live';
    case Same = 'same';
    case Conflict = 'conflict';
}
