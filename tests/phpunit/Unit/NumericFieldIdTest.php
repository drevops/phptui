<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Answers\Answer;
use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Answers\SummaryFormatter;
use DrevOps\PhpTui\Builder\Fixup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Resolver\InputResolver;
use DrevOps\PhpTui\Schema\AgentHelp;
use DrevOps\PhpTui\Schema\SchemaGenerator;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a field whose id is a number keeps its answer on every path.
 *
 * PHP stores a numeric string key as an integer, so a map keyed by field id
 * holds integer keys for these fields.
 */
#[CoversClass(Answers::class)]
#[CoversClass(AgentHelp::class)]
#[CoversClass(Collector::class)]
#[CoversClass(InputResolver::class)]
#[CoversClass(SchemaGenerator::class)]
#[CoversClass(SchemaValidator::class)]
#[CoversClass(ScreenController::class)]
#[CoversClass(SummaryFormatter::class)]
#[Group('answers')]
final class NumericFieldIdTest extends TestCase {

  /**
   * The answers supplied to the form, less the ones it computes.
   */
  protected const string PROMPTS = '{"2024":"Plum","item":"Pear","7":true,"2023":"Leek","5":"carrot"}';

  public function testCollectionKeepsEveryAnswer(): void {
    $answers = (new Tui($this->form()))->collect(self::PROMPTS);

    $expected = [
      '2024' => ['Plum', Provenance::Edited, ['Harvest']],
      'item' => ['Pear', Provenance::Edited, ['Harvest']],
      '1' => ['Plum', Provenance::Default, ['Harvest']],
      '7' => [TRUE, Provenance::Edited, ['Harvest', 'Cellar']],
      '2023' => ['Leek', Provenance::Edited, ['Harvest', 'Cellar']],
      '2025' => ['Plum crate', Provenance::Derived, ['Delivery']],
      '5' => ['carrot', Provenance::Edited, ['Delivery']],
    ];

    $this->assertSame(array_keys($expected), array_keys($answers->values));
    $this->assertSame(array_keys($expected), array_keys($answers->items));

    foreach ($expected as $key => [$value, $provenance, $panels]) {
      $id = (string) $key;
      $item = $answers->item($id);

      $this->assertInstanceOf(Answer::class, $item);
      $this->assertSame($id, $item->id);
      $this->assertSame($value, $item->value);
      $this->assertSame($value, $answers->value($id));
      $this->assertSame($provenance, $item->provenance);
      $this->assertSame($provenance, $answers->provenanceOf($id));
      $this->assertSame($panels, $item->panels);
    }
  }

  public function testSummaryListsEveryAnswer(): void {
    $answers = (new Tui($this->form()))->collect(self::PROMPTS);

    $this->assertSame(implode("\n", [
      'Harvest',
      '  Main crop: Plum (edited)',
      '  Item: Pear (edited)',
      '  Second crop: Plum',
      '  Cellar',
      '    Organic only?: yes (edited)',
      '    Stored crop: Leek (edited)',
      'Delivery',
      '  Crate label: Plum crate (derived)',
      '  Vegetable: carrot (edited)',
    ]), (new SummaryFormatter())->format($answers));
  }

  public function testHiddenFieldContributesNoAnswer(): void {
    // The validator of the absent field refuses the value, so the set settles
    // again without it.
    $answers = (new Tui($this->form()))->collect('{"2024":"Pear","2023":"Unripe"}');

    $this->assertFalse($answers->has('2023'));
    $this->assertNotInstanceOf(Answer::class, $answers->item('2023'));
    $this->assertSame('Pear', $answers->item('2024')?->value);
    $this->assertSame('', $answers->item('1')?->value);
  }

  /**
   * Tests that both headless paths refuse a value and name its field.
   *
   * @param string $prompts
   *   The supplied answers.
   * @param string $id
   *   The id of the refused field.
   */
  #[DataProvider('dataProviderRefusalNamesTheField')]
  public function testRefusalNamesTheField(string $prompts, string $id): void {
    $errors = (new Tui($this->form()))->validate($this->decoded($prompts));

    $this->assertCount(1, $errors);
    $this->assertStringContainsString('"' . $id . '"', $errors[0]);

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Invalid value for field "' . $id . '"');

    (new Tui($this->form()))->collect($prompts);
  }

  /**
   * Data provider for testRefusalNamesTheField().
   *
   * @return \Iterator<string,array{string,string}>
   *   The supplied answers and the id of the refused field.
   */
  public static function dataProviderRefusalNamesTheField(): \Iterator {
    yield 'missing required value' => ['{"2024":""}', '2024'];
    yield 'value refused by a validator' => ['{"2024":"Pear","7":true,"2023":"Unripe"}', '2023'];
    yield 'value no query finds' => ['{"2024":"Pear","5":"apple"}', '5'];
  }

