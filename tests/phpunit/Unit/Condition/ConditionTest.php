<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Condition;

use DrevOps\PhpTui\Condition\CompositeCondition;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Condition\ConditionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests condition objects: leaves, composites, serialization.
 */
#[CoversClass(Condition::class)]
#[CoversClass(CompositeCondition::class)]
#[Group('condition')]
final class ConditionTest extends TestCase {

  /**
   * Conditions evaluate against answers as expected.
   *
   * @param \DrevOps\PhpTui\Condition\ConditionInterface $condition
   *   The condition.
   * @param array<string,mixed> $answers
   *   The answers.
   * @param bool $expected
   *   The expected result.
   */
  #[DataProvider('dataProviderMatches')]
  public function testMatches(ConditionInterface $condition, array $answers, bool $expected): void {
    $this->assertSame($expected, $condition->matches($answers));
  }

  /**
   * Data provider for testMatches().
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Condition\ConditionInterface,array<string,mixed>,bool}>
   *   Conditions, answers and expected results.
   */
  public static function dataProviderMatches(): \Iterator {
    yield 'eq true' => [Condition::eq('a', 'x'), ['a' => 'x'], TRUE];
    yield 'eq false' => [Condition::eq('a', 'x'), ['a' => 'y'], FALSE];
    yield 'eq scalar coercion' => [Condition::eq('a', 1), ['a' => '1'], TRUE];
    yield 'eq bool' => [Condition::eq('a', TRUE), ['a' => TRUE], TRUE];
    yield 'eq false operand' => [Condition::eq('a', FALSE), ['a' => FALSE], TRUE];
    yield 'eq missing field' => [Condition::eq('a', 'x'), [], FALSE];
    yield 'eq null matches an unset field' => [Condition::eq('a', NULL), [], TRUE];
    yield 'ne true' => [Condition::ne('a', 'x'), ['a' => 'y'], TRUE];
    yield 'ne false' => [Condition::ne('a', 'x'), ['a' => 'x'], FALSE];
    yield 'in true' => [Condition::in('a', ['x', 'y']), ['a' => 'y'], TRUE];
    yield 'in false' => [Condition::in('a', ['x', 'y']), ['a' => 'z'], FALSE];
    yield 'contains array true' => [Condition::contains('a', 'x'), ['a' => ['x', 'y']], TRUE];
    yield 'contains array false' => [Condition::contains('a', 'z'), ['a' => ['x', 'y']], FALSE];
    yield 'contains string true' => [Condition::contains('a', 'ell'), ['a' => 'hello'], TRUE];
    yield 'contains string false' => [Condition::contains('a', 'zz'), ['a' => 'hello'], FALSE];
    yield 'truthy set' => [Condition::truthy('a'), ['a' => 'x'], TRUE];
    yield 'truthy empty string' => [Condition::truthy('a'), ['a' => ''], FALSE];
    yield 'truthy false' => [Condition::truthy('a'), ['a' => FALSE], FALSE];
    yield 'truthy empty array' => [Condition::truthy('a'), ['a' => []], FALSE];
    yield 'all true' => [Condition::all(Condition::eq('a', 'x'), Condition::eq('b', 'y')), ['a' => 'x', 'b' => 'y'], TRUE];
    yield 'all false' => [Condition::all(Condition::eq('a', 'x'), Condition::eq('b', 'y')), ['a' => 'x', 'b' => 'z'], FALSE];
    yield 'all empty is vacuously true' => [Condition::all(), [], TRUE];
    yield 'any true' => [Condition::any(Condition::eq('a', 'x'), Condition::eq('b', 'y')), ['a' => 'q', 'b' => 'y'], TRUE];
    yield 'any false' => [Condition::any(Condition::eq('a', 'x'), Condition::eq('b', 'y')), ['a' => 'q', 'b' => 'z'], FALSE];
    yield 'any empty' => [Condition::any(), [], FALSE];
    yield 'not true' => [Condition::not(Condition::eq('a', 'x')), ['a' => 'y'], TRUE];
    yield 'not false' => [Condition::not(Condition::eq('a', 'x')), ['a' => 'x'], FALSE];
    yield 'nested composite' => [Condition::all(Condition::eq('a', 'x'), Condition::any(Condition::eq('b', '1'), Condition::eq('b', '2'))), ['a' => 'x', 'b' => '2'], TRUE];
  }

  public function testFields(): void {
    $this->assertSame(['a'], Condition::eq('a', 'x')->fields());
    $this->assertSame(['a', 'b'], Condition::all(Condition::truthy('a'), Condition::not(Condition::truthy('b')), Condition::truthy('a'))->fields());
  }

  public function testToArray(): void {
    $this->assertSame(['field' => 'a', 'eq' => 'x'], Condition::eq('a', 'x')->toArray());
    $this->assertSame(['field' => 'a', 'ne' => 'x'], Condition::ne('a', 'x')->toArray());
    $this->assertSame(['field' => 'a', 'in' => ['x', 'y']], Condition::in('a', ['x', 'y'])->toArray());
    $this->assertSame(['field' => 'a', 'contains' => 'x'], Condition::contains('a', 'x')->toArray());
    $this->assertSame(['field' => 'a'], Condition::truthy('a')->toArray());
    $this->assertSame(['all' => [['field' => 'a'], ['not' => ['field' => 'b']]]], Condition::all(Condition::truthy('a'), Condition::not(Condition::truthy('b')))->toArray());
    $this->assertSame(['any' => [['field' => 'a']]], Condition::any(Condition::truthy('a'))->toArray());
  }

}
