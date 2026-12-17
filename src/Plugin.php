<?php

declare(strict_types=1);

namespace Orklah\StrictEquality;

use Orklah\StrictEquality\Hooks\StrictEqualityHooks;
use SimpleXMLElement;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;

/** @api */
final class Plugin implements PluginEntryPointInterface
{
    #[\Override]
    public function __invoke(RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        $value_comparison_classes = StrictEqualityHooks::DEFAULT_VALUE_COMPARISON_CLASSES;
        $from_docblock = false;

        if ($config !== null) {
            foreach ($config->valueComparisonClass ?? [] as $class) {
                $class = ltrim(trim((string) $class), '\\');

                if ($class !== '') {
                    $value_comparison_classes[] = $class;
                }
            }

            $from_docblock = (string) ($config->strictEqualityFromDocblock['value'] ?? '') === 'true';
        }

        // replaced, not appended to: the process may load the plugin for several configs
        StrictEqualityHooks::$value_comparison_classes = $value_comparison_classes;
        StrictEqualityHooks::$from_docblock = $from_docblock;

        if (class_exists(StrictEqualityHooks::class)) {
            $registration->registerHooksFromClass(StrictEqualityHooks::class);
        }
    }
}
