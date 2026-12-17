Feature: --alter
  Psalm's --alter mode replaces == and != with === and !== when the result stays the same

  Background:
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin"/>
        </plugins>
      </psalm>
      """

  Scenario: ints and bools
    Given I have the following code
      """
      <?php
      function f(int $i, int $j, bool $b): void {
          if ($i == 0) {}
          if ($i != $j) {}
          if ($b == true) {}
          if ($i == null) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      function f(int $i, int $j, bool $b): void {
          if ($i === 0) {}
          if ($i !== $j) {}
          if ($b === true) {}
          if ($i == null) {}
      }
      """

  Scenario: a string and a literal that isn't numeric
    Given I have the following code
      """
      <?php
      /** @param 'abc'|'10' $either */
      function f(string $s, string $t, string $either): void {
          if ($s == 'abc') {}
          if ('abc' != $s) {}
          if ($s == '10') {}
          if ($s == '1e1') {}
          if ($s == '42 ') {}
          if ($s == $either) {}
          if ($s == $t) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /** @param 'abc'|'10' $either */
      function f(string $s, string $t, string $either): void {
          if ($s === 'abc') {}
          if ('abc' !== $s) {}
          if ($s == '10') {}
          if ($s == '1e1') {}
          if ($s == '42 ') {}
          if ($s == $either) {}
          if ($s == $t) {}
      }
      """

  Scenario: arrays, unions and objects are left as they are
    Given I have the following code
      """
      <?php
      final class Point {}

      function f(array $a, array $b, ?int $n, int $i, Point $p, Point $q): void {
          if ($a == $b) {}
          if ($n == $i) {}
          if ($p == $q) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      final class Point {}

      function f(array $a, array $b, ?int $n, int $i, Point $p, Point $q): void {
          if ($a == $b) {}
          if ($n == $i) {}
          if ($p == $q) {}
      }
      """

  Scenario: types from a docblock are left as they are by default
    Given I have the following code
      """
      <?php
      /** @param int $i */
      function f($i): void {
          if ($i == 0) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /** @param int $i */
      function f($i): void {
          if ($i == 0) {}
      }
      """

  Scenario: strictEqualityFromDocblock replaces comparisons of types from a docblock
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <strictEqualityFromDocblock value="true"/>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      /** @param int $i */
      function f($i): void {
          if ($i == 0) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /** @param int $i */
      function f($i): void {
          if ($i === 0) {}
      }
      """

  Scenario: floats are left as they are: a float from a docblock may be an int
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <strictEqualityFromDocblock value="true"/>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      /**
       * @param float $price
       * @param int $count
       */
      function f($price, $count, float $native): bool {
          return $price == 1.0 || $native == 1.5 || round($native) == 2.0 || $count == 1;
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /**
       * @param float $price
       * @param int $count
       */
      function f($price, $count, float $native): bool {
          return $price == 1.0 || $native == 1.5 || round($native) == 2.0 || $count === 1;
      }
      """

  Scenario: only the operator changes
    Given I have the following code
      """
      <?php
      function f(int $a, int $b, string $s): bool {
          return $a==$b
              || ($a % 7) == ($b)
              || (($a)) != (($b))
              || $a /* == */ == /* != */ $b
              || $a // ==
                  <> # !=
                  $b
              || "a == b" == $s;
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      function f(int $a, int $b, string $s): bool {
          return $a===$b
              || ($a % 7) === ($b)
              || (($a)) !== (($b))
              || $a /* == */ === /* != */ $b
              || $a // ==
                  !== # !=
                  $b
              || "a == b" === $s;
      }
      """

  Scenario: before PHP 8, a string is only compared strictly with a literal or a class-string
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="7.4" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <strictEqualityFromDocblock value="true"/>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      final class Foo {}

      /** @param class-string $c */
      function f(int $i, string $s, ?string $n, string $c): void {
          if ($i == 0) {}
          if ($i == "abc") {}
          if ($s == "abc") {}
          if ("" != $s) {}
          if ($n == "abc") {}
          if ($c == Foo::class) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      final class Foo {}

      /** @param class-string $c */
      function f(int $i, string $s, ?string $n, string $c): void {
          if ($i === 0) {}
          if ($i == "abc") {}
          if ($s == "abc") {}
          if ("" != $s) {}
          if ($n == "abc") {}
          if ($c === Foo::class) {}
      }
      """

  Scenario: null with words and objects
    Given I have the following code
      """
      <?php
      final class Foo {}

      function f(?string $s, ?Foo $o, ?DateTimeImmutable $d, Closure $fn, ?int $i, string $e): void {
          if ($s == "abc") {}
          if ($o == null) {}
          if (null != $d) {}
          if ($fn == null) {}
          if ($i == null) {}
          if ($s == "") {}
          if ($e == null) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      final class Foo {}

      function f(?string $s, ?Foo $o, ?DateTimeImmutable $d, Closure $fn, ?int $i, string $e): void {
          if ($s === "abc") {}
          if ($o === null) {}
          if (null !== $d) {}
          if ($fn === null) {}
          if ($i == null) {}
          if ($s == "") {}
          if ($e == null) {}
      }
      """

  Scenario: enum cases
    Given I have Psalm newer than "5.0.0" (because of "enums")
    And I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.1" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin"/>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      enum Suit { case Hearts; case Spades; }
      interface HasName {}
      enum Level: int implements HasName { case Low = 0; }

      function f(Suit $a, ?Suit $b, Level $l, HasName $n): void {
          if ($a == Suit::Hearts) {}
          if ($a != $b) {}
          if ($b == null) {}
          if ($l == Level::Low) {}
          if ($l == 0) {}
          if ($n == Level::Low) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      enum Suit { case Hearts; case Spades; }
      interface HasName {}
      enum Level: int implements HasName { case Low = 0; }

      function f(Suit $a, ?Suit $b, Level $l, HasName $n): void {
          if ($a === Suit::Hearts) {}
          if ($a !== $b) {}
          if ($b === null) {}
          if ($l === Level::Low) {}
          if ($l == 0) {}
          if ($n == Level::Low) {}
      }
      """

  Scenario: comparisons whose result can change are left as they are
    Given I have the following code
      """
      <?php
      /**
       * @param numeric-string $n
       * @param mixed $m
       * @param array-key $k
       * @param scalar $sc
       */
      function f(int $i, float $f, bool $b, string $s, ?int $ni, ?string $ns, array $arr, $n, $m, $k, $sc, object $o): void {
          if ($i == $s) {}
          if ($i == $f) {}
          if ($i == $b) {}
          if ($ni == $i) {}
          if ($s == $ns) {}
          if ($s == "1") {}
          if ($s == " 1") {}
          if ($s == "1 ") {}
          if ($s == $n) {}
          if ($ns == "") {}
          if ($arr == []) {}
          if ($arr != null) {}
          if ($o == $o) {}
          if ($o == true) {}
          if ($m == 1) {}
          if ($k == 1) {}
          if ($sc == "a") {}
          if ($b == null) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /**
       * @param numeric-string $n
       * @param mixed $m
       * @param array-key $k
       * @param scalar $sc
       */
      function f(int $i, float $f, bool $b, string $s, ?int $ni, ?string $ns, array $arr, $n, $m, $k, $sc, object $o): void {
          if ($i == $s) {}
          if ($i == $f) {}
          if ($i == $b) {}
          if ($ni == $i) {}
          if ($s == $ns) {}
          if ($s == "1") {}
          if ($s == " 1") {}
          if ($s == "1 ") {}
          if ($s == $n) {}
          if ($ns == "") {}
          if ($arr == []) {}
          if ($arr != null) {}
          if ($o == $o) {}
          if ($o == true) {}
          if ($m == 1) {}
          if ($k == 1) {}
          if ($sc == "a") {}
          if ($b == null) {}
      }
      """

  Scenario: an array offset that may be missing is null
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <strictEqualityFromDocblock value="true"/>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      /**
       * @param array<string, int> $counts
       * @param array<string, string> $row
       * @param array{id: int, name?: string} $shape
       * @param array<string, Item> $items
       * @param array<string, 'id'> $keys
       */
      function f(array $counts, array $row, array $shape, string $k, array $items, array $keys): void {
          if ($counts["a"] == 0) {}
          if ($counts[$k] != 1) {}
          if ($row["name"] == "") {}
          if ($row["status"] == "active") {}
          if ($shape["id"] == 0) {}
          if ($shape["name"] == "") {}
          if (isset($counts["b"]) && $counts["b"] == 0) {}
          if (($counts["c"] ?? 0) == 0) {}
          if ($items[$k]?->count == 0) {}
          if ($items[$k]?->count() == 0) {}
          if ($shape[$keys["x"]] == 0) {}
      }

      final class Item {
          public int $count = 0;
          public function count(): int { return 0; }
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /**
       * @param array<string, int> $counts
       * @param array<string, string> $row
       * @param array{id: int, name?: string} $shape
       * @param array<string, Item> $items
       * @param array<string, 'id'> $keys
       */
      function f(array $counts, array $row, array $shape, string $k, array $items, array $keys): void {
          if ($counts["a"] == 0) {}
          if ($counts[$k] != 1) {}
          if ($row["name"] == "") {}
          if ($row["status"] === "active") {}
          if ($shape["id"] === 0) {}
          if ($shape["name"] == "") {}
          if (isset($counts["b"]) && $counts["b"] === 0) {}
          if (($counts["c"] ?? 0) === 0) {}
          if ($items[$k]?->count == 0) {}
          if ($items[$k]?->count() == 0) {}
          if ($shape[$keys["x"]] == 0) {}
      }

      final class Item {
          public int $count = 0;
          public function count(): int { return 0; }
      }
      """

  Scenario: a comparison in a loop is replaced only when it is safe in each pass
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <strictEqualityFromDocblock value="true"/>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      /** @param list<string> $names */
      function f(array $names): void {
          $last = 0;
          $count = 0;
          foreach ($names as $name) {
              if ($last <> 1) {
                  ++$count;
              }
              if ($count == 2) {
                  echo $count;
              }
              $last = $name;
          }
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      /** @param list<string> $names */
      function f(array $names): void {
          $last = 0;
          $count = 0;
          foreach ($names as $name) {
              if ($last <> 1) {
                  ++$count;
              }
              if ($count === 2) {
                  echo $count;
              }
              $last = $name;
          }
      }
      """

  Scenario: code in a trait is left as it is: each class using it may be analysed in another process
    Given I have the following code
      """
      <?php
      trait T {
          public function isOne(): bool {
              return $this->v == 1;
          }
          public function isNamed(): bool {
              return $this->name == "one";
          }
          public function isClosed(): bool {
              return (function (int $i): bool { return $i == 0; })(0);
          }
      }

      final class A {
          use T;
          public int $v = 0;
          public string $name = "";
          public function isTwo(): bool {
              return $this->v == 2;
          }
      }

      final class B {
          use T;
          public string $v = "";
          public string $name = "";
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      trait T {
          public function isOne(): bool {
              return $this->v == 1;
          }
          public function isNamed(): bool {
              return $this->name == "one";
          }
          public function isClosed(): bool {
              return (function (int $i): bool { return $i == 0; })(0);
          }
      }

      final class A {
          use T;
          public int $v = 0;
          public string $name = "";
          public function isTwo(): bool {
              return $this->v === 2;
          }
      }

      final class B {
          use T;
          public string $v = "";
          public string $name = "";
      }
      """

  Scenario: a suppressed comparison is left as it is
    Given I have the following code
      """
      <?php
      function f(int $i): void {
          /** @psalm-suppress NotStrictEqualSign */
          if ($i == 0) {}
          if ($i == 1) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      function f(int $i): void {
          /** @psalm-suppress NotStrictEqualSign */
          if ($i == 0) {}
          if ($i === 1) {}
      }
      """

  Scenario: a comparison the config suppresses is left as it is
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <issueHandlers>
          <PluginIssue name="NotStrictEqualSign" errorLevel="suppress"/>
        </issueHandlers>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin"/>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      function f(int $i): void {
          if ($i == 0) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      function f(int $i): void {
          if ($i == 0) {}
      }
      """

  Scenario: a comparison reported as info is replaced
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <issueHandlers>
          <PluginIssue name="NotStrictEqualSign" errorLevel="info"/>
        </issueHandlers>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin"/>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      function f(int $i): void {
          if ($i == 0) {}
      }
      """
    When I run Psalm with --alter
    Then the code is now
      """
      <?php
      function f(int $i): void {
          if ($i === 0) {}
      }
      """
