
<?php

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__ . '/lib')
    ->in(__DIR__ . '/appinfo')
    ->name('*.php')
    ->ignoreDotFiles(true)
    ->ignoreVCS(true);

$config = new PhpCsFixer\Config();

return $config
    ->setRiskyAllowed(false)
    ->setUsingCache(true)
    ->setCacheFile(__DIR__ . '/.build/php-cs-fixer.cache')
    ->setRules([
        '@PSR12' => true,

        // Imports
        'no_unused_imports' => true,
        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
        ],

        // Whitespace
        'no_trailing_whitespace' => true,
        'no_extra_blank_lines' => true,
        'no_whitespace_in_blank_line' => true,

        // Syntax
        'single_quote' => true,
        'array_syntax' => [
            'syntax' => 'short',
        ],

        // Readability
        'no_empty_statement' => true,
        'no_singleline_whitespace_before_semicolons' => true,
    ])
    ->setFinder($finder);

