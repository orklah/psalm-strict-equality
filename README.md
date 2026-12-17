# psalm-strict-equality

[![CI](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml/badge.svg)](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality)
[![Downloads](https://img.shields.io/packagist/dt/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality/stats)
[![License](https://img.shields.io/packagist/l/orklah/psalm-strict-equality)](LICENSE)

A [Psalm](https://psalm.dev) plugin that reports every `==` and `!=` and can replace them with `===` and `!==` where that cannot change the result.

## What it does

Every `==` and `!=` written in the code is reported as `NotStrictEqualSign`. Psalm's `--alter` mode replaces the ones whose result `===` and `!==` give for every value of the compared types.

```php
// for PHP 8 or later
function compare(int $i, ?string $s, string $t, ?Foo $o, float $f): void
{
    if ($i == 0) {}     // NotStrictEqualSign, --alter makes it ===
    if ($s != 'x') {}   // NotStrictEqualSign, --alter makes it !==
    if ($o == null) {}  // NotStrictEqualSign, --alter makes it ===
    if ($t == '10') {}  // NotStrictEqualSign, --alter leaves it: '10' == '1e1' is true
    if ($t == $s) {}    // NotStrictEqualSign, --alter leaves it
    if ($i == null) {}  // NotStrictEqualSign, --alter leaves it: 0 == null is true
    if ($f == 1.0) {}   // NotStrictEqualSign, --alter leaves it
    if ($i === 0) {}    // no issue
}
```

Comparisons Psalm generates itself, such as the cases of a `switch`, are not reported.

`==` and `!=` between two `DateTimeInterface`, `DateTimeZone`, `GMP` or `BcMath\Number` objects are not reported either, also when a side may be null (but not when a side is only null): `===` would compare the instances, not their values. To add your own classes, list them in `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Orklah\StrictEquality\Plugin">
        <valueComparisonClass>App\Money</valueComparisonClass>
    </pluginClass>
</plugins>
```

A Psalm baseline keeps existing `NotStrictEqualSign` reports from failing the build; new comparisons still raise errors.

`--alter` replaces a comparison of:

* two ints, two bools or two enum cases;
* null and an object, an enum case, or a string literal that is neither empty nor numeric;
* a string and a string literal that isn't numeric, or a `class-string`. Before PHP 8, both sides must be such literals or `class-string`s, as `0 == 'abc'` is true there and a string key of an array may be an int.

Floats are never replaced: an int is accepted where a docblock asks for a float, and stays an int. An array offset that may be missing counts as null. Only the operator changes, so comments and parentheses around it stay. A loop body changes only when each pass of its analysis allows it. Code in a trait is left as it is, as Psalm may analyse it for each class using it in another process. A comparison whose issue is suppressed is left as it is.

A comparison whose type comes from a docblock is still reported, but `--alter` does not rewrite it. To rewrite those too, set `strictEqualityFromDocblock` in `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Orklah\StrictEquality\Plugin">
        <strictEqualityFromDocblock value="true"/>
    </pluginClass>
</plugins>
```

## Installation

It requires PHP 7.3 or later and Psalm 4.19 through 7.43. Psalm 7.44 reports and replaces `==` itself, so the plugin doesn't install with it: see [Moving to Psalm 7.44](#moving-to-psalm-744).

```
composer require --dev orklah/psalm-strict-equality
vendor/bin/psalm-plugin enable orklah/psalm-strict-equality
```

## Running the fix

```
vendor/bin/psalm --alter --plugin=vendor/orklah/psalm-strict-equality/src/Plugin.php
```

Run it after enabling the plugin. Add `--dry-run` to see the changes without making them.

## Moving to Psalm 7.44

Psalm 7.44 reports `==`, `!=` and `<>` as [`LooseEqualityComparison`](https://psalm.dev/docs/running_psalm/issues/LooseEqualityComparison/) and Psalter replaces them by the same rules as this plugin. Remove the plugin before you upgrade:

```
vendor/bin/psalm-plugin disable orklah/psalm-strict-equality
composer remove --dev orklah/psalm-strict-equality
```

| Plugin | Psalm 7.44 |
|---|---|
| `NotStrictEqualSign` in a baseline, a `@psalm-suppress` or `<issueHandlers>` | `LooseEqualityComparison` |
| `<valueComparisonClass>App\Money</valueComparisonClass>` | `<valueComparedClasses><class name="App\Money"/></valueComparedClasses>` at the top level of `psalm.xml` |
| `vendor/bin/psalm --alter --plugin=vendor/orklah/psalm-strict-equality/src/Plugin.php` | `vendor/bin/psalter --issues=LooseEqualityComparison` |
| `<strictEqualityFromDocblock value="true"/>` | no setting: Psalter also replaces comparisons of types from a docblock |

## Development

`composer check` runs PHP CS Fixer (PER Coding Style 3.0), Psalm on the plugin and the acceptance tests in `tests/acceptance`. `composer cs-fix` fixes the coding style.
