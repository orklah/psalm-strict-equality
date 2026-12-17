<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setRules([
        '@PER-CS3x0' => true,
        // the plugin runs on PHP 7.3: no trailing comma after the last parameter or match arm
        'trailing_comma_in_multiline' => [
            'elements' => ['arguments', 'array_destructuring', 'arrays'],
        ],
    ])
    ->setFinder(
        Finder::create()
            ->in([__DIR__ . '/src', __DIR__ . '/tests'])
            ->exclude(['_run', '_support/_generated'])
            ->append([__FILE__]),
    );
