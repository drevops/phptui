<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\FormException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the option model, option kinds and the option helpers a field offers.
 */
#[CoversClass(Option::class)]
#[CoversClass(OptionType::class)]
#[CoversClass(FieldType::class)]
#[CoversClass(Field::class)]
#[CoversClass(FieldBuilder::class)]
#[Group('block')]
final class OptionTest extends TestCase {

  public function testListFromMap(): void {
    $options = Option::list(['a' => 'Apple', 'b' => 'Banana']);

    $this->assertCount(2, $options);
    $this->assertSame('a', $options[0]->value);
    $this->assertSame('Apple', $options[0]->label);
    $this->assertSame(OptionType::Option, $options[0]->type);
    $this->assertTrue($options[0]->isSelectable());
  }

  public function testListLabelDefaultsToValue(): void {
    $options = Option::list(['a' => '']);

    $this->assertSame('a', $options[0]->label);
  }

  public function testListFromOptionsPassesThrough(): void {
    $sep = new Option('', '', '', OptionType::Separator);
    $options = Option::list([new Option('a', 'Apple'), $sep]);

    $this->assertSame('Apple', $options[0]->label);
    $this->assertSame($sep, $options[1]);
  }

  public function testListMixed(): void {
    $options = Option::list(['a' => 'Apple', new Option('b', 'Banana', '', OptionType::Option, TRUE, 'nope')]);

    $this->assertSame('a', $options[0]->value);
    $this->assertTrue($options[1]->isDisabled);
    $this->assertSame('nope', $options[1]->disabledReason);
  }

  #[DataProvider('dataProviderSelectable')]
  public function testSelectable(Option $option, bool $expected): void {
    $this->assertSame($expected, $option->isSelectable());
  }

  public static function dataProviderSelectable(): \Iterator {
    yield 'plain option' => [new Option('a', 'A'), TRUE];
    yield 'disabled option' => [new Option('a', 'A', '', OptionType::Option, TRUE), FALSE];
    yield 'separator' => [new Option('', '', '', OptionType::Separator), FALSE];
    yield 'heading' => [new Option('', 'Group', '', OptionType::Heading), FALSE];
  }

  #[DataProvider('dataProviderHotkey')]
  public function testHotkey(Option $option, string $expected): void {
    $this->assertSame($expected, $option->hotkey());
  }

  public static function dataProviderHotkey(): \Iterator {
    yield 'leading letter' => [new Option('apple', '[A]pple'), 'a'];
    yield 'inner letter' => [new Option('fig', 'Fi[g]'), 'g'];
    yield 'lowercase letter' => [new Option('pear', '[p]ear'), 'p'];
    yield 'digit' => [new Option('one', '[1] One plum'), '1'];
    yield 'first bracket wins' => [new Option('kiwi', '[K]iwi [F]ruit'), 'k'];
    yield 'skips a bracketed word for a later letter' => [new Option('lime', '[ripe] [L]ime'), 'l'];
    yield 'bracketed word' => [new Option('lime', '[ripe] lime'), ''];
    yield 'empty brackets' => [new Option('lime', '[] lime'), ''];
    yield 'bracketed symbol' => [new Option('lime', '[?] lime'), ''];
    yield 'no brackets' => [new Option('lime', 'Lime'), ''];
    yield 'disabled option still claims' => [new Option('plum', '[P]lum', '', OptionType::Option, TRUE), 'p'];
    yield 'heading' => [new Option('', '[G]roup', '', OptionType::Heading), ''];
    yield 'separator' => [new Option('', '', '', OptionType::Separator), ''];
  }

  public function testHotkeys(): void {
    $options = [
      new Option('apple', '[A]pple'),
      new Option('', '[F]ruit', '', OptionType::Heading),
      new Option('banana', '[B]anana'),
      new Option('apricot', '[a]pricot'),
      new Option('cherry', 'Cherry'),
    ];

    $this->assertSame(['a' => [0, 3], 'b' => [2]], Option::hotkeys($options));
    $this->assertSame([], Option::hotkeys([]));
  }

  #[DataProvider('dataProviderIsConstrainedToOptions')]
  public function testIsConstrainedToOptions(FieldType $type, bool $expected): void {
    $this->assertSame($expected, $type->isConstrainedToOptions());
  }

