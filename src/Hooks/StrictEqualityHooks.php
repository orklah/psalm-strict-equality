<?php

declare(strict_types=1);

namespace Orklah\StrictEquality\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Config;
use Psalm\FileManipulation;
use Psalm\IssueBuffer;
use Psalm\Node\VirtualNode;
use Psalm\NodeTypeProvider;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TEnumCase;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TObject;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

use function array_key_first;
use function count;
use function in_array;
use function is_array;
use function is_numeric;
use function rtrim;
use function strlen;
use function strtolower;
use function substr;
use function token_get_all;

use const T_IS_EQUAL;
use const T_IS_NOT_EQUAL;

/**
 * Reports the == and != written in the code, and makes --alter replace the ones === and !== give the same result as,
 * for every value of the compared types
 */
final class StrictEqualityHooks implements AfterExpressionAnalysisInterface
{
    /**
     * Classes whose instances are compared by value with ==: === would compare the instances instead
     */
    public const DEFAULT_VALUE_COMPARISON_CLASSES = ['DateTimeInterface', 'DateTimeZone', 'GMP', 'BcMath\Number'];

    /**
     * The defaults and the classes of the <valueComparisonClass> entries of the plugin config
     *
     * @var list<string>
     */
    public static $value_comparison_classes = self::DEFAULT_VALUE_COMPARISON_CLASSES;

    /**
     * Whether --alter also replaces a comparison of a type that comes from a docblock (<strictEqualityFromDocblock>)
     *
     * @var bool
     */
    public static $from_docblock = false;

    private const INT = 1;
    private const BOOL = 2;
    private const NULL = 4;
    /** A literal string that is neither empty nor numeric, or a class-string */
    private const WORD = 8;
    private const EMPTY_STRING = 16;
    private const STRING = 32;
    private const OBJECT = 64;
    private const ENUM = 128;
    /** An object of a class whose instances == compares by value */
    private const VALUE_OBJECT = 256;
    private const OTHER = 512;

    /**
     * The kinds == compares each kind with the way === does. Two strings are compared as numbers only when both are
     * numeric, null is equal to an object or a non-empty string only when it is null, and an enum case is its only
     * instance. No float: an int is accepted where a docblock asks for a float, and stays an int.
     */
    private const STRICT_WITH = [
        self::INT => self::INT,
        self::BOOL => self::BOOL,
        self::NULL => self::NULL | self::WORD | self::OBJECT | self::ENUM | self::VALUE_OBJECT,
        self::WORD => self::WORD | self::EMPTY_STRING | self::STRING | self::NULL,
        self::EMPTY_STRING => self::WORD | self::EMPTY_STRING | self::STRING,
        self::STRING => self::WORD | self::EMPTY_STRING,
        self::OBJECT => self::NULL,
        self::ENUM => self::ENUM | self::NULL,
        self::VALUE_OBJECT => self::NULL,
        self::OTHER => 0,
    ];

    /**
     * By file and position, the operators an analysis of their code needs: code analysed several times (a loop body)
     * is only changed when the change holds for each analysis
     *
     * @var array<string, true>
     */
    private static $kept_operators = [];

    /**
     * By file and position, the operators replaced so far
     *
     * @var array<string, true>
     */
    private static $replaced_operators = [];

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ((!$expr instanceof Equal && !$expr instanceof NotEqual) || $expr instanceof VirtualNode) {
            return null;
        }

        $codebase = $event->getCodebase();
        $statements_source = $event->getStatementsSource();
        $node_provider = $statements_source->getNodeTypeProvider();
        $left_type = $node_provider->getType($expr->left);
        $right_type = $node_provider->getType($expr->right);
        $left_kinds = self::getOperandKinds($codebase, $node_provider, $expr->left, $left_type);
        $right_kinds = self::getOperandKinds($codebase, $node_provider, $expr->right, $right_type);

        $is_suppressed = false;

