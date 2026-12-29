<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Schema\DefaultResolver;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests a default naming an option that cannot be picked.
 */
#[CoversClass(Collector::class)]
#[CoversClass(DefaultResolver::class)]
#[CoversClass(Field::class)]
#[Group('tui')]
final class DisabledDefaultTest extends TestCase {

  /**
   * Opens the panel, goes back and presses Submit.
   *
   * @var list<\DrevOps\PhpTui\Input\KeyName>
   */
  protected const array LEFT_CLOSED = [KeyName::Enter, KeyName::Escape, KeyName::Down, KeyName::Enter];

  /**
   * Opens the panel and the row, accepts it, goes back and presses Submit.
   *
   * @var list<\DrevOps\PhpTui\Input\KeyName>
   */
  protected const array ACCEPTED = [KeyName::Enter, KeyName::Enter, KeyName::Enter, KeyName::Escape, KeyName::Down, KeyName::Enter];

  /**
   * Tries to accept the open row, closes it, goes back and presses Submit.
   *
   * @var list<\DrevOps\PhpTui\Input\KeyName>
   */
  protected const array NOT_ACCEPTED = [KeyName::Enter, KeyName::Enter, KeyName::Enter, KeyName::Escape, KeyName::Escape, KeyName::Down, KeyName::Enter];

  #[DataProvider('dataProviderEveryPathGivesTheSameAnswer')]
  public function testEveryPathGivesTheSameAnswer(FieldType $type, bool $multiple, mixed $default, array $disabled, bool $required, mixed $expected): void {
    $form = fn(): Form => $this->form($type, $multiple, $default, $disabled, $required);

    $this->assertSame($expected, (new Tui($form()))->collect('{}')->value('item'), 'Headless.');

    $closed = $this->play($form(), self::LEFT_CLOSED);
    $this->assertSubmitted($closed);
    $this->assertSame(Provenance::Default, $closed->answers()->provenanceOf('item'), 'The row is left closed.');
    $this->assertSame($expected, $closed->answers()->value('item'), 'The row is left closed.');

    $accepted = $this->play($form(), self::ACCEPTED);
    $this->assertSubmitted($accepted);
    $this->assertSame(Provenance::Edited, $accepted->answers()->provenanceOf('item'), 'The row is opened and accepted.');
    $this->assertSame($expected, $accepted->answers()->value('item'), 'The row is opened and accepted.');
  }

  /**
   * Defaults over apple, banana and cherry, some of them disabled.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,bool,mixed,list<string>,bool,mixed}>
   *   The field type, whether it is multiple, the default, the disabled
   *   values, whether the field is required and the expected answer, per case.
   */
  public static function dataProviderEveryPathGivesTheSameAnswer(): \Iterator {
    $all = ['apple', 'banana', 'cherry'];

    foreach ([FieldType::Select, FieldType::Search] as $type) {
      $name = $type->value;

      yield $name . ', disabled' => [$type, FALSE, 'cherry', ['cherry'], FALSE, 'apple'];
      yield $name . ', disabled, first option disabled too' => [$type, FALSE, 'cherry', ['apple', 'cherry'], FALSE, 'banana'];
      yield $name . ', disabled, from a closure' => [$type, FALSE, static fn(): string => 'cherry', ['cherry'], FALSE, 'apple'];
      yield $name . ', disabled, required' => [$type, FALSE, 'cherry', ['cherry'], TRUE, 'apple'];
      yield $name . ', selectable' => [$type, FALSE, 'banana', ['cherry'], FALSE, 'banana'];
      yield $name . ' multiple, 1 disabled' => [$type, TRUE, ['apple', 'banana', 'cherry'], ['banana'], FALSE, ['apple', 'cherry']];
      yield $name . ' multiple, 1 disabled, from a closure' => [$type, TRUE, static fn(): array => ['apple', 'cherry'], ['cherry'], FALSE, ['apple']];
      yield $name . ' multiple, all disabled' => [$type, TRUE, ['apple', 'cherry'], $all, FALSE, []];
      yield $name . ' multiple, selectable' => [$type, TRUE, ['apple', 'banana'], ['cherry'], FALSE, ['apple', 'banana']];
    }

    // The options of a suggest field are hints, so its text is never checked
    // against them.
    yield 'suggest, disabled' => [FieldType::Suggest, FALSE, 'cherry', ['cherry'], FALSE, 'cherry'];
  }

