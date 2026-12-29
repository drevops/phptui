<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Field\Capability\QueryOptionsCapableTrait;
use DrevOps\PhpTui\Field\FieldFactory;
use DrevOps\PhpTui\Field\Search;
use DrevOps\PhpTui\Field\Suggest;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests options sourced from the live query as the user types.
 */
#[CoversClass(FieldBuilder::class)]
#[CoversClass(Field::class)]
#[CoversClass(FieldType::class)]
#[CoversClass(Option::class)]
#[CoversClass(Collector::class)]
#[CoversClass(SchemaValidator::class)]
#[CoversClass(ScreenController::class)]
#[CoversClass(FieldFactory::class)]
#[CoversClass(Search::class)]
#[CoversClass(Suggest::class)]
#[CoversTrait(QueryOptionsCapableTrait::class)]
#[Group('tui')]
final class QueryOptionsTest extends TestCase {

  /**
   * The produce the scripted source answers from, keyed by value.
   *
   * @var array<string,string>
   */
  protected const array PRODUCE = [
    'carrot' => 'Carrot',
    'potato' => 'Potato',
    'onion' => 'Onion',
    'pepper' => 'Pepper',
  ];

  /**
   * The queries the scripted source was asked, in order.
   *
   * @var list<string>
   */
  protected array $queries = [];

  public function testResolvesTheEmptyQueryWhenTheEditorOpens(): void {
    $tester = $this->tester($this->form());
    $tester->run($this->enter(), $this->enter());

    $this->assertSame([''], $this->queries);
    $this->assertStringContainsString('Carrot', $tester->display());
  }

  public function testTypingResolvesTheTypedQuery(): void {
    $tester = $this->tester($this->form());
    $tester->run($this->enter(), $this->enter(), 'pot');

    $this->assertSame(['', 'pot'], $this->queries);
    $this->assertStringContainsString('Potato', $tester->display());
  }

  public function testTypingBurstCostsTheSourceOneCall(): void {
    // The three characters arrive in one read, so they settle into one query
    // rather than one per character.
    $this->tester($this->form())->run($this->enter(), $this->enter(), 'pot');

    $this->assertSame(['', 'pot'], $this->queries);
  }

  public function testCharactersArrivingSeparatelyEachResolve(): void {
    $this->tester($this->form())->run($this->enter(), $this->enter(), 'p', 'o', 't');

    $this->assertSame(['', 'p', 'po', 'pot'], $this->queries);
  }

  public function testRepeatedQueryIsServedFromTheCache(): void {
    // Type "po", step back to "p", then forward to "po" again: both of the
    // retyped queries were answered already, so neither reaches the source.
    $this->tester($this->form())->run($this->enter(), $this->enter(), 'p', 'o', Key::named(KeyName::Backspace), 'o');

    $this->assertSame(['', 'p', 'po'], $this->queries);
  }

  public function testTheLoadingIndicatorIsPaintedBeforeTheResultArrives(): void {
    $tester = $this->tester($this->form());
    $tester->run($this->enter(), $this->enter());

    // The frame painted while the source was called carries the themed loading
    // ellipsis; the resolved list follows it.
    $display = $tester->display();
    $this->assertStringContainsString('…', $display);
    $this->assertStringContainsString('Carrot', $display);
  }

  public function testTheResolvedRowsAreNotFilteredAgainstTheQuery(): void {
    // The source answers "root" with a label the query does not appear in - the
    // remote did the matching, so a local filter must not drop it.
    $form = $this->form(static fn(string $query): array => $query === 'root' ? ['carrot' => 'Carrot'] : []);

    $tester = $this->tester($form);
    $tester->run($this->enter(), $this->enter(), 'root');

    $this->assertStringContainsString('Carrot', $tester->display());
  }

  public function testThrowingSourceReportsAndKeepsTheSessionAlive(): void {
    $form = $this->form(static function (string $query): array {
      if ($query !== '') {
        throw new \RuntimeException('The pantry is unreachable.');
      }

      return self::PRODUCE;
    });

    $tester = $this->tester($form);
    // After the failure the field is still editable, so a backspace returns to
    // the cached empty query and its rows.
    $answers = $tester->run($this->enter(), $this->enter(), 'p', Key::named(KeyName::Backspace), $this->enter());

    $display = $tester->display();
    $this->assertStringContainsString('Could not load options.', $display);
    $this->assertSame('carrot', $answers->value('veg'));
  }

