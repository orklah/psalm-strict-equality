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
