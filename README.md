# psalm-strict-equality

A [Psalm](https://psalm.dev) plugin that reports every `==` and `!=` and can replace them with `===` and `!==` when both sides have the same scalar or array type.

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

A Psalm baseline keeps existing `NotStrictEqualSign` reports from failing the build; new comparisons still raise errors.

`--alter` rewrites a comparison only when each side has a single type and both are strings, ints, floats, bools or arrays.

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

Review the changes before applying them: `'1e1' == '10'` is `true` but `'1e1' === '10'` is `false`, and `===` between arrays also compares the order of their keys.