  public function testFailedQueryIsNotRetriedWhileItStillReads(): void {
    $calls = 0;
    $form = $this->form(function (string $query) use (&$calls): array {
      $calls++;

      throw new \RuntimeException('The pantry is unreachable.');
    });

    // Two further reads that do not change the query must not call again.
    $this->tester($form)->run($this->enter(), $this->enter(), Key::named(KeyName::Down), Key::named(KeyName::Down));

    $this->assertSame(1, $calls);
  }

  public function testQueryBelowTheMinimumLengthIsNeverSent(): void {
    $form = $this->form(NULL, static fn(FieldBuilder $field): FieldBuilder => $field->minQuery(3));

    $tester = $this->tester($form);
    $tester->run($this->enter(), $this->enter(), 'po');

    $this->assertSame([], $this->queries);
    $this->assertStringContainsString('Type 3 characters to search.', $tester->display());
  }

  public function testTheMinimumLengthReleasesOnceTheQueryIsLongEnough(): void {
    $form = $this->form(NULL, static fn(FieldBuilder $field): FieldBuilder => $field->minQuery(3));

    $tester = $this->tester($form);
    $tester->run($this->enter(), $this->enter(), 'pot');

    $this->assertSame(['pot'], $this->queries);
    $this->assertStringContainsString('Potato', $tester->display());
  }

