<?php declare(strict_types=1);
namespace Orklah\StrictEquality;

use Orklah\StrictEquality\Hooks\StrictEqualityHooks;
use SimpleXMLElement;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;

class Plugin implements PluginEntryPointInterface
{
    public function __invoke(RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        if ($config !== null) {
            foreach ($config->valueComparisonClass as $class) {
                StrictEqualityHooks::$value_comparison_classes[] = ltrim((string) $class, '\\');
            }
        }

        if(class_exists(StrictEqualityHooks::class)){
            $registration->registerHooksFromClass(StrictEqualityHooks::class);
        }
    }
}
