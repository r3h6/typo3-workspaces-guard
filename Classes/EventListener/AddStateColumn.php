<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\Event\AlterTableDefinitionStatementsEvent;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Adds the conflict state column to every workspace-aware table. The column
 * is not part of TCA, so FormEngine and DataHandler ignore it.
 */
#[AsEventListener]
final readonly class AddStateColumn
{
    public function __construct(private TcaSchemaFactory $tcaSchemaFactory) {}

    public function __invoke(AlterTableDefinitionStatementsEvent $event): void
    {
        foreach ($this->tcaSchemaFactory->all() as $schema) {
            if ($schema->isWorkspaceAware()) {
                $event->addSqlData(sprintf('CREATE TABLE %s (%s json DEFAULT NULL);', $schema->getName(), VersionStateRepository::COLUMN));
            }
        }
    }
}
