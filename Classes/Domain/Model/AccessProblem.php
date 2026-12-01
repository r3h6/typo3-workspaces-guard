<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * Why a user cannot resolve the conflicts of a version.
 */
enum AccessProblem: string
{
    case OtherWorkspace = 'otherWorkspace';
    case NoEditAccess = 'noEditAccess';
    case NoFieldAccess = 'noFieldAccess';
}