  #[DataProvider('dataProviderSingleChoiceWithNothingToAcceptIsEmpty')]
  public function testSingleChoiceWithNothingToAcceptIsEmpty(FieldType $type): void {
    $form = fn(): Form => $this->form($type, FALSE, 'cherry', ['apple', 'banana', 'cherry'], FALSE);

    $this->assertSame('', (new Tui($form()))->collect('{}')->value('item'), 'Headless.');

    $closed = $this->play($form(), self::LEFT_CLOSED);
    $this->assertSubmitted($closed);
    $this->assertStringNotContainsString('banana', $closed->output(), 'The row is left closed.');
    $this->assertSame('', $closed->answers()->value('item'), 'The row is left closed.');

    $opened = $this->play($form(), self::NOT_ACCEPTED);
    $this->assertSubmitted($opened);
    $this->assertStringContainsString('banana', $opened->output(), 'The row is opened.');
    $this->assertSame(Provenance::Default, $opened->answers()->provenanceOf('item'), 'Nothing is accepted.');
    $this->assertSame('', $opened->answers()->value('item'), 'Nothing is accepted.');
  }

  /**
   * Field types that accept only a selectable option.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType}>
   *   The field type, per case.
   */
  public static function dataProviderSingleChoiceWithNothingToAcceptIsEmpty(): \Iterator {
    yield 'select' => [FieldType::Select];
    yield 'search' => [FieldType::Search];
  }

  #[DataProvider('dataProviderRequiredFieldWithNothingLeftBlocksSubmit')]
  public function testRequiredFieldWithNothingLeftBlocksSubmit(FieldType $type, bool $multiple, mixed $default): void {
    $form = fn(): Form => $this->form($type, $multiple, $default, ['apple', 'banana', 'cherry'], TRUE);
    $expected = $multiple ? [] : '';

    $this->assertSame($expected, (new Tui($form()))->collect('{}')->value('item'), 'Headless.');

    $closed = $this->play($form(), self::LEFT_CLOSED);
    $this->assertSubmitBlocked($closed);
    $this->assertStringNotContainsString('banana', $closed->output(), 'The row is left closed.');
    $this->assertSame($expected, $closed->answers()->value('item'), 'The row is left closed.');

    $opened = $this->play($form(), self::NOT_ACCEPTED);
    $this->assertSubmitBlocked($opened);
    $this->assertStringContainsString('banana', $opened->output(), 'The row is opened.');
    $this->assertSame(Provenance::Default, $opened->answers()->provenanceOf('item'), 'Nothing is accepted.');
    $this->assertSame($expected, $opened->answers()->value('item'), 'Nothing is accepted.');
  }

  /**
   * Required fields whose default leaves no value.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,bool,mixed}>
   *   The field type, whether it is multiple and the default, per case.
   */
  public static function dataProviderRequiredFieldWithNothingLeftBlocksSubmit(): \Iterator {
    yield 'select' => [FieldType::Select, FALSE, 'cherry'];
    yield 'select multiple' => [FieldType::Select, TRUE, ['cherry']];
    yield 'search' => [FieldType::Search, FALSE, 'cherry'];
    yield 'search multiple' => [FieldType::Search, TRUE, ['cherry']];
  }

  #[DataProvider('dataProviderPublishedDefaultIsTheHeadlessAnswer')]
  public function testPublishedDefaultIsTheHeadlessAnswer(FieldType $type, bool $multiple, mixed $default, array $disabled, mixed $expected): void {
    $tui = new Tui($this->form($type, $multiple, $default, $disabled, FALSE));

    $this->assertSame($expected, $tui->collect('{}')->value('item'), 'Headless.');
    $this->assertSame($expected, $this->schemaDefault($tui), 'Schema.');
    $this->assertSame($expected, $this->helpDefault($tui), 'Agent help.');
    $this->assertSame([], $tui->validate(['item' => $expected]), 'Validation.');
  }

  /**
   * Defaults that leave a value to publish.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,bool,mixed,list<string>,mixed}>
   *   The field type, whether it is multiple, the default, the disabled values
   *   and the expected default, per case.
   */
  public static function dataProviderPublishedDefaultIsTheHeadlessAnswer(): \Iterator {
    foreach ([FieldType::Select, FieldType::Search] as $type) {
      $name = $type->value;

      yield $name . ', disabled' => [$type, FALSE, 'cherry', ['cherry'], 'apple'];
      yield $name . ', disabled, from a closure' => [$type, FALSE, static fn(): string => 'cherry', ['cherry'], 'apple'];
      yield $name . ', selectable' => [$type, FALSE, 'banana', ['cherry'], 'banana'];
      yield $name . ' multiple, 1 disabled' => [$type, TRUE, ['cherry', 'banana', 'apple'], ['cherry'], ['banana', 'apple']];
      yield $name . ' multiple, 1 disabled, from a closure' => [$type, TRUE, static fn(): array => ['apple', 'cherry'], ['cherry'], ['apple']];
    }

    yield 'suggest, disabled' => [FieldType::Suggest, FALSE, 'cherry', ['cherry'], 'cherry'];
  }