  public function testSuggestFieldIsDrivenByItsSource(): void {
    $form = Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->suggest('Fruit', 'fruit')->optionsFrom($this->source(static fn(string $query): array => $query === 'ap' ? ['Apple' => 'Apple', 'Apricot' => 'Apricot'] : []));
    });

    $tester = $this->tester($form);
    $answers = $tester->run($this->enter(), $this->enter(), 'ap', Key::named(KeyName::Down), $this->enter());

    $this->assertSame(['', 'ap'], $this->queries);
    $this->assertStringContainsString('Apricot', $tester->display());
    $this->assertSame('Apple', $answers->value('fruit'));
  }

  public function testSelectionSurvivesLaterQueryThatOmitsIt(): void {
    $form = Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->search('Basket', 'basket')->multiple()->optionsFrom($this->source(static fn(string $query): array => $query === 'pot' ? ['potato' => 'Potato'] : ['carrot' => 'Carrot']));
    });

    // Select Carrot under the empty query, then search for something that does
    // not include it: the earlier choice is still the user's.
    $answers = $this->tester($form)->run($this->enter(), $this->enter(), Key::named(KeyName::Space), 'pot', Key::named(KeyName::Space), $this->enter());

    $this->assertSame(['potato', 'carrot'], $answers->value('basket'));
  }

  public function testHeadlessLooksTheSuppliedValueUpAsItsQuery(): void {
    $answers = (new Tui($this->form()))->collect('{"veg":"potato"}');

    $this->assertSame('potato', $answers->value('veg'));
    $this->assertSame(['potato'], $this->queries);
  }

  public function testHeadlessRejectsValueNoQueryProduces(): void {
    $this->expectException(CollectException::class);
    $this->expectExceptionMessageMatches('/"turnip" was not found/');

    (new Tui($this->form()))->collect('{"veg":"turnip"}');
  }

  public function testHeadlessRejectsValueTheQueryAnswersWithout(): void {
    // The lookup returns rows, just not the one asked for, so the message can
    // name what was allowed.
    $this->expectException(CollectException::class);
    $this->expectExceptionMessageMatches('/not one of: carrot/');

    (new Tui($this->form(static fn(string $query): array => ['carrot' => 'Carrot'])))->collect('{"veg":"turnip"}');
  }

  public function testHeadlessLooksUpEachValueOfMultipleField(): void {
    $form = Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->search('Basket', 'basket')->multiple()->optionsFrom($this->source());
    });

    $answers = (new Tui($form))->collect('{"basket":["carrot","onion"]}');

    $this->assertSame(['carrot', 'onion'], $answers->value('basket'));
    $this->assertSame(['carrot', 'onion'], $this->queries);
  }

  public function testHeadlessTurnsSourceFailureIntoCollectError(): void {
    $form = $this->form(static function (string $query): array {
      throw new \RuntimeException('The pantry is unreachable.');
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessageMatches('/Could not load options for field "veg": The pantry is unreachable\./');

    (new Tui($form))->collect('{"veg":"potato"}');
  }

  /**
   * A payload check and a collection take and refuse the same queried values.
   *
   * @param array<string,mixed> $payload
   *   The payload.
   * @param list<string> $errors
   *   What the payload check reports.
   * @param list<string> $queries
   *   The queries each of the 2 sends to the source.
   */
  #[DataProvider('dataProviderValidationAgreesWithCollection')]
  public function testValidationAgreesWithCollection(array $payload, array $errors, array $queries): void {
    $tui = new Tui(Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->confirm('Box order?', 'box');
      $p->search('Vegetable', 'veg')->optionsFrom($this->source());
      $p->search('Basket', 'basket')->multiple()->maxSelections(3)->optionsFrom($this->source());
      $p->search('Extra', 'extra')->optionsFrom($this->source())->when(Condition::eq('box', TRUE));
      $p->suggest('Fruit', 'fruit')->optionsFrom($this->source());
    }));

    $this->assertSame($errors, $tui->validate($payload));
    $this->assertSame($queries, $this->queries);

    $this->queries = [];
    $refusal = NULL;

    try {
      $tui->collect(json_encode($payload, JSON_THROW_ON_ERROR));
    }
    catch (CollectException $collect_exception) {
      $refusal = $collect_exception->getMessage();
    }

    $this->assertSame($errors === [], $refusal === NULL, (string) $refusal);
    $this->assertSame($queries, $this->queries);
  }

  /**
   * Data provider for testValidationAgreesWithCollection().
   *
   * @return \Iterator<string,array{array<string,mixed>,list<string>,list<string>}>
   *   The payload, the reported errors and the queries sent.
   */
  public static function dataProviderValidationAgreesWithCollection(): \Iterator {
    yield 'found value' => [['veg' => 'potato'], [], ['potato']];
    yield 'unknown value' => [['veg' => 'turnip'], ['Question "veg": value "turnip" was not found.'], ['turnip']];
    yield 'value the query answers without' => [['veg' => 'pot'], ['Question "veg": value "pot" is not one of: potato.'], ['pot']];
    yield 'empty value' => [['veg' => ''], ['Question "veg": value "" was not found.'], []];
    yield 'found list' => [['basket' => ['carrot', 'onion']], [], ['carrot', 'onion']];
    yield 'empty list' => [['basket' => []], [], []];
    yield 'list with an unknown item' => [
      ['basket' => ['carrot', 'turnip', 'onion']],
      ['Question "basket": value "turnip" is not one of: carrot.'],
      ['carrot', 'turnip'],
    ];
    yield 'each unknown value is reported' => [
      ['veg' => 'turnip', 'basket' => ['leek']],
      ['Question "veg": value "turnip" was not found.', 'Question "basket": value "leek" was not found.'],
      ['turnip', 'leek'],
    ];
    yield 'too many items' => [
      ['basket' => ['carrot', 'potato', 'onion', 'pepper']],
      ['Question "basket" must be at most 3 items.'],
      [],
    ];
    yield 'another answer refused' => [['veg' => 'potato', 'box' => 'yes'], ['Question "box" must be a boolean.'], []];
    yield 'hidden field' => [['box' => FALSE, 'extra' => 'turnip'], [], []];
    yield 'asked field' => [['box' => TRUE, 'extra' => 'carrot'], [], ['carrot']];
    yield 'suggest hints' => [['fruit' => 'Quince'], [], []];
  }

  public function testValidationQueriesNothingBesideAnUnknownQuestion(): void {
    $errors = (new Tui($this->form()))->validate(['veg' => 'turnip', 'crate' => 'pear']);

    $this->assertSame(['Unknown question "crate".'], $errors);
    $this->assertSame([], $this->queries);
  }

  public function testValidationTurnsSourceFailureIntoCollectError(): void {
    $form = $this->form(static function (string $query): array {
      throw new \RuntimeException('The pantry is unreachable.');
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Could not load options for field "veg": The pantry is unreachable.');

    (new Tui($form))->validate(['veg' => 'potato']);
  }

  public function testValidationSourceReadsNoHiddenAnswer(): void {
    $received = [];
    $form = Form::create('Order')->panel('New order', 'order', static function (PanelBuilder $p) use (&$received): void {
      $p->confirm('Box order?', 'box');
      $p->text('Box label', 'label')->when(Condition::eq('box', TRUE));
      $p->search('Vegetable', 'veg')->optionsFrom(static function (string $query, array $answers) use (&$received): array {
        $received[] = $answers;

        return [$query => $query];
      });
    });

    $this->assertSame([], (new Tui($form))->validate(['veg' => 'potato', 'label' => 'Weekly', 'box' => FALSE]));
    $this->assertSame([['box' => FALSE, 'veg' => 'potato']], $received);
  }

  /**
   * A payload check leaves the shared fields as it found them.
   *
   * @param string $extra
   *   The value of the second field.
   * @param string|null $failure
   *   The message of the source failure, or NULL when the source answers.
   */
  #[DataProvider('dataProviderValidationLeavesNoQueriedRows')]
  public function testValidationLeavesNoQueriedRows(string $extra, ?string $failure): void {
    $tui = new Tui(Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->search('Vegetable', 'veg')->optionsFrom($this->source());
      $p->search('Extra', 'extra')->optionsFrom($this->source(static function (string $query): array {
        return $query === 'onion' ? ['onion' => 'Onion'] : throw new \RuntimeException('The pantry is unreachable.');
      }));
    }));
    $message = NULL;

    try {
      $this->assertSame([], $tui->validate(['veg' => 'potato', 'extra' => $extra]));
    }
    catch (CollectException $collect_exception) {
      $message = $collect_exception->getMessage();
    }

    $this->assertSame($failure, $message);
    $this->assertSame(['potato', $extra], $this->queries);

    foreach (Tree::fields($tui->root()) as $field) {
      $this->assertSame([], $field->optionsList(), $field->id());
    }
  }

  /**
   * Data provider for testValidationLeavesNoQueriedRows().
   *
   * @return \Iterator<string,array{string,string|null}>
   *   The value of the second field and the failure it causes.
   */
  public static function dataProviderValidationLeavesNoQueriedRows(): \Iterator {
    yield 'every source answers' => ['onion', NULL];
    yield 'a later source fails' => ['pepper', 'Could not load options for field "extra": The pantry is unreachable.'];
  }

  public function testHeadlessLeavesConditionHiddenFieldUnqueried(): void {
    // The vegetable field is hidden unless the order is a box, so it carries no
    // answer to check and must cost the source nothing.
    $form = Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->confirm('Box order?', 'box');
      $p->search('Vegetable', 'veg')->optionsFrom($this->source())->when(Condition::eq('box', TRUE));
    });

    $answers = (new Tui($form))->collect('{"box":false,"veg":"carrot"}');

    $this->assertSame([], $this->queries);
    $this->assertNull($answers->value('veg'));
  }

  public function testHeadlessLeavesAnUnansweredFieldUnqueried(): void {
    (new Tui($this->form()))->collect('{}');

    $this->assertSame([], $this->queries);
  }

  public function testHeadlessDoesNotQuerySuggestFieldHints(): void {
    $form = Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p): void {
      $p->suggest('Fruit', 'fruit')->optionsFrom($this->source());
    });

    $answers = (new Tui($form))->collect('{"fruit":"Quince"}');

    $this->assertSame('Quince', $answers->value('fruit'));
    $this->assertSame([], $this->queries);
  }

  public function testSourceReturningSomethingElseDegradesToNoOptions(): void {
    $form = $this->form(static fn(string $query): mixed => 'not a map');

    $tester = $this->tester($form);
    $tester->run($this->enter(), $this->enter());

    $this->assertStringNotContainsString('Carrot', $tester->display());
  }

  public function testFieldWithNoSourceNeverAsksForQuery(): void {
    $field = new Search(['carrot' => 'Carrot']);
    $field->handle(Key::char('c'));

    $this->assertFalse($field->isQueryDriven());
    $this->assertNull($field->pendingQuery());
  }

  public function testTheOldestCachedQueryIsDroppedOnceTheCacheIsFull(): void {
    $field = new Search([]);
    $field->driveByQuery();

    // Each character makes the query one longer, so typing fills the cache with
    // one more distinct query than it holds.
    $queries = [];
    for ($i = 0; $i <= Search::QUERY_CACHE_SIZE; $i++) {
      $field->handle(Key::char('a'));
      $query = $field->pendingQuery();
      $this->assertIsString($query);
      $queries[] = $query;
      $field->applyQuery($query, []);
    }

    // Stepping back lands on cached queries until the very first one, which the
    // newest insert evicted and which therefore has to be asked for again.
    for ($i = count($queries) - 1; $i > 0; $i--) {
      $field->handle(Key::named(KeyName::Backspace));
      $expected = $i === 1 ? $queries[0] : NULL;
      $this->assertSame($expected, $field->pendingQuery());
    }
  }

  /**
   * Dropping the oldest query leaves the others under their own text.
   *
   * @param non-empty-list<string> $queries
   *   The queries to ask, 1 more than the cache holds.
   */
  #[DataProvider('dataProviderCachedQueriesKeepTheirRowsOnceTheOldestIsDropped')]
  public function testCachedQueriesKeepTheirRowsOnceTheOldestIsDropped(array $queries): void {
    $field = $this->askedField($queries);
    $expected = [];
    $served = [];

    foreach (array_slice($queries, 1) as $query) {
      $this->retype($field, $query);
      $expected[] = [$query, NULL, $query];
      $served[] = [$query, $field->pendingQuery(), $field->value()];
    }

    $this->assertSame($expected, $served);
  }

  /**
   * A dropped query is asked again, cached again and drops the next oldest.
   *
   * @param non-empty-list<string> $queries
   *   The queries to ask, 1 more than the cache holds.
   */
  #[DataProvider('dataProviderDroppedQueryIsCachedAgainOnceAsked')]
  public function testDroppedQueryIsCachedAgainOnceAsked(array $queries): void {
    $field = $this->askedField($queries);

    $this->retype($field, $queries[0]);
    $this->assertSame($queries[0], $field->pendingQuery());
    $field->applyQuery($queries[0], Option::list([$queries[0] => 'Crate ' . $queries[0]]));

    $pending = [];

    foreach ($queries as $query) {
      $this->retype($field, $query);
      $pending[$query] = $field->pendingQuery();
    }

    $this->assertSame([$queries[1]], array_values(array_filter($pending, is_string(...))));
  }

  /**
   * Queries that fill the cache and drop the oldest one.
   *
   * @return \Iterator<string,array{non-empty-list<string>}>
   *   The queries, 1 more than the cache holds.
   */
  public static function dataProviderCachedQueriesKeepTheirRowsOnceTheOldestIsDropped(): \Iterator {
    $numbers = range(2000, 2000 + Search::QUERY_CACHE_SIZE);

    yield 'numbers' => [array_map(strval(...), $numbers)];
    yield 'numbers and words, a number first' => [array_map(static fn(int $number): string => $number % 2 === 0 ? (string) $number : 'crate' . $number, $numbers)];
    yield 'numbers and words, a word first' => [array_map(static fn(int $number): string => $number % 2 === 0 ? 'crate' . $number : (string) $number, $numbers)];
    yield 'words' => [array_map(static fn(int $number): string => 'crate' . $number, $numbers)];
  }

  /**
   * Data provider for testDroppedQueryIsCachedAgainOnceAsked().
   *
   * @return \Iterator<string,array{non-empty-list<string>}>
   *   The queries, 1 more than the cache holds.
   */
  public static function dataProviderDroppedQueryIsCachedAgainOnceAsked(): \Iterator {
    yield from self::dataProviderCachedQueriesKeepTheirRowsOnceTheOldestIsDropped();
  }

  public function testNumberNeverAskedReachesTheSourceOnceTheCacheIsFull(): void {
    $backspace = Key::named(KeyName::Backspace);
    $keys = [];

    // Each round asks for 1 digit and the 10 numbers that start with it.
    for ($tens = 1; $tens <= 5; $tens++) {
      $keys[] = (string) $tens;

      for ($units = 0; $units <= 9; $units++) {
        $keys[] = (string) $units;
        $keys[] = $backspace;
      }

      $keys[] = $backspace;
    }

    $form = $this->form(static fn(string $query): array => ['crate' . $query => 'Crate ' . $query]);
    $answers = $this->tester($form)->run($this->enter(), $this->enter(), ...[...$keys, '0', $this->enter()]);

    $this->assertGreaterThan(Search::QUERY_CACHE_SIZE, count(array_unique($this->queries)));
    $this->assertSame('crate0', $answers->value('veg'));
    $this->assertContains('0', $this->queries);
  }

  #[DataProvider('dataProviderRejectedDeclarationFailsWhenTheFormIsBuilt')]
  public function testRejectedDeclarationFailsWhenTheFormIsBuilt(\Closure $declare, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessageMatches($message);

    Form::create('Order')->panel('New order', 'order', $declare)->root();
  }

  /**
   * Declarations a query source cannot be combined with.
   *
   * @return \Iterator<string,array{\Closure,string}>
   *   The panel declaration and the expected message pattern, per case.
   */
  public static function dataProviderRejectedDeclarationFailsWhenTheFormIsBuilt(): \Iterator {
    $source = static fn(string $query): array => [];

    yield 'unsupported type' => [
      static function (PanelBuilder $p) use ($source): void {
        $p->select('Vegetable', 'veg')->optionsFrom($source);
      },
      '/of type "select" runs no query/',
    ];

    yield 'alongside static options' => [
      static function (PanelBuilder $p) use ($source): void {
        $p->search('Vegetable', 'veg')->options(['carrot' => 'Carrot'])->optionsFrom($source);
      },
      '/declare only one/',
    ];

    yield 'alongside an option loader' => [
      static function (PanelBuilder $p) use ($source): void {
        $p->search('Vegetable', 'veg')->options(static fn(): array => ['carrot' => 'Carrot'])->optionsFrom($source);
      },
      '/declare only one/',
    ];

    yield 'a minimum query with no source' => [
      static function (PanelBuilder $p): void {
        $p->search('Vegetable', 'veg')->options(['carrot' => 'Carrot'])->minQuery(2);
      },
      '/no query source to apply it to/',
    ];

    yield 'a minimum query below one character' => [
      static function (PanelBuilder $p) use ($source): void {
        $p->search('Vegetable', 'veg')->optionsFrom($source)->minQuery(0);
      },
      '/at least one character/',
    ];
  }

  /**
   * A query-driven field that has resolved each query to a row of its own.
   *
   * @param list<string> $queries
   *   The queries, each different.
   *
   * @return \DrevOps\PhpTui\Field\Search
   *   The field.
   */
  protected function askedField(array $queries): Search {
    $field = new Search([]);
    $field->driveByQuery();

    foreach ($queries as $query) {
      $this->retype($field, $query);
      $this->assertSame($query, $field->pendingQuery());
      $field->applyQuery($query, Option::list([$query => 'Crate ' . $query]));
    }

    return $field;
  }

  /**
   * Replace the query a field holds.
   *
   * @param \DrevOps\PhpTui\Field\Search $field
   *   The field.
   * @param string $query
   *   The query to type, in single-byte characters.
   */
  protected function retype(Search $field, string $query): void {
    while ($field->query() !== '') {
      $field->handle(Key::named(KeyName::Backspace));
    }

    foreach (str_split($query) as $character) {
      $field->handle(Key::char($character));
    }
  }

  /**
   * A single-panel order form whose vegetable options come from a query.
   *
   * @param \Closure|null $answer
   *   The `fn (string $query): mixed` the source answers with; NULL matches the
   *   produce list by substring, as a remote backend would.
   * @param \Closure|null $declare
   *   A `fn (FieldBuilder): FieldBuilder` adding further declarations.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(?\Closure $answer = NULL, ?\Closure $declare = NULL): Form {
    return Form::create('Order')->panel('New order', 'order', function (PanelBuilder $p) use ($answer, $declare): void {
      $field = $p->search('Vegetable', 'veg')->optionsFrom($this->source($answer));

      if ($declare instanceof \Closure) {
        $declare($field);
      }
    });
  }

  /**
   * A query source that records what it was asked before it answers.
   *
   * @param \Closure|null $answer
   *   The `fn (string $query): mixed` to answer with; NULL matches the produce
   *   list by substring.
   *
   * @return \Closure
   *   The recording source.
   */
  protected function source(?\Closure $answer = NULL): \Closure {
    return function (string $query) use ($answer): mixed {
      $this->queries[] = $query;

      if ($answer instanceof \Closure) {
        return $answer($query);
      }

      return array_filter(self::PRODUCE, static fn(string $value): bool => $query === '' || str_contains($value, $query), ARRAY_FILTER_USE_KEY);
    };
  }

  /**
   * A tester rendering the form deterministically at a workable height.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form.
   *
   * @return \DrevOps\PhpTui\Testing\TuiTester
   *   The tester.
   */
  protected function tester(Form $form): TuiTester {
    return (new TuiTester($form))->rows(16);
  }

  /**
   * The Enter key, as its own read.
   *
   * @return \DrevOps\PhpTui\Input\Key
   *   The key.
   */
  protected function enter(): Key {
    return Key::named(KeyName::Enter);
  }

}