  public function testValidationAcceptsWhatCollectionAccepts(): void {
    $tui = new Tui($this->form());

    $this->assertSame([], $tui->validate($this->decoded(self::PROMPTS)));
    $this->assertSame(['Missing required question "2024".', 'Unknown question "2030".'], $tui->validate($this->decoded('{"2030":"Plum"}')));
  }

  public function testEnvironmentAnswersTheField(): void {
    $fields = [];

    foreach ($this->form()->root()->children() as $panel) {
      $fields = [...$fields, ...$panel->fields()];
    }

    $inputs = (new InputResolver('ORCHARD_'))->resolve($fields, '{"1":"Peach"}', ['ORCHARD_2024' => 'Plum', 'ORCHARD_1' => 'Apple']);

    $this->assertSame(['2024' => 'Plum', '1' => 'Peach'], $inputs);
  }

  /**
   * Tests that ids counting up from 0 are written as keys.
   *
   * @param list<string> $ids
   *   The field ids.
   */
  #[DataProvider('dataProviderJsonKeepsTheIds')]
  public function testJsonKeepsTheIds(array $ids): void {
    $form = static fn(): Form => Form::create('Orchard')->panel('Harvest', 'harvest', static function (PanelBuilder $p) use ($ids): void {
      foreach ($ids as $id) {
        $p->select('Basket ' . $id, $id)->multiple()->options(['apple' => 'Apple', 'pear' => 'Pear'])->default(['pear']);
      }
    });

    $tui = new Tui($form());
    $json = $tui->collect()->toJson();

    $this->assertSame('{' . implode(',', array_map(static fn(string $id): string => '"' . $id . '":["pear"]', $ids)) . '}', $json);
    // The output of 1 collection is accepted as the input of another.
    $this->assertSame($json, (new Tui($form()))->collect($json)->toJson());

    $help = json_decode($tui->agentHelp());

    $this->assertInstanceOf(\stdClass::class, $help);
    $this->assertInstanceOf(\stdClass::class, $help->properties);
    $this->assertSame($ids, array_map(strval(...), array_keys((array) $help->properties)));

    $prompts = $tui->schema()['prompts'];

    $this->assertIsArray($prompts);
    $this->assertSame($ids, array_column($prompts, 'id'));
  }

  /**
   * Data provider for testJsonKeepsTheIds().
   *
   * @return \Iterator<string,array{list<string>}>
   *   The field ids.
   */
  public static function dataProviderJsonKeepsTheIds(): \Iterator {
    yield 'only 0' => [['0']];
    yield 'counting up from 0' => [['0', '1', '2']];
    yield 'out of order' => [['1', '0']];
    yield 'years' => [['2024', '2025']];
    yield 'beside text' => [['0', 'item', '1']];
    yield 'not stored as an integer' => [['007', '-0', '1.5']];
  }

  public function testInteractiveSessionKeepsEveryAnswer(): void {
    $enter = Key::named(KeyName::Enter);

    // Open the first panel, then answer its first field.
    $answers = (new TuiTester($this->form()))->run($enter, $enter, 'Plum', $enter);

    $this->assertSame(['2024', 'item', '1', '7', '2025', '5'], array_map(strval(...), array_keys($answers->items)));
    $this->assertSame('Plum', $answers->item('2024')?->value);
    $this->assertSame(Provenance::Edited, $answers->provenanceOf('2024'));
    // A fix-up and a computed value both follow the answer.
    $this->assertSame('Plum', $answers->item('1')?->value);
    $this->assertSame('Plum crate', $answers->item('2025')?->value);
    $this->assertSame(Provenance::Derived, $answers->item('2025')->provenance);
  }

  /**
   * The answers a JSON payload holds.
   *
   * @param string $prompts
   *   The JSON object.
   *
   * @return array<string,mixed>
   *   The answers keyed by field id.
   */
  protected function decoded(string $prompts): array {
    $answers = [];

    foreach ((array) json_decode($prompts, TRUE) as $id => $value) {
      $answers[(string) $id] = $value;
    }

    return $answers;
  }

  /**
   * A form mixing numeric and text ids over nested panels.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(): Form {
    return Form::create('Orchard')
      ->panel('Harvest', 'harvest', static function (PanelBuilder $p): void {
        $p->text('Main crop', '2024')->required();
        $p->text('Item', 'item');
        $p->text('Second crop', '1');
        $p->panel('Cellar', 'cellar', static function (PanelBuilder $p): void {
          $p->confirm('Organic only?', '7')->default(FALSE);
          $p->text('Stored crop', '2023')->when(Condition::truthy('7'))->validate(static fn(mixed $value): ?string => $value === 'Unripe' ? 'Only ripe crops are stored.' : NULL);
        });
      })
      ->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
        $p->text('Crate label', '2025')->derive(new Derive('{{2024}} crate'));
        $p->search('Vegetable', '5')->optionsFrom(static fn(string $query): array => $query === 'carrot' ? ['carrot' => 'Carrot'] : []);
      })
      ->fixup(new Fixup(set: '1', from: '2024', when: Condition::eq('2024', 'Plum')));
  }

}