  public static function dataProviderIsConstrainedToOptions(): \Iterator {
    yield [FieldType::Select, TRUE];
    yield [FieldType::Search, TRUE];
    yield [FieldType::Reorder, TRUE];
    yield [FieldType::Suggest, FALSE];
    yield [FieldType::Text, FALSE];
    yield [FieldType::Confirm, FALSE];
  }

  #[DataProvider('dataProviderIsMultiChoice')]
  public function testIsMultiChoice(FieldType $type, bool $multiple, bool $expected): void {
    $this->assertSame($expected, (new Field('f', 'F', $type))->multiple($multiple)->isMultiChoice());
  }

  public static function dataProviderIsMultiChoice(): \Iterator {
    yield 'multiple select' => [FieldType::Select, TRUE, TRUE];
    yield 'multiple search' => [FieldType::Search, TRUE, TRUE];
    yield 'reorder' => [FieldType::Reorder, FALSE, TRUE];
    yield 'multiple file picker' => [FieldType::FilePicker, TRUE, FALSE];
    yield 'single select' => [FieldType::Select, FALSE, FALSE];
    yield 'single search' => [FieldType::Search, FALSE, FALSE];
    yield 'text' => [FieldType::Text, FALSE, FALSE];
  }

  #[DataProvider('dataProviderIsCollectingList')]
  public function testIsCollectingList(FieldType $type, bool $multiple, bool $expected): void {
    $this->assertSame($expected, (new Field('f', 'F', $type))->multiple($multiple)->isCollectingList());
  }

  public static function dataProviderIsCollectingList(): \Iterator {
    yield 'multiple select' => [FieldType::Select, TRUE, TRUE];
    yield 'multiple search' => [FieldType::Search, TRUE, TRUE];
    yield 'multiple file picker' => [FieldType::FilePicker, TRUE, TRUE];
    yield 'reorder' => [FieldType::Reorder, FALSE, TRUE];
    yield 'single select' => [FieldType::Select, FALSE, FALSE];
    yield 'single file picker' => [FieldType::FilePicker, FALSE, FALSE];
    yield 'text' => [FieldType::Text, FALSE, FALSE];
  }

  #[DataProvider('dataProviderAcceptsValue')]
  public function testAcceptsValue(FieldType $type, bool $multiple, mixed $value, bool $expected): void {
    $this->assertSame($expected, (new Field('f', 'F', $type))->multiple($multiple)->acceptsValue($value));
  }

  public static function dataProviderAcceptsValue(): \Iterator {
    yield 'confirm accepts bool' => [FieldType::Confirm, FALSE, TRUE, TRUE];
    yield 'confirm rejects string' => [FieldType::Confirm, FALSE, 'yes', FALSE];
    yield 'pause accepts bool' => [FieldType::Pause, FALSE, FALSE, TRUE];
    yield 'multiple accepts list' => [FieldType::Select, TRUE, ['a'], TRUE];
    yield 'multiple rejects scalar' => [FieldType::Select, TRUE, 'a', FALSE];
    yield 'reorder accepts list' => [FieldType::Reorder, FALSE, ['a'], TRUE];
    yield 'number accepts int' => [FieldType::Number, FALSE, 42, TRUE];
    yield 'number rejects numeric string' => [FieldType::Number, FALSE, '42', FALSE];

    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ' accepts a whole float' => [$type, FALSE, 4.0, TRUE];
      yield $type->value . ' accepts negative zero' => [$type, FALSE, -0.0, TRUE];
      yield $type->value . ' rejects a fraction' => [$type, FALSE, 4.5, FALSE];
      yield $type->value . ' rejects a float past the integer range' => [$type, FALSE, 1e30, FALSE];
      yield $type->value . ' rejects a float string' => [$type, FALSE, '4.0', FALSE];
      yield $type->value . ' rejects a boolean' => [$type, FALSE, TRUE, FALSE];
      yield $type->value . ' rejects null' => [$type, FALSE, NULL, FALSE];
    }

