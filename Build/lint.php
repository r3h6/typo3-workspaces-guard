<?php

declare(strict_types=1);

use Symfony\Component\Console\Application;
use Symfony\Component\Translation\Command\XliffLintCommand;
use Symfony\Component\Yaml\Command\LintCommand as YamlLintCommand;

require __DIR__ . '/../.Build/vendor/autoload.php';

$application = new Application('lint');
$application->addCommands([new XliffLintCommand(), new YamlLintCommand()]);
$application->run();
