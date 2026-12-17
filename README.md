# psalm-strict-equality

[![CI](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml/badge.svg)](https://github.com/orklah/psalm-strict-equality/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality)
[![Downloads](https://img.shields.io/packagist/dt/orklah/psalm-strict-equality)](https://packagist.org/packages/orklah/psalm-strict-equality/stats)
[![License](https://img.shields.io/packagist/l/orklah/psalm-strict-equality)](LICENSE)

A [Psalm](https://psalm.dev) plugin that reports every `==` and `!=` and can replace them with `===` and `!==` where that cannot change the result.

## What it does

Every `==` and `!=` written in the code is reported as `NotStrictEqualSign`. Psalm's `--alter` mode rewrites the ones it can.

```php
function compare(int $i, string $s, ?int $n): void
{
    if ($i == 0) {}   // NotStrictEqualSign, --alter makes it ===
    if ($s != 'x') {} // NotStrictEqualSign, --alter makes it !==
    if ($i == $n) {}  // NotStrictEqualSign, --alter leaves it
    if ($i === 0) {}  // no issue
}
```

Comparisons Psalm generates itself, such as the cases of a `switch`, are not reported.

`==` between two `DateTimeInterface` or `DateTimeZone` objects is not reported either: `===` would compare the instances, not their values. To add your own classes, list them in `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Orklah\StrictEquality\Plugin">
        <valueComparisonClass>App\Money</valueComparisonClass>
    </pluginClass>
</plugins>
```

A Psalm baseline keeps existing `NotStrictEqualSign` reports from failing the build; new comparisons still raise errors.

`--alter` rewrites a comparison only when each side has a single type and both are ints, floats or bools, or both are strings and one of them is a literal that isn't numeric. Two numeric strings compare as numbers with `==` (`'1e1' == '10'` is `true`), and `===` between arrays also compares the order of their keys, so those comparisons are left as they are.

A comparison whose type comes from a docblock is still reported, but `--alter` does not rewrite it. To rewrite those too, set `strictEqualityFromDocblock` in `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Orklah\StrictEquality\Plugin">
        <strictEqualityFromDocblock value="true"/>
    </pluginClass>
</plugins>
```

## Installation

It requires PHP 7.3 or later and Psalm 4.6.1 through 7.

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
