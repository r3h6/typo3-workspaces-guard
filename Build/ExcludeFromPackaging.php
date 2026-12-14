<?php

declare(strict_types=1);

// Paths Tailor leaves out of the TER package. Replaces Tailor's defaults.
// Entries match case-insensitively: directories against the start of the
// path, files against the end of the file name.
return [
    'directories' => [
        '.Build',
        '.claude',
        '.ddev',
        '.git',
        '.github',
        'Build',
        'node_modules',
        'openspec',
        'Tests',
    ],
    'files' => [
        '.gitattributes',
        '.gitignore',
        'AGENTS.md',
        'CLAUDE.md',
        'TODO.md',
        'composer.lock',
        'eslint.config.js',
        'package-lock.json',
        'package.json',
    ],
];