    yield 'calendar accepts empty' => [FieldType::Calendar, FALSE, '', TRUE];
    yield 'calendar accepts iso date' => [FieldType::Calendar, FALSE, '2026-07-16', TRUE];
    yield 'calendar rejects non-date' => [FieldType::Calendar, FALSE, 'nope', FALSE];
    yield 'text accepts string' => [FieldType::Text, FALSE, 'x', TRUE];
    yield 'text rejects int' => [FieldType::Text, FALSE, 1, FALSE];
  }

  #[DataProvider('dataProviderValueKind')]
  public function testValueKind(FieldType $type, bool $multiple, string $expected): void {
    $this->assertSame($expected, (new Field('f', 'F', $type))->multiple($multiple)->valueType());
  }

  public static function dataProviderValueKind(): \Iterator {
    yield 'confirm' => [FieldType::Confirm, FALSE, 'a boolean'];
    yield 'pause' => [FieldType::Pause, FALSE, 'a boolean'];
    yield 'multiple' => [FieldType::Select, TRUE, 'a list of strings'];
    yield 'reorder' => [FieldType::Reorder, FALSE, 'a list of strings'];
    yield 'number' => [FieldType::Number, FALSE, 'a whole number'];
    yield 'calendar' => [FieldType::Calendar, FALSE, 'a date (YYYY-MM-DD)'];
    yield 'text' => [FieldType::Text, FALSE, 'a string'];
  }

  #[DataProvider('dataProviderIsMultipleSupported')]
  public function testIsMultipleSupported(FieldType $type, bool $expected): void {
    $this->assertSame($expected, $type->isMultipleSupported());
  }

  public static function dataProviderIsMultipleSupported(): \Iterator {
    yield 'select' => [FieldType::Select, TRUE];
    yield 'search' => [FieldType::Search, TRUE];
    yield 'file picker' => [FieldType::FilePicker, TRUE];
    yield 'reorder' => [FieldType::Reorder, FALSE];
    yield 'number' => [FieldType::Number, FALSE];
    yield 'text' => [FieldType::Text, FALSE];
  }

  #[DataProvider('dataProviderIsPlaceholderSupported')]
  public function testIsPlaceholderSupported(FieldType $type, bool $expected): void {
    $this->assertSame($expected, $type->isPlaceholderSupported());
  }

  public static function dataProviderIsPlaceholderSupported(): \Iterator {
    yield 'text' => [FieldType::Text, TRUE];
    yield 'number' => [FieldType::Number, TRUE];
    yield 'textarea' => [FieldType::Textarea, TRUE];
    yield 'password' => [FieldType::Password, TRUE];
    yield 'suggest' => [FieldType::Suggest, TRUE];
    yield 'search' => [FieldType::Search, TRUE];
    // A template ghosts each empty slot with that slot's own label, so a
    // field-level placeholder would compete with it.
    yield 'template' => [FieldType::Template, FALSE];
    yield 'select' => [FieldType::Select, FALSE];
    yield 'confirm' => [FieldType::Confirm, FALSE];
  }

  public function testDeclaringMultipleOnUnsupportedTypeIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Field "n" of type "number" does not collect several values');

    (new FieldBuilder('n', 'N', FieldType::Number))->multiple();
  }

  public function testSelectableValues(): void {
    $this->assertSame(['standard', 'minimal'], $this->selectField()->selectableValues());
  }

  #[DataProvider('dataProviderOptionError')]
  public function testOptionError(FieldType $type, bool $multiple, array $options, mixed $value, ?string $expected): void {
    $this->assertSame($expected, self::offering($type, $multiple, $options)->optionViolation($value));
  }

  public static function dataProviderOptionError(): \Iterator {
    $options = [
      new Option('standard', 'Standard'),
      new Option('minimal', 'Minimal'),
      new Option('demo', 'Demo', '', OptionType::Option, TRUE, 'unavailable'),
      new Option('legacy', 'Legacy', '', OptionType::Option, TRUE),
      new Option('', '', '', OptionType::Separator),
    ];
    yield 'selectable value' => [FieldType::Select, FALSE, $options, 'standard', NULL];
    yield 'disabled with reason' => [FieldType::Select, FALSE, $options, 'demo', 'option "demo" is disabled: unavailable'];
    yield 'disabled without reason' => [FieldType::Select, FALSE, $options, 'legacy', 'option "legacy" is disabled'];
    yield 'unknown value' => [FieldType::Select, FALSE, $options, 'bogus', 'value "bogus" is not one of: standard, minimal'];
    yield 'unconstrained type' => [FieldType::Suggest, FALSE, $options, 'bogus', NULL];
    yield 'no options' => [FieldType::Select, FALSE, [], 'bogus', NULL];
    yield 'multi valid' => [FieldType::Select, TRUE, $options, ['standard', 'minimal'], NULL];
    yield 'multi disabled item' => [FieldType::Select, TRUE, $options, ['standard', 'demo'], 'option "demo" is disabled: unavailable'];
    yield 'multi non-array' => [FieldType::Select, TRUE, $options, 'standard', 'value must be a list'];
    yield 'reorder full permutation' => [FieldType::Reorder, FALSE, $options, ['minimal', 'standard'], NULL];
    yield 'reorder partial' => [FieldType::Reorder, FALSE, $options, ['standard'], 'must rank every option exactly once (standard, minimal)'];
    yield 'reorder duplicate' => [FieldType::Reorder, FALSE, $options, ['standard', 'standard'], 'must rank every option exactly once (standard, minimal)'];
    yield 'reorder unknown item' => [FieldType::Reorder, FALSE, $options, ['standard', 'bogus'], 'value "bogus" is not one of: standard, minimal'];
    yield 'reorder non-array' => [FieldType::Reorder, FALSE, $options, 'standard', 'value must be a list'];
  }

  /**
   * Tests completing and de-duplicating a desired ordering.
   *
   * @param list<string> $allowed
   *   The full set of values, in declared order.
   * @param list<string> $desired
   *   The requested ordering.
   * @param list<string> $expected
   *   The resolved permutation.
   */
  #[DataProvider('dataProviderCanonicalOrder')]
  public function testCanonicalOrder(array $allowed, array $desired, array $expected): void {
    $this->assertSame($expected, Field::canonicalOrder($allowed, $desired));
  }

  /**
   * Data provider for testCanonicalOrder().
   *
   * @return \Iterator<string, array{list<string>, list<string>, list<string>}>
   *   The allowed values, desired order and resolved permutation.
   */
  public static function dataProviderCanonicalOrder(): \Iterator {
    yield 'empty desired keeps declared order' => [['a', 'b', 'c'], [], ['a', 'b', 'c']];
    yield 'full desired preserved' => [['a', 'b', 'c'], ['c', 'b', 'a'], ['c', 'b', 'a']];
    yield 'partial desired completed' => [['a', 'b', 'c'], ['c'], ['c', 'a', 'b']];
    yield 'unknown desired dropped' => [['a', 'b', 'c'], ['x', 'b'], ['b', 'a', 'c']];
    yield 'duplicate desired collapsed' => [['a', 'b', 'c'], ['b', 'b', 'a'], ['b', 'a', 'c']];
    yield 'no allowed values' => [[], ['a'], []];
  }

  /**
   * A select field mixing selectable, disabled and structural rows.
   */
  protected function selectField(): Field {
    return self::offering(FieldType::Select, FALSE, [
      new Option('standard', 'Standard'),
      new Option('', 'Group', '', OptionType::Heading),
      new Option('minimal', 'Minimal'),
      new Option('', '', '', OptionType::Separator),
      new Option('demo', 'Demo', '', OptionType::Option, TRUE, 'unavailable'),
    ]);
  }

  /**
   * A field offering the given rows, each declared as the kind of row it is.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The kind of answer it collects.
   * @param bool $multiple
   *   Whether it collects several values.
   * @param array<array-key,\DrevOps\PhpTui\Block\Option> $options
   *   The rows it offers.
   *
   * @return \DrevOps\PhpTui\Block\Field
   *   The field.
   */
  protected static function offering(FieldType $type, bool $multiple, array $options): Field {
    $field = (new Field('f', 'F', $type))->multiple($multiple);

    foreach ($options as $option) {
      match ($option->type) {
        OptionType::Heading => $field->heading($option->label),
        OptionType::Separator => $field->separator(),
        OptionType::Option => $field->option($option->value, $option->label, $option->description, $option->isDisabled, $option->disabledReason),
      };
    }

    return $field;
  }

}