  #[DataProvider('dataProviderNothingLeftPublishesAsNoDefault')]
  public function testNothingLeftPublishesAsNoDefault(FieldType $type, bool $multiple, mixed $default): void {
    $disabled = ['apple', 'banana', 'cherry'];
    $tui = new Tui($this->form($type, $multiple, $default, $disabled, FALSE));
    $undeclared = new Tui($this->form($type, $multiple, NULL, $disabled, FALSE, FALSE));

    $this->assertSame($undeclared->schema(), $tui->schema());
    $this->assertSame($undeclared->agentHelp(), $tui->agentHelp());
  }

  /**
   * Defaults that leave no value to publish.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,bool,mixed}>
   *   The field type, whether it is multiple and the default, per case.
   */
  public static function dataProviderNothingLeftPublishesAsNoDefault(): \Iterator {
    yield 'select' => [FieldType::Select, FALSE, 'cherry'];
    yield 'select multiple' => [FieldType::Select, TRUE, ['cherry']];
    yield 'search' => [FieldType::Search, FALSE, 'cherry'];
    yield 'search multiple' => [FieldType::Search, TRUE, ['cherry']];
  }

  public function testDeclaredSchemaDefaultIsPublishedAsDeclared(): void {
    $form = Form::create('Order')->panel('Basket', 'basket', static function (PanelBuilder $p): void {
      $p->select('Item', 'item')->option('apple')->option('cherry', disabled: TRUE)->default(static fn(Context $context): string => 'apple')->schemaDefault('cherry');
    });

    $this->assertSame('cherry', $this->schemaDefault(new Tui($form)));
  }

  public function testLaterDefaultReadsTheAnswerThatIsCollected(): void {
    $form = Form::create('Order')->panel('Basket', 'basket', static function (PanelBuilder $p): void {
      $p->select('Item', 'item')->option('apple')->option('cherry', disabled: TRUE)->default('cherry');
      $p->text('Label', 'label')->default(static fn(Context $context): string => is_string($context->answers['item']) ? 'Box of ' . $context->answers['item'] : '');
    });

    $this->assertSame('Box of apple', (new Tui($form))->collect('{}')->value('label'));
  }

  public function testSuppliedDisabledValueIsStillRefused(): void {
    $this->expectException(CollectException::class);
    $this->expectExceptionMessageMatches('/option "cherry" is disabled/');

    (new Tui($this->form(FieldType::Select, FALSE, 'cherry', ['cherry'], FALSE)))->collect('{"item":"cherry"}');
  }

  public function testDefaultStandsWhenTheOptionsAreLoaded(): void {
    $form = static fn(): Form => Form::create('Order')->panel('Basket', 'basket', static function (PanelBuilder $p): void {
      $p->select('Item', 'item')->options(static fn(): array => ['apple' => 'Apple', 'cherry' => 'Cherry'])->default('cherry');
    });

    $this->assertSame('cherry', (new Tui($form()))->collect('{}')->value('item'));

    $closed = $this->play($form(), self::LEFT_CLOSED);
    $this->assertSubmitted($closed);
    $this->assertSame('cherry', $closed->answers()->value('item'));
  }

  #[DataProvider('dataProviderDropDisabled')]
  public function testDropDisabled(FieldType $type, bool $multiple, mixed $value, mixed $expected): void {
    $field = (new Field('item', 'Item', $type))->multiple($multiple)->option('1')->option('2', disabled: TRUE)->option('3');

    $this->assertSame($expected, $field->dropDisabled($value));
  }

  /**
   * Values over the options 1, 2 and 3, of which 2 is disabled.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,bool,mixed,mixed}>
   *   The field type, whether it is multiple, the value and the expected
   *   value, per case.
   */
  public static function dataProviderDropDisabled(): \Iterator {
    yield 'an integer naming a disabled option' => [FieldType::Select, FALSE, 2, '1'];
    yield 'an integer naming a selectable option' => [FieldType::Select, FALSE, 3, 3];
    yield 'an unknown value' => [FieldType::Select, FALSE, '9', '9'];
    yield 'no value' => [FieldType::Select, FALSE, NULL, NULL];
    yield 'an integer item' => [FieldType::Select, TRUE, ['1', 2], ['1']];
    yield 'an unknown item' => [FieldType::Select, TRUE, ['9', '2'], ['9']];
    yield 'items out of display order' => [FieldType::Select, TRUE, ['3', '2', '1'], ['3', '1']];
    yield 'one value for a multiple field' => [FieldType::Select, TRUE, '2', []];
    yield 'a toggle' => [FieldType::Toggle, FALSE, '2', '1'];
    yield 'a ranking' => [FieldType::Reorder, FALSE, ['3', '2', '1'], ['3', '1']];
    yield 'a suggest' => [FieldType::Suggest, FALSE, '2', '2'];
    yield 'a text' => [FieldType::Text, FALSE, '2', '2'];
  }

