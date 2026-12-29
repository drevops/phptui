<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Field;

use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableTrait;
use DrevOps\PhpTui\Field\Capability\TextEditCapableTrait;
use DrevOps\PhpTui\Field\Number;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Testing\ArrayKeyStream;
use DrevOps\PhpTui\Testing\FieldRunner;
use DrevOps\PhpTui\Theme\DefaultTheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the number field.
 */
#[CoversClass(Number::class)]
#[CoversTrait(TextEditCapableTrait::class)]
#[CoversTrait(PlaceholderCapableTrait::class)]
#[Group('field')]
final class NumberTest extends TestCase {

  public function testTypesDigitsAndAcceptsInt(): void {
    $field = new Number();

    $value = FieldRunner::run($field, ArrayKeyStream::of('8080', Key::named(KeyName::Enter)));

    $this->assertSame(8080, $value);
    $this->assertTrue($field->isComplete());
  }

  public function testRejectsNonDigits(): void {
    $field = new Number();

    $value = FieldRunner::run($field, ArrayKeyStream::of('4a2 x!', Key::named(KeyName::Enter)));

    $this->assertSame(42, $value);
  }

  public function testLeadingMinusOnly(): void {
    $field = new Number();

    $field->handle(Key::char('-'));
    $field->handle(Key::char('7'));
    // A second minus, no longer at the start, is ignored.
    $field->handle(Key::char('-'));
    $field->handle(Key::named(KeyName::Enter));

    $this->assertSame(-7, $field->value());
  }

  public function testMinusRejectedMidBuffer(): void {
    $field = new Number('12');

    $field->handle(Key::named(KeyName::Left));
    $field->handle(Key::named(KeyName::Left));
    // The cursor is at the start, but a minus cannot join an existing one.
    $field->handle(Key::char('-'));
    $field->handle(Key::named(KeyName::Enter));

    $this->assertSame(-12, $field->value());
  }

  /**
   * Tests the edits of a number that a minus sign allows and refuses.
   *
   * @param string $default
   *   The initial value.
   * @param list<\DrevOps\PhpTui\Input\Key> $keys
   *   The keys to handle.
   * @param string $buffer
   *   The expected text.
   * @param int $value
   *   The expected value.
   */
  #[DataProvider('dataProviderEditsAroundMinus')]
  public function testEditsAroundMinus(string $default, array $keys, string $buffer, int $value): void {
    $field = new Number($default, bounds: new NumberBounds(-100, 100));

    foreach ($keys as $key) {
      $field->handle($key);
    }

    $this->assertSame($buffer, $field->buffer());
    $this->assertSame($value, $field->value());
    $this->assertNull($field->error());
  }

  /**
   * Data provider for testEditsAroundMinus().
   *
   * @return \Iterator<string,array{string,list<\DrevOps\PhpTui\Input\Key>,string,int}>
   *   The initial value, the keys, the expected text and the expected value.
   */
  public static function dataProviderEditsAroundMinus(): \Iterator {
    $left = Key::named(KeyName::Left);
    $right = Key::named(KeyName::Right);
    $backspace = Key::named(KeyName::Backspace);

    yield 'digit typed before minus' => ['-3', [$left, $left, Key::char('5')], '-3', -3];
    yield 'digit typed before lone minus' => ['', [Key::char('-'), $left, Key::char('5')], '-', 0];
    yield 'digits pasted before minus' => ['-3', [$left, $left, Key::pasted('12')], '-3', -3];
    yield 'mixed paste before minus' => ['-3', [$left, $left, Key::pasted('1,2 kg')], '-3', -3];
    yield 'negative paste before minus' => ['-3', [$left, $left, Key::pasted('-5')], '-3', -3];
    yield 'digit typed after refused digit' => ['-3', [$left, $left, Key::char('5'), $right, Key::char('4')], '-43', -43];
    yield 'digit typed after minus' => ['-3', [$left, Key::char('5')], '-53', -53];
    yield 'digit typed at end' => ['-3', [Key::char('5')], '-35', -35];
    yield 'digits pasted after minus' => ['-3', [$left, Key::pasted('1,2 kg')], '-123', -123];
    yield 'negative paste after minus' => ['-3', [$left, Key::pasted('-5')], '-53', -53];
    yield 'second minus at start' => ['-3', [$left, $left, Key::char('-')], '-3', -3];
    yield 'minus deleted then digit typed' => ['-3', [$left, $backspace, Key::char('5')], '53', 53];
    yield 'digit deleted then digit typed' => ['-34', [$left, $backspace, Key::char('5')], '-54', -54];
    yield 'whole value replaced' => ['-3', [$backspace, $backspace, Key::char('5')], '5', 5];
    yield 'stepped up' => ['-3', [$left, $left, Key::named(KeyName::Up)], '-2', -2];
    yield 'stepped down' => ['-3', [$left, $left, Key::named(KeyName::Down)], '-4', -4];
    yield 'minus between pasted digits' => ['', [Key::pasted('5-3')], '53', 53];
    yield 'digit typed before positive number' => ['3', [$left, Key::char('5')], '53', 53];
  }

