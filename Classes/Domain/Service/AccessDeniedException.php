<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\AccessProblem;

final class AccessDeniedException extends \RuntimeException
{
    public function __construct(public readonly AccessProblem $problem, string $message)
    {
        parent::__construct($message, 1764500009);
    }
}
