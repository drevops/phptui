<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Tests a whole number that arrives as a float at a field holding an integer.
 */
#[CoversClass(Collector::class)]
#[CoversClass(Field::class)]
#[CoversClass(SchemaValidator::class)]
#[Group('tui')]
final class WholeFloatTest extends TestCase {

  #[DataProvider('dataProviderWholeFloatIsAnsweredAsAnInteger')]
  public function testWholeFloatIsAnsweredAsAnInteger(FieldType $type, string $json, int $expected): void {
    $tui = new Tui($this->form($type));

    $answers = $tui->collect('{"ripeness":' . $json . '}');

    $this->assertSame($expected, $answers->value('ripeness'));
    $this->assertSame([], $tui->validate(['ripeness' => json_decode($json, TRUE)]));
    $this->assertSame('{"ripeness":' . $expected . '}', $answers->toJson());
    $this->assertSame((new Tui($this->form($type)))->collect('{"ripeness":' . $expected . '}')->toSummary(), $answers->toSummary());
  }

  /**
   * Whole numbers on a scale from 0 to 5, as JSON writes them.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,string,int}>
   *   The field type, the JSON number and the expected answer, per case.
   */
  public static function dataProviderWholeFloatIsAnsweredAsAnInteger(): \Iterator {
    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ', a zero fraction' => [$type, '4.0', 4];
      yield $type->value . ', an exponent' => [$type, '4e0', 4];
      yield $type->value . ', negative zero' => [$type, '-0.0', 0];
      yield $type->value . ', the highest value' => [$type, '5.0', 5];
      yield $type->value . ', an integer' => [$type, '4', 4];
    }
  }

  #[DataProvider('dataProviderOtherValueIsRefused')]
  public function testOtherValueIsRefused(FieldType $type, string $json, string $reported, string $thrown): void {
    $tui = new Tui($this->form($type));

    $this->assertSame(['Question "ripeness" ' . $reported], $tui->validate(['ripeness' => json_decode($json, TRUE)]));

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Invalid value for field "ripeness": ' . $thrown);

    $tui->collect('{"ripeness":' . $json . '}');
  }

  /**
   * Values that are no whole number on a scale from 0 to 5.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,string,string,string}>
   *   The field type, the JSON value, what validation reports and what
   *   collection throws, per case.
   */
  public static function dataProviderOtherValueIsRefused(): \Iterator {
    $shape = 'must be a whole number.';

    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ', a fraction' => [$type, '4.5', $shape, $shape];
      yield $type->value . ', past the integer range' => [$type, '1e30', $shape, $shape];
      yield $type->value . ', a string' => [$type, '"4"', $shape, $shape];
      yield $type->value . ', a float string' => [$type, '"4.0"', $shape, $shape];
      yield $type->value . ', a boolean' => [$type, 'true', $shape, $shape];
      yield $type->value . ', null' => [$type, 'null', $shape, $shape];
      yield $type->value . ', above the range' => [$type, '6.0', 'must be between 0 and 5.', 'Enter a number between 0 and 5.'];
      yield $type->value . ', far above the range' => [$type, '1e1', 'must be between 0 and 5.', 'Enter a number between 0 and 5.'];
      yield $type->value . ', below the range' => [$type, '-1.0', 'must be between 0 and 5.', 'Enter a number between 0 and 5.'];
    }
  }

  #[TestWith([FieldType::Number])]
  #[TestWith([FieldType::Rating])]
  public function testLaterFieldsReadAnInteger(FieldType $type): void {
    $form = $this->form($type, static function (PanelBuilder $p): void {
      $p->text('Label', 'label')->derive(new Derive('Grade {{ripeness}}'));
      $p->text('Kind', 'kind')->default(static fn(Context $context): string => get_debug_type($context->answers['ripeness']));
      $p->text('Shelf', 'shelf')->default('front')->when(Condition::eq('ripeness', 4));
    });

    $answers = (new Tui($form))->collect('{"ripeness":4.0}');

    $this->assertSame('Grade 4', $answers->value('label'));
    $this->assertSame('int', $answers->value('kind'));
    $this->assertSame('front', $answers->value('shelf'));
  }

  #[TestWith([FieldType::Number])]
  #[TestWith([FieldType::Rating])]
  public function testTransformReceivesAnInteger(FieldType $type): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use ($type): void {
      $field = $type === FieldType::Rating ? $p->rating('Ripeness', 'ripeness') : $p->number('Ripeness', 'ripeness');
      $field->min(0)->max(5)->transform(static fn(int $value): int => $value + 1);
    });

    $this->assertSame(5, (new Tui($form))->collect('{"ripeness":4.0}')->value('ripeness'));
    $this->assertSame([], (new Tui($form))->validate(['ripeness' => 4.0]));
  }

  #[TestWith([FieldType::Number])]
  #[TestWith([FieldType::Rating])]
  public function testBlockAcceptsWholeFloatAsAnInteger(FieldType $type): void {
    $field = (new Field('ripeness', 'Ripeness', $type))->min(0)->max(5);

    $this->assertTrue($field->accept(4.0));
    $this->assertSame(4, $field->value());

    $this->assertFalse($field->accept(6.0));
    $this->assertSame(4, $field->value(), 'A refused value leaves the answer as it was.');
  }

  /**
   * A detected value reaches the interactive form as it was detected.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type.
   * @param list<\DrevOps\PhpTui\Input\KeyName> $script
   *   The keys that end with a press of the Submit button.
   * @param \DrevOps\PhpTui\Answers\Provenance $provenance
   *   Where the answer is expected to come from.
   */
  #[DataProvider('dataProviderInteractiveFormAnswersWithAnInteger')]
  public function testInteractiveFormAnswersWithAnInteger(FieldType $type, array $script, Provenance $provenance): void {
    $tester = (new TuiTester($this->form($type, NULL, 4.0)))->update();

    // A run out of keys returns as a submitted one does, but only a form that
    // is still open reads the interrupt key.
    $answers = $tester->run(...array_map(Key::named(...), [...$script, KeyName::Interrupt]));

    $this->assertFalse($tester->isCancelled(), 'The form is not cancelled.');
    $this->assertFalse($tester->isInterrupted(), 'The form is submitted before the interrupt key.');
    $this->assertSame($provenance, $answers->provenanceOf('ripeness'));
    $this->assertSame(4, $answers->value('ripeness'));
  }

  /**
   * Each integer field type, left closed and opened.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,list<\DrevOps\PhpTui\Input\KeyName>,\DrevOps\PhpTui\Answers\Provenance}>
   *   The field type, the keys and the expected provenance, per case.
   */
  public static function dataProviderInteractiveFormAnswersWithAnInteger(): \Iterator {
    $submit = [KeyName::Escape, KeyName::Down, KeyName::Enter];

    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ', left closed' => [$type, [KeyName::Enter, ...$submit], Provenance::Detected];
      yield $type->value . ', opened and accepted' => [$type, [KeyName::Enter, KeyName::Enter, KeyName::Enter, ...$submit], Provenance::Edited];
    }
  }

  /**
   * A form asking for 1 number from 0 to 5.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type, a number or a rating.
   * @param \Closure|null $declare
   *   Declares the fields that follow it, or NULL for none.
   * @param mixed $detected
   *   The value detected outside the form, or NULL for none.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(FieldType $type, ?\Closure $declare = NULL, mixed $detected = NULL): Form {
    return Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use ($type, $declare, $detected): void {
      $field = $type === FieldType::Rating ? $p->rating('Ripeness', 'ripeness') : $p->number('Ripeness', 'ripeness');
      $field->min(0)->max(5)->discover(static fn(): mixed => $detected);

      if ($declare instanceof \Closure) {
        $declare($p);
      }
    });
  }

}