  /**
   * Run a form over a script that ends with the interrupt key.
   *
   * A run that exhausts its keys returns as a submitted one does. A submitted
   * form never reads the interrupt key, so only a form still open reports it.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form.
   * @param list<\DrevOps\PhpTui\Input\KeyName> $script
   *   The keys to press before the interrupt key.
   *
   * @return \DrevOps\PhpTui\Testing\TuiTester
   *   The tester, after the run.
   */
  protected function play(Form $form, array $script): TuiTester {
    $tester = new TuiTester($form);
    $tester->run(...array_map(Key::named(...), [...$script, KeyName::Interrupt]));

    return $tester;
  }

  /**
   * Assert that a played form ended through its Submit button.
   *
   * @param \DrevOps\PhpTui\Testing\TuiTester $tester
   *   The tester play() returned.
   */
  protected function assertSubmitted(TuiTester $tester): void {
    $this->assertFalse($tester->isCancelled(), 'The form is not cancelled.');
    $this->assertFalse($tester->isInterrupted(), 'The form is submitted before the interrupt key.');
  }

  /**
   * Assert that a played form refused its Submit button and stayed open.
   *
   * @param \DrevOps\PhpTui\Testing\TuiTester $tester
   *   The tester play() returned.
   */
  protected function assertSubmitBlocked(TuiTester $tester): void {
    $frames = array_filter(explode("\033[2J\033[H", $tester->output()));

    $this->assertTrue($tester->isInterrupted(), 'The form is still open at the interrupt key.');
    $this->assertStringContainsString('Item is required.', (string) end($frames), 'The last frame shows the refusal.');
    $this->assertStringContainsString('[ Submit ]', (string) end($frames), 'The last frame shows the buttons.');
  }

  /**
   * The default the schema publishes for the only field.
   *
   * @param \DrevOps\PhpTui\Tui $tui
   *   The form's facade.
   *
   * @return mixed
   *   The default.
   */
  protected function schemaDefault(Tui $tui): mixed {
    $prompts = $tui->schema()['prompts'] ?? NULL;

    if (!is_array($prompts) || !is_array($prompts[0] ?? NULL)) {
      $this->fail('The schema carries no prompt.');
    }

    return $prompts[0]['default'] ?? NULL;
  }

  /**
   * The default the agent help publishes for the only field.
   *
   * @param \DrevOps\PhpTui\Tui $tui
   *   The form's facade.
   *
   * @return mixed
   *   The default, or NULL when none is published.
   */
  protected function helpDefault(Tui $tui): mixed {
    $help = json_decode($tui->agentHelp(), TRUE);
    $properties = is_array($help) ? ($help['properties'] ?? NULL) : NULL;

    if (!is_array($properties) || !is_array($properties['item'] ?? NULL)) {
      $this->fail('The agent help carries no property.');
    }

    return $properties['item']['default'] ?? NULL;
  }

  /**
   * A form asking for 1 item out of apple, banana and cherry.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type.
   * @param bool $multiple
   *   Whether the field collects several values.
   * @param mixed $default
   *   The declared default.
   * @param array<array-key,mixed> $disabled
   *   The values that cannot be picked.
   * @param bool $required
   *   Whether the field is required.
   * @param bool $defaulted
   *   Whether the default is declared at all.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(FieldType $type, bool $multiple, mixed $default, array $disabled, bool $required, bool $defaulted = TRUE): Form {
    return Form::create('Order')->panel('Basket', 'basket', static function (PanelBuilder $p) use ($type, $multiple, $default, $disabled, $required, $defaulted): void {
      $field = match ($type) {
        FieldType::Search => $p->search('Item', 'item'),
        FieldType::Suggest => $p->suggest('Item', 'item'),
        default => $p->select('Item', 'item'),
      };

      foreach (['apple', 'banana', 'cherry'] as $value) {
        $field->option($value, disabled: in_array($value, $disabled, TRUE));
      }

      if ($multiple) {
        $field->multiple();
      }

      $field->required($required);

      if ($defaulted) {
        $field->default($default);
      }
    });
  }

}
