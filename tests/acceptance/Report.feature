Feature: NotStrictEqualSign
  The plugin reports == and != written in the code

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

  Scenario: == and != are reported, === and switch are not
    Given I have the following code
      """
      <?php
      function f(int $i): void {
          if ($i == 1) {}
          if ($i != 2) {}
          if ($i <> 3) {}
          if ($i === 4) {}
          switch ($i) {
              case 5:
                  break;
          }
      }
      """
    When I run Psalm
    Then I see these errors
      | Type               | Message                                                |
      | NotStrictEqualSign | Using == is deprecated by orklah/psalm-strict-equality |
      | NotStrictEqualSign | Using != is deprecated by orklah/psalm-strict-equality |
      | NotStrictEqualSign | Using != is deprecated by orklah/psalm-strict-equality |
    And I see no other errors

  Scenario: the issue can be suppressed
    Given I have the following code
      """
      <?php
      function f(int $i): void {
          /** @psalm-suppress NotStrictEqualSign */
          if ($i == 1) {}
      }
      """
    When I run Psalm
    Then I see no errors

  Scenario: == between objects compared by value is not reported
    Given I have the following code
      """
      <?php
      final class Clock extends DateTimeImmutable {}

      function f(DateTimeImmutable $a, DateTimeInterface $b, Clock $c, DateTimeZone $z1, DateTimeZone $z2, ?DateTime $n): void {
          if ($a == $b) {}
          if ($c != $a) {}
          if ($z1 == $z2) {}
          if ($a == $n) {}
      }
      """
    When I run Psalm
    Then I see no errors

  Scenario: templates and intersections of classes compared by value are compared by value
    Given I have the following code
      """
      <?php
      interface Marker {}

      /**
       * @template T of DateTimeInterface
       * @param T $a
       * @param Marker&DateTimeInterface $b
       */
      function f($a, $b, DateTimeInterface $c): void {
          if ($a == $c) {}
          if ($b <> $c) {}
      }
      """
    When I run Psalm
    Then I see no errors

  Scenario: == between an object compared by value and something else is reported
    Given I have the following code
      """
      <?php
      /** @param mixed $m */
      function f(DateTimeImmutable $a, ?DateTimeImmutable $n, $m, object $o): void {
          if ($a == $m) {}
          if ($n != $o) {}
          if ($n == null) {}
      }
      """
    When I run Psalm
    Then I see these errors
      | Type               | Message                                                |
      | NotStrictEqualSign | Using == is deprecated by orklah/psalm-strict-equality |
      | NotStrictEqualSign | Using != is deprecated by orklah/psalm-strict-equality |
      | NotStrictEqualSign | Using == is deprecated by orklah/psalm-strict-equality |
    And I see no other errors

  Scenario: classes listed in valueComparisonClass are compared by value
    Given I have the following config
      """
      <?xml version="1.0"?>
      <psalm errorLevel="1" phpVersion="8.0" findUnusedCode="false">
        <projectFiles>
          <directory name="."/>
        </projectFiles>
        <plugins>
          <pluginClass class="Orklah\StrictEquality\Plugin">
            <valueComparisonClass> \Money </valueComparisonClass>
            <valueComparisonClass></valueComparisonClass>
            <valueComparisonClass>Comparable</valueComparisonClass>
          </pluginClass>
        </plugins>
      </psalm>
      """
    And I have the following code
      """
      <?php
      class Money {}
      final class Euro extends Money {}
      interface Comparable {}
      final class Version implements Comparable {}
      final class Point {}

      function f(Money $m, Euro $e, Version $v1, Comparable $v2, Point $p1, Point $p2): void {
          if ($m == $e) {}
          if ($v1 != $v2) {}
          if ($p1 == $p2) {}
      }
      """
    When I run Psalm
    Then I see these errors
      | Type               | Message                                                |
      | NotStrictEqualSign | Using == is deprecated by orklah/psalm-strict-equality |
    And I see no other errors