  public function testEmptyBufferAcceptsZero(): void {
    $field = new Number();

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame(0, $value);
  }

  public function testSeededFromCurrentAndRendersCaret(): void {
    $field = new Number('42');

    $this->assertStringContainsString('42', $field->view(new DefaultTheme()));
    $this->assertStringContainsString('█', $field->view(new DefaultTheme()));
  }

  public function testArrowsInertAndUnhintedWithoutBounds(): void {
    $field = new Number('5');

    // With no bounds the arrows fall through to the inert text handling.
    $field->handle(Key::named(KeyName::Up));
    $field->handle(Key::named(KeyName::Down));

    $this->assertSame(5, $field->value());

    // Without bounds it contributes only the shared accept/cancel hints.
    $labels = array_map(static fn(Hint $hint): string => $hint->label, $field->hints());
    $this->assertSame(['accept', 'cancel'], $labels);
  }

  public function testStepByInertWithoutBounds(): void {
    $field = new Number('5');

    $field->stepBy(1);

    $this->assertSame(5, $field->value());
  }

  public function testCancel(): void {
    $field = new Number('5');

    FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Escape)));

    $this->assertTrue($field->isCancelled());
  }

  public function testUpDownStepByOneWithinBounds(): void {
    $field = new Number('5', bounds: new NumberBounds(0, 10));

    $field->handle(Key::named(KeyName::Up));
    $this->assertSame(6, $field->value());

    $field->handle(Key::named(KeyName::Down));
    $this->assertSame(5, $field->value());
  }

  public function testStepClampsToMax(): void {
    $field = new Number('9', bounds: new NumberBounds(0, 10, 3));

    $field->handle(Key::named(KeyName::Up));

    $this->assertSame(10, $field->value());
  }

  public function testStepClampsToMin(): void {
    $field = new Number('1', bounds: new NumberBounds(0, 10, 3));

    $field->handle(Key::named(KeyName::Down));

    $this->assertSame(0, $field->value());
  }

  public function testAcceptsInRangeValue(): void {
    $field = new Number('', bounds: new NumberBounds(1, 10));

    $value = FieldRunner::run($field, ArrayKeyStream::of('5', Key::named(KeyName::Enter)));

    $this->assertSame(5, $value);
    $this->assertTrue($field->isComplete());
  }

  public function testOffersAnOutOfRangeValueRatherThanRefusingIt(): void {
    $field = new Number('', bounds: new NumberBounds(1, 10));

    $field->handle(Key::char('5'));
    $field->handle(Key::char('0'));
    $field->handle(Key::named(KeyName::Enter));

    // The bounds move the value here and never measure one: what an answer
    // must be is measured where the answer is held.
    $this->assertTrue($field->isComplete());
    $this->assertSame(50, $field->value());
    $this->assertNull($field->error());
  }

  public function testSteppingClearsStaleError(): void {
    $field = new Number('50', bounds: new NumberBounds(1, 10));

    $field->refused('Enter a number between 1 and 10.');
    $this->assertStringContainsString('Enter a number', $field->view(new DefaultTheme()));

    // Stepping produces a clamped, in-range value, so the error clears.
    $field->handle(Key::named(KeyName::Up));

    $this->assertSame(10, $field->value());
    $this->assertStringNotContainsString('Enter a number', $field->view(new DefaultTheme()));
  }

  public function testHintsWhenBounded(): void {
    $field = new Number('5', bounds: new NumberBounds(0, 10));

    $hints = array_map(static fn(Hint $hint): array => [$hint->label, $hint->actions], $field->hints());

    $this->assertSame([
      ['adjust', [Action::Increment, Action::Decrement]],
      ['accept', [Action::Accept]],
      ['cancel', [Action::Cancel]],
    ], $hints);
  }

  public function testPlaceholderGhostsAnEmptyBufferOnly(): void {
    $field = (new Number())->placeholder('E.g. 1200');

    $this->assertStringContainsString('E.g. 1200', $field->view(new DefaultTheme()));

    $field->handle(Key::char('4'));

    $this->assertStringNotContainsString('E.g. 1200', $field->view(new DefaultTheme()));
  }

}
