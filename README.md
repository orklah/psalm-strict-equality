# psalm-strict-equality

[![CI](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml/badge.svg)](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality)
[![Downloads](https://img.shields.io/packagist/dt/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality/stats)
[![License](https://img.shields.io/packagist/l/orklah/psalm-strict-equality)](LICENSE)

A [Psalm](https://psalm.dev) plugin that reports every `==` and `!=` and can replace them with `===` and `!==` where that cannot change the result.

## What it does

Every `==` and `!=` written in the code is reported as `NotStrictEqualSign`. Psalm's `--alter` mode replaces the ones whose result `===` and `!==` give for every value of the compared types.

```php
function compare(int $i, ?string $s, string $t, ?Foo $o, float $f): void
{
    if ($i == 0) {}     // NotStrictEqualSign, --alter makes it ===
    if ($s != 'x') {}   // NotStrictEqualSign, --alter makes it !==
    if ($o == null) {}  // NotStrictEqualSign, --alter makes it ===
    if ($t == '10') {}  // NotStrictEqualSign, --alter leaves it: '10' == '1e1' is true
    if ($t == $s) {}    // NotStrictEqualSign, --alter leaves it
    if ($i == null) {}  // NotStrictEqualSign, --alter leaves it: 0 == null is true
    if ($f == 1.0) {}   // NotStrictEqualSign, --alter leaves it: a float may hold an int
    if ($i === 0) {}    // no issue
}
```

Comparisons Psalm generates itself, such as the cases of a `switch`, are not reported.

`==` between two `DateTimeInterface`, `DateTimeZone`, `GMP` or `BcMath\Number` objects is not reported either, also when a side may be null: `===` would compare the instances, not their values. To add your own classes, list them in `psalm.xml`:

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
* a string and a string literal that isn't numeric, or a `class-string`. Before PHP 8 only a literal or a `class-string` on both sides, as `0 == 'abc'` is true there and a string key of an array may be an int.

An array offset that may be missing counts as null. Only the operator changes, so comments and parentheses around it stay. Code Psalm analyses more than once (a loop body, a trait method) changes only when each analysis allows it, and a comparison whose issue is suppressed is left as it is.

A comparison whose type comes from a docblock is still reported, but `--alter` does not rewrite it. To rewrite those too, set `strictEqualityFromDocblock` in `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Orklah\StrictEquality\Plugin">
        <strictEqualityFromDocblock value="true"/>
    </pluginClass>
</plugins>
```

## Installation

It requires PHP 7.3 or later and Psalm 4.19 through 7.

```
composer require --dev orklah/psalm-strict-equality
vendor/bin/psalm-plugin enable orklah/psalm-strict-equality
```

## Running the fix

```
vendor/bin/psalm --alter --plugin=vendor/orklah/psalm-strict-equality/src/Plugin.php --dry-run
```

Run it after enabling the plugin. Remove `--dry-run` to apply the changes.

## Development

`composer check` runs PHP CS Fixer (PER Coding Style 3.0), Psalm on the plugin and the acceptance tests in `tests/acceptance`. `composer cs-fix` fixes the coding style.
