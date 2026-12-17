<?php

declare(strict_types=1);

namespace Orklah\StrictEquality\Hooks;

use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Config;
use Psalm\FileManipulation;
use Psalm\IssueBuffer;
use Psalm\Node\VirtualNode;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

use function count;
use function get_class;
use function is_numeric;
use function rtrim;
use function strtolower;

final class StrictEqualityHooks implements AfterExpressionAnalysisInterface
{
    /**
     * Classes whose instances are compared by value with ==: === would compare the instances instead
     */
    public const DEFAULT_VALUE_COMPARISON_CLASSES = [\DateTimeInterface::class, \DateTimeZone::class];

    /**
     * The defaults and the classes of the <valueComparisonClass> entries of the plugin config
     *
     * @var list<string>
     */
    public static $value_comparison_classes = self::DEFAULT_VALUE_COMPARISON_CLASSES;

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof VirtualNode) {
            // This is a node created by Psalm for analysis purposes. This is not interesting
            return null;
        }

        $node_provider = $event->getStatementsSource()->getNodeTypeProvider();
        if (!$expr instanceof Equal && !$expr instanceof NotEqual) {
            return null;
        }

        $statements_source = $event->getStatementsSource();

        if (self::comparesValueObjects(
            $event->getCodebase(),
            $node_provider->getType($expr->left),
            $node_provider->getType($expr->right),
        )) {
            return null;
        }

        //start by emitting an issue that can be added into the baseline to avoid adding new ones
        $issue = new NotStrictEqualSign(
            'Using ' . $expr->getOperatorSigil() . ' is deprecated by orklah/psalm-strict-equality',
            new CodeLocation($statements_source, $expr),
        );
        IssueBuffer::accepts($issue, $statements_source->getSuppressedIssues());

        if (!$event->getCodebase()->alter_code) {
            return null;
        }

        $left_type = $node_provider->getType($expr->left);
        $right_type = $node_provider->getType($expr->right);

        if ($left_type === null || $right_type === null) {
            return null;
        }

        if ($left_type->from_docblock || $right_type->from_docblock) {
            $allow_docblock = false;
            $config = Config::getInstance();
            foreach ($config->getPluginClasses() as $plugin) {
                if ($plugin['class'] !== 'Orklah\StrictEquality\Plugin') {
                    continue;
                }

                if (isset($plugin['config']->strictEqualityFromDocblock['value']) && (string) $plugin['config']->strictEqualityFromDocblock['value'] === 'true') {
                    $allow_docblock = true;
                }

                break;
            }

            if ($allow_docblock === false) {
                return null;
            }
        }

        if (!self::isSingle($left_type) || !self::isSingle($right_type)) {
            return null; // may be refined later
        }

        $left_type_atomics = $left_type->getAtomicTypes();
        $right_type_atomics = $right_type->getAtomicTypes();

        $left_type_single = array_pop($left_type_atomics);
        $right_type_single = array_pop($right_type_atomics);

        $expr_class = get_class($expr);

        if ($left_type_single instanceof Atomic\TString && $right_type_single instanceof Atomic\TString) {
            // == compares two numeric strings as numbers ('1e1' == '10'), so one side must never be numeric
            $is_compatible = self::hasOnlyNonNumericLiterals($left_type)
                || self::hasOnlyNonNumericLiterals($right_type);
        } else {
            $is_compatible = self::isCompatibleType($left_type_single, $right_type_single, $expr_class);
        }

        if ($is_compatible) {
            $startPos = $expr->left->getEndFilePos() + 1;
            $endPos = $expr->right->getStartFilePos();

            $file_manipulation = new FileManipulation($startPos, $endPos, $expr_class === Equal::class ? ' === ' : ' !== ');
            $event->setFileReplacements([$file_manipulation]);
        }

        return null;
    }

    /**
     * @param class-string<Equal>|class-string<NotEqual> $expr_class
     */
    private static function isCompatibleType(Atomic $left_type_single, Atomic $right_type_single, string $expr_class): bool
    {
        if ($expr_class === Equal::class) {
            //This is just a trick to avoid handling every way
            return self::isEqualOrdered($left_type_single, $right_type_single) || self::isEqualOrdered($right_type_single, $left_type_single);
        } else {
            return self::isNotEqualOrdered($left_type_single, $right_type_single) || self::isNotEqualOrdered($right_type_single, $left_type_single);
        }
    }

    private static function isEqualOrdered(Atomic $first_type, Atomic $second_type): bool
    {
        if ($first_type instanceof Atomic\TInt && $second_type instanceof Atomic\TInt) {
            return true;
        }

        if ($first_type instanceof Atomic\TFloat && $second_type instanceof Atomic\TFloat) {
            return true;
        }

        if ($first_type instanceof Atomic\TBool && $second_type instanceof Atomic\TBool) {
            return true;
        }

        return false;
    }

    private static function isNotEqualOrdered(Atomic $first_type, Atomic $second_type): bool
    {
        if ($first_type instanceof Atomic\TInt && $second_type instanceof Atomic\TInt) {
            return true;
        }

        if ($first_type instanceof Atomic\TFloat && $second_type instanceof Atomic\TFloat) {
            return true;
        }

        if ($first_type instanceof Atomic\TBool && $second_type instanceof Atomic\TBool) {
            return true;
        }

        return false;
    }

    /**
     * Whether every possible value is a string literal that isn't numeric in any PHP version: PHP 8 also takes a
     * numeric string with trailing whitespace as numeric
     */
    private static function hasOnlyNonNumericLiterals(Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof Atomic\TLiteralString || is_numeric(rtrim($atomic->value, " \t\n\r\v\f"))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the type is one atomic type, or literals of one kind ('a'|'b', 1|2)
     */
    private static function isSingle(Union $type): bool
    {
        $kinds = [];

        foreach ($type->getAtomicTypes() as $key => $atomic) {
            if ($atomic instanceof Atomic\TLiteralInt) {
                $key = 'int';
            } elseif ($atomic instanceof Atomic\TLiteralString) {
                $key = 'string';
            } elseif ($atomic instanceof Atomic\TLiteralFloat) {
                $key = 'float';
            }

            $kinds[$key] = true;
        }

        return count($kinds) === 1;
    }

    private static function comparesValueObjects(Codebase $codebase, ?Union $left_type, ?Union $right_type): bool
    {
        return $left_type !== null
            && $right_type !== null
            && self::isValueObject($codebase, $left_type)
            && self::isValueObject($codebase, $right_type);
    }

    private static function isValueObject(Codebase $codebase, Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject || !self::isValueComparisonClass($codebase, $atomic->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checked on the class hierarchy: Psalm's type comparison also takes a mock class for any class
     */
    private static function isValueComparisonClass(Codebase $codebase, string $class): bool
    {
        if (!$codebase->classOrInterfaceExists($class)) {
            return false;
        }

        foreach (self::$value_comparison_classes as $value_comparison_class) {
            if (strtolower($class) === strtolower($value_comparison_class)
                || $codebase->classExtendsOrImplements($class, $value_comparison_class)
                || $codebase->interfaceExtends($class, $value_comparison_class)
            ) {
                return true;
            }
        }

        return false;
    }
}
