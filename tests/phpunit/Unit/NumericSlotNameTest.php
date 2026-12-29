<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\Template;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Field\Template as TemplateField;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Schema\AgentHelp;
use DrevOps\PhpTui\Schema\SchemaGenerator;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a template slot whose name is a number works on every path.
 *
 * PHP stores a numeric string key as an integer, so a map keyed by slot name
 * holds integer keys for these slots.
 */
#[CoversClass(AgentHelp::class)]
#[CoversClass(Answers::class)]
#[CoversClass(FieldBuilder::class)]
#[CoversClass(SchemaGenerator::class)]
#[CoversClass(SchemaValidator::class)]
#[CoversClass(Template::class)]
#[CoversClass(TemplateField::class)]
#[Group('answers')]
final class NumericSlotNameTest extends TestCase {

  /**
   * Tests that a headless collection returns the answer and its parts.
   *
   * @param string $pattern
   *   The template pattern.
   * @param list<string> $values
   *   The value of each slot, in pattern order.
   * @param string $expected
   *   The assembled answer.
   * @param array<int|string,string> $parts
   *   The parts read back from the answer.
   */
  #[DataProvider('dataProviderHeadlessCollectionReadsThePartsBack')]
  public function testHeadlessCollectionReadsThePartsBack(string $pattern, array $values, string $expected, array $parts): void {
    $this->assertCount(count($values), $parts);

    $form = $this->form($pattern);
    $tui = new Tui($form);

    $this->assertSame([], $tui->validate(['crate' => $expected]));

    $answers = $tui->collect((string) json_encode(['crate' => $expected]));

    $this->assertSame($expected, $answers->value('crate'));
    $this->assertSame($parts, $answers->parts('crate'));
    $this->assertSame($parts, $answers->item('crate')?->parts);
  }

  /**
   * Tests that a filled-in form returns the answer and its parts.
   *
   * @param string $pattern
   *   The template pattern.
   * @param list<string> $values
   *   The value of each slot, in pattern order.
   * @param string $expected
   *   The assembled answer.
   * @param array<int|string,string> $parts
   *   The parts read back from the answer.
   */
  #[DataProvider('dataProviderFilledInFormReadsThePartsBack')]
  public function testFilledInFormReadsThePartsBack(string $pattern, array $values, string $expected, array $parts): void {
    $enter = Key::named(KeyName::Enter);
    $keys = [];

    foreach ($values as $index => $value) {
      if ($index > 0) {
        $keys[] = Key::named(KeyName::Tab);
      }

      $keys[] = $value;
    }

    // Open the panel, then the field.
    $answers = (new TuiTester($this->form($pattern)))->run($enter, $enter, ...[...$keys, $enter]);

    $this->assertSame($expected, $answers->value('crate'));
    $this->assertSame($parts, $answers->parts('crate'));
  }

  /**
   * Data provider for testHeadlessCollectionReadsThePartsBack().
   *
   * @return \Iterator<string,array{string,list<string>,string,array<int|string,string>}>
   *   The pattern, the slot values, the assembled answer and its parts.
   */
  public static function dataProviderHeadlessCollectionReadsThePartsBack(): \Iterator {
    yield 'only 0' => ['row {{0}}', ['pear'], 'row pear', ['0' => 'pear']];
    yield 'counting up from 0' => ['{{0}}-{{1}}', ['pear', 'plum'], 'pear-plum', ['0' => 'pear', '1' => 'plum']];
    yield 'out of order' => ['{{2}}-{{1}}', ['pear', 'plum'], 'pear-plum', ['2' => 'pear', '1' => 'plum']];
    yield 'beside words' => ['{{fruit}}-{{1}}/{{grade}}-{{2024}}', ['pear', '7', 'a', 'late'], 'pear-7/a-late', ['fruit' => 'pear', '1' => '7', 'grade' => 'a', '2024' => 'late']];
    yield 'beside a name not stored as an integer' => ['{{1}}-{{01}}', ['pear', 'plum'], 'pear-plum', ['1' => 'pear', '01' => 'plum']];
  }

  /**
   * Data provider for testFilledInFormReadsThePartsBack().
   *
   * @return \Iterator<string,array{string,list<string>,string,array<int|string,string>}>
   *   The pattern, the slot values, the assembled answer and its parts.
   */
  public static function dataProviderFilledInFormReadsThePartsBack(): \Iterator {
    yield from self::dataProviderHeadlessCollectionReadsThePartsBack();
  }

  public function testHeadlessCollectionRunsTheSlotValidator(): void {
    $tui = new Tui($this->labelledForm());

    $this->assertSame([], $tui->validate(['crate' => 'pear-7']));
    $this->assertSame(['fruit' => 'pear', '1' => '7'], $tui->collect('{"crate":"pear-7"}')->parts('crate'));

    $errors = $tui->validate(['crate' => 'pear-x']);

    $this->assertCount(1, $errors);
    $this->assertStringContainsString('Row: use a digit', $errors[0]);

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Row: use a digit');

    $tui->collect('{"crate":"pear-x"}');
  }

  public function testFilledInFormShowsTheSlotLabelAndRunsItsValidator(): void {
    $enter = Key::named(KeyName::Enter);
    $tester = new TuiTester($this->labelledForm());

    // The validator refuses the letter and keeps the field open, so the next
    // keys correct the same slot.
    $answers = $tester->run($enter, $enter, 'pear', Key::named(KeyName::Tab), 'x', $enter, Key::named(KeyName::Backspace), '7', $enter);

    $this->assertStringContainsString('filling in Row', $tester->output());
    $this->assertStringContainsString('Row: use a digit', $tester->output());
    $this->assertSame('pear-7', $answers->value('crate'));
    $this->assertSame(['fruit' => 'pear', '1' => '7'], $answers->parts('crate'));
  }

  public function testSchemaDescribesTheSlots(): void {
    $tui = new Tui($this->labelledForm());
    $prompts = $tui->schema()['prompts'];

    $this->assertIsArray($prompts);
    $this->assertIsArray($prompts[0]);
    $this->assertSame('{{fruit}}-{{1}}', $prompts[0]['template']);
    $this->assertSame(['fruit', '1'], $prompts[0]['placeholders']);
    $this->assertStringContainsString('"pattern": "^(.*?)-(.*?)$"', $tui->agentHelp());
  }

  /**
   * A form with 1 template field and no slot configuration.
   *
   * @param string $pattern
   *   The template pattern.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(string $pattern): Form {
    return Form::create('Orchard')->panel('Harvest', 'harvest', static function (PanelBuilder $p) use ($pattern): void {
      $p->template('Crate label', 'crate')->pattern($pattern);
    });
  }

  /**
   * A form whose template labels and validates a slot with a numeric name.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function labelledForm(): Form {
    return Form::create('Orchard')->panel('Harvest', 'harvest', static function (PanelBuilder $p): void {
      $p->template('Crate label', 'crate')
        ->pattern('{{fruit}}-{{1}}')
        ->slot('fruit', 'Fruit')
        ->slot('1', 'Row', static fn(string $value): ?string => preg_match('/^\d$/D', $value) === 1 ? NULL : 'use a digit');
    });
  }

}