        if (($left_kinds & self::VALUE_OBJECT)
            && ($right_kinds & self::VALUE_OBJECT)
            && (($left_kinds | $right_kinds) & ~(self::VALUE_OBJECT | self::NULL)) === 0
        ) {
            $is_strict = false;
        } else {
            $issue = new NotStrictEqualSign(
                'Using ' . $expr->getOperatorSigil() . ' is deprecated by orklah/psalm-strict-equality',
                new CodeLocation($statements_source, $expr),
            );
            $suppressed_issues = $statements_source->getSuppressedIssues();
            IssueBuffer::accepts($issue, $suppressed_issues);

            // not IssueBuffer::isSuppressed(), which takes every issue of a loop pass as suppressed and records it
            $is_suppressed = in_array('NotStrictEqualSign', $suppressed_issues, true)
                || in_array('all', $suppressed_issues, true)
                || !$codebase->config->reportIssueInFile('NotStrictEqualSign', $statements_source->getFilePath())
                || $codebase->config->getReportingLevelForIssue($issue) === Config::REPORT_SUPPRESS;

            $class_like = $statements_source->getFQCLN();

            // Psalm analyses a trait method for each class using it, maybe in another process, so one analysis can't
            // keep another from replacing the operator: classOrInterfaceOrEnumExists() is false only for a trait
            $is_strict = ($class_like === null || $codebase->classOrInterfaceOrEnumExists($class_like))
                && $left_type !== null
                && $right_type !== null
                && (self::$from_docblock || (!$left_type->from_docblock && !$right_type->from_docblock))
                && self::compareStrictly($left_kinds, $right_kinds, $codebase->analysis_php_version_id >= 80000);
        }

        if (!$codebase->alter_code) {
            return null;
        }

        $file_path = $statements_source->getFilePath();
        $operator = self::findOperator($codebase->getFileContents($file_path), $expr);

        if ($operator === null) {
            return null;
        }

        [$position, $text] = $operator;
        $key = $file_path . ':' . $position;

        if (!$is_strict) {
            self::$kept_operators[$key] = true;

            // Psalm keeps the last replacement of a range, so this undoes what an earlier analysis replaced
            if (isset(self::$replaced_operators[$key])) {
                $event->setFileReplacements([new FileManipulation($position, $position + strlen($text), $text)]);
            }

            return null;
        }

        if ($is_suppressed || isset(self::$kept_operators[$key])) {
            return null;
        }

        self::$replaced_operators[$key] = true;
        $event->setFileReplacements([
            new FileManipulation($position, $position + strlen($text), $expr instanceof Equal ? '===' : '!=='),
        ]);

        return null;
    }

    private static function compareStrictly(int $left_kinds, int $right_kinds, bool $is_php_8): bool
    {
        // before PHP 8, 0 == 'abc' is true, and a key of an array<string, …> may be an int
        if (!$is_php_8 && (($left_kinds | $right_kinds) & self::STRING)) {
            return false;
        }

        foreach (self::STRICT_WITH as $kind => $strict_with) {
            if (($left_kinds & $kind) && ($right_kinds & ~$strict_with)) {
                return false;
            }
        }

        return true;
    }

    private static function getOperandKinds(
        Codebase $codebase,
        NodeTypeProvider $node_provider,
        Expr $operand,
        ?Union $type
    ): int {
        if ($type === null) {
            return self::OTHER;
        }

        $kinds = self::getKinds($codebase, $type);

        if ($type->possibly_undefined
            || $type->possibly_undefined_from_try
            || self::mayReadMissingOffset($node_provider, $operand)
        ) {
            $kinds |= self::NULL;
        }

        return $kinds;
    }

    private static function getKinds(Codebase $codebase, Union $type): int
    {
        $kinds = 0;

        foreach ($type->getAtomicTypes() as $atomic) {
            $kinds |= self::getKind($codebase, $atomic);
        }

        return $kinds;
    }

    private static function getKind(Codebase $codebase, Atomic $atomic): int
    {
        if ($atomic instanceof TInt) {
            return self::INT;
        }

        if ($atomic instanceof TBool) {
            return self::BOOL;
        }

        if ($atomic instanceof TNull) {
            return self::NULL;
        }

        if ($atomic instanceof TLiteralString) {
            if ($atomic->value === '') {
                return self::EMPTY_STRING;
            }

            // a numeric string followed by whitespace is numeric since PHP 8.0
            return is_numeric(rtrim($atomic->value, " \t\n\r\v\f")) ? self::STRING : self::WORD;
        }

        if ($atomic instanceof TClassString) {
            return self::WORD;
        }

        if ($atomic instanceof TString) {
            return self::STRING;
        }

        // Psalm 4 has no enums
        if ($atomic instanceof TEnumCase) {
            return self::ENUM;
        }

        if ($atomic instanceof TNamedObject) {
            return self::getObjectKind($codebase, $atomic);
        }

        if ($atomic instanceof TObject) {
            return self::OBJECT;
        }

        if ($atomic instanceof TTemplateParam) {
            return self::getKinds($codebase, $atomic->as);
        }

        return self::OTHER;
    }

    private static function getObjectKind(Codebase $codebase, TNamedObject $object): int
    {
        $kind = self::OBJECT;
        $intersected_types = [$object];

        foreach ($object->extra_types ?: [] as $extra_type) {
            $intersected_types[] = $extra_type;
        }

        foreach ($intersected_types as $intersected_type) {
            if (!$intersected_type instanceof TNamedObject) {
                continue;
            }

            $class = $intersected_type->value;

            if (!$codebase->classOrInterfaceExists($class)) {
                if ($codebase->classOrInterfaceOrEnumExists($class)) {
                    $kind = self::ENUM;
                }

                continue;
            }

            foreach (self::$value_comparison_classes as $value_comparison_class) {
                if (strtolower($class) === strtolower($value_comparison_class)
                    || $codebase->classExtendsOrImplements($class, $value_comparison_class)
                    || $codebase->interfaceExtends($class, $value_comparison_class)
                ) {
                    return self::VALUE_OBJECT;
                }
            }
        }

        return $kind;
    }

    /**
     * Reading an offset an array doesn't have gives null, and so does reading a property of that null, or a nullsafe
     * fetch or call on it
     */
    private static function mayReadMissingOffset(NodeTypeProvider $node_provider, Expr $operand): bool
    {
        if ($operand instanceof ErrorSuppress) {
            return true;
        }

        if ($operand instanceof PropertyFetch
            || $operand instanceof NullsafePropertyFetch
            || $operand instanceof NullsafeMethodCall
        ) {
            return self::mayReadMissingOffset($node_provider, $operand->var);
        }

        if (!$operand instanceof ArrayDimFetch) {
            return false;
        }

        // a missing offset used as the offset reads the '' key
        if ($operand->dim !== null && self::mayReadMissingOffset($node_provider, $operand->dim)) {
            return true;
        }

        $array_type = $node_provider->getType($operand->var);
        $offset_type = $operand->dim ? $node_provider->getType($operand->dim) : null;

        if ($array_type === null || $offset_type === null) {
            return true;
        }

        $offset_atomics = $offset_type->getAtomicTypes();

        if (count($offset_atomics) !== 1) {
            return true;
        }

        $offset_atomic = $offset_atomics[array_key_first($offset_atomics)];

        if (!$offset_atomic instanceof TLiteralString && !$offset_atomic instanceof TLiteralInt) {
            return true;
        }

        foreach ($array_type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TKeyedArray
                || !isset($atomic->properties[$offset_atomic->value])
                || $atomic->properties[$offset_atomic->value]->possibly_undefined
            ) {
                return true;
            }
        }

        return self::mayReadMissingOffset($node_provider, $operand->var);
    }

    /**
     * The position and the text of the operator, which is between the operands along with whitespace, comments and
     * parentheses
     *
     * @return array{int, string}|null
     */
    private static function findOperator(string $file_contents, BinaryOp $expr): ?array
    {
        $gap_start = $expr->left->getEndFilePos() + 1;
        $gap_end = $expr->right->getStartFilePos();

        if ($gap_start <= 0 || $gap_end <= $gap_start) {
            return null;
        }

        $operator = null;
        $position = $gap_start - strlen('<?php ');

        foreach (token_get_all('<?php ' . substr($file_contents, $gap_start, $gap_end - $gap_start)) as $token) {
            $text = is_array($token) ? $token[1] : $token;

            if (is_array($token) && in_array($token[0], [T_IS_EQUAL, T_IS_NOT_EQUAL], true)) {
                if ($operator !== null) {
                    return null;
                }

                $operator = [$position, $text];
            }

            $position += strlen($text);
        }

        return $operator;
    }
}
