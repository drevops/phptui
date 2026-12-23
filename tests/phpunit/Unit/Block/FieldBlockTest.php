<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\DateBounds;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\FilePickerConstraints;
use DrevOps\PhpTui\Block\FilePickerMode;
use DrevOps\PhpTui\Block\Mode;
use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Block\RenderMode;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Block\Template;
use DrevOps\PhpTui\Block\Weekday;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Derive\Transform;
use DrevOps\PhpTui\Discovery\PathExists;
use DrevOps\PhpTui\Field\FieldInterface;
use DrevOps\PhpTui\Field\Select;
use DrevOps\PhpTui\Field\Text;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the field: the only block that collects, and the only one with modes.
 */
#[CoversClass(Field::class)]
#[Group('block')]
final class FieldBlockTest extends TestCase {

  public function testFieldStartsInViewModeShowingWhatWasAccepted(): void {
    $field = (new Field('courier', 'Courier'))->default('Valley Runs');

    $this->assertSame(Mode::View, $field->mode());
    $this->assertSame('  Courier  Valley Runs', $field->render($this->theme()));

    // The selector column is drawn whether or not the cursor is on the row, so
    // a row never shifts sideways as the cursor arrives on it.
    $this->assertSame('❯ Courier  Valley Runs', $field->focus()->render($this->theme()));
  }

  public function testOpeningFieldSwitchesItToEditMode(): void {
    $field = new Field('courier', 'Courier');

    $this->assertSame(Mode::Edit, $field->open()->mode());
    $this->assertSame(Mode::View, $field->close()->mode());
  }

  public function testTheLabelStaysPutAcrossBothModes(): void {
    $field = (new Field('basket', 'Basket', FieldType::Select))->option('apple', 'Apple');

    $this->assertStringStartsWith('  Basket', $field->render($this->theme()));
    $this->assertStringStartsWith('  Basket', $field->open()->render($this->theme()));
  }

  public function testEditModeOpensOntoTheOptionsItWasGiven(): void {
    $field = (new Field('basket', 'Basket', FieldType::Select))->option('apple', 'Apple')->option('carrot', 'Carrot');

    $rendered = $field->open()->render($this->theme());

    $this->assertStringContainsString('Apple', $rendered);
    $this->assertStringContainsString('Carrot', $rendered);
  }

  public function testOpeningFieldHandsTheValueRegionToTheEditorItsKindOpensOnto(): void {
    $courier = (new Field('courier', 'Courier'))->default('Valley Runs');
    $basket = (new Field('basket', 'Basket', FieldType::Select))->option('apple', 'Apple');

    $this->assertNotInstanceOf(FieldInterface::class, $courier->editor());

    $editor = $courier->open()->editor();

    $this->assertInstanceOf(Text::class, $editor);
    $this->assertInstanceOf(Select::class, $basket->open()->editor());

    // The editor starts from the answer the field holds, so opening a field
    // shows what is there rather than an empty one.
    $this->assertSame('Valley Runs', $editor->value());

    $this->assertNotInstanceOf(FieldInterface::class, $courier->close()->editor());
  }

  public function testOnlyWhatWasAcceptedReachesTheResult(): void {
    $field = new Field('courier', 'Courier');

    $this->assertNull($field->value());

    $this->assertTrue($field->accept('Valley Runs'));
    $this->assertSame('Valley Runs', $field->value());
  }

  public function testDraftIsDiscardedUnlessItIsAccepted(): void {
    $field = (new Field('courier', 'Courier'))->default('Valley Runs');

    $field->open()->draft('Coast Runs');
    $this->assertSame('Valley Runs', $field->value());

    $field->close();
    $this->assertSame('Valley Runs', $field->value());
  }

  public function testAcceptingDraftMakesItTheValue(): void {
    $field = (new Field('courier', 'Courier'))->default('Valley Runs');

    $field->open()->draft('Coast Runs');

    $this->assertTrue($field->accept());
    $this->assertSame('Coast Runs', $field->value());
    $this->assertSame(Mode::View, $field->mode());
  }

  public function testTypingIntoAnOpenFieldIsWhatFillsTheValueRegion(): void {
    $field = (new Field('courier', 'Courier'))->open();

    foreach (str_split('Coast') as $char) {
      $field->capture(Key::char($char));
    }

    $this->assertStringContainsString('Coast', $field->render($this->theme()));

    $field->capture(Key::named(KeyName::Enter));

    $this->assertSame('Coast', $field->value());
    $this->assertSame(Mode::View, $field->mode());
  }

  public function testSpaceTogglesAnOptionOfAnOpenMultipleSelect(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))
      ->multiple()
      ->option('apple', 'Apple')
      ->option('carrot', 'Carrot')
      ->open();

    // Space belongs to the kind rather than to whatever sends the key: the
    // field binds what its editor binds, so nothing above it knows of a toggle.
    $field->capture(Key::named(KeyName::Space));
    $field->capture(Key::named(KeyName::Down));
    $field->capture(Key::named(KeyName::Space));
    $field->capture(Key::named(KeyName::Enter));

    $this->assertSame(['apple', 'carrot'], $field->value());
  }

  public function testConfirmFieldAnswersTheKeysItsOwnKindBinds(): void {
    $field = (new Field('organic', 'Organic only?', FieldType::Confirm))->open();

    $field->capture(Key::char('y'));
    $field->capture(Key::named(KeyName::Enter));

    $this->assertTrue($field->value());
  }

  public function testCancellingAnOpenFieldLeavesTheAnswerWhereItWas(): void {
    $field = (new Field('courier', 'Courier'))->default('Valley Runs')->open();

    $field->capture(Key::char('X'));
    $field->capture(Key::named(KeyName::Escape));

    $this->assertSame('Valley Runs', $field->value());
    $this->assertSame(Mode::View, $field->mode());
  }

  public function testTheEditorOffersAndTheFieldRefuses(): void {
    $field = (new Field('courier', 'Courier'))
      ->validate(static fn(mixed $value): ?string => $value === 'Coast' ? 'Coast Runs do not deliver here.' : NULL)
      ->open();

    foreach (str_split('Coast') as $char) {
      $field->capture(Key::char($char));
    }

    $field->capture(Key::named(KeyName::Enter));

    // What a field will not take is the field's to refuse rather than the
    // editor's, so a refused value leaves the field open on what was offered.
    $this->assertSame(Mode::Edit, $field->mode());
    $this->assertSame('Coast Runs do not deliver here.', $field->refusal());
    $this->assertStringContainsString('Coast Runs do not deliver here.', $field->render($this->theme()));
    $this->assertNull($field->value());

    // The editor starts again from what was offered, so correcting it carries
    // on from what is on screen rather than from nothing.
    $field->capture(Key::char('X'));
    $field->capture(Key::named(KeyName::Enter));

    $this->assertSame('CoastX', $field->value());
  }

  public function testSettledFieldHasNoEditorToTakeTheKey(): void {
    $this->assertFalse((new Field('courier', 'Courier'))->capture(Key::char('x')));
  }

  public function testConstraintSaysWhatIsAcceptableBeforeYouAct(): void {
    $field = (new Field('weight', 'Weight'))->constrain('a number between 200 and 9000');

    $this->assertSame('a number between 200 and 9000', $field->constraint());
    $this->assertNull($field->refusal());
  }

  public function testRefusedValueIsExplainedAndDoesNotBecomeTheValue(): void {
    $field = (new Field('weight', 'Weight'))
      ->default(1200)
      ->validate(static fn(mixed $value): ?string => is_int($value) && $value >= 200 ? NULL : 'Enter at least 200.');

    $this->assertFalse($field->accept(10));
    $this->assertSame('Enter at least 200.', $field->refusal());
    $this->assertSame(1200, $field->value());
  }

  public function testRefusalClearsAsSoonAsValueIsAcceptable(): void {
    $field = (new Field('weight', 'Weight'))
      ->validate(static fn(mixed $value): ?string => is_int($value) && $value >= 200 ? NULL : 'Enter at least 200.');

    $field->accept(10);
    $this->assertNotNull($field->refusal());

    $this->assertTrue($field->accept(400));
    $this->assertNull($field->refusal());
  }

  public function testFieldIsAskedForUnlessItsConditionSaysOtherwise(): void {
    $field = new Field('organic', 'Organic only?');

    $this->assertTrue($field->appliesTo());
    $this->assertFalse($field->when(static fn(): bool => FALSE)->appliesTo());
  }

  public function testHelpIsNeverDrawnInTheRowThatOffersIt(): void {
    $field = (new Field('basket', 'Basket'))->help('Every crate is weighed at the packing bench.');

    $this->assertSame('Every crate is weighed at the packing bench.', $field->helpText());
    $this->assertStringNotContainsString('packing bench', $field->render($this->theme()));
  }

  public function testFieldCollectsTextUnlessItIsToldOtherwise(): void {
    $this->assertSame(FieldType::Text, (new Field('courier', 'Courier'))->type());
    $this->assertSame(FieldType::Number, (new Field('weight', 'Weight', FieldType::Number))->type());
    $this->assertSame('weight', (new Field('weight', 'Weight'))->id());
    $this->assertSame('Weight', (new Field('weight', 'Weight'))->labelText());
  }

  #[DataProvider('dataProviderDeclarationReadsBackAsItWasWritten')]
  public function testDeclarationReadsBackAsItWasWritten(\Closure $declare, \Closure $read, mixed $expected): void {
    $field = $declare(new Field('basket', 'Basket contents', FieldType::Select));

    $this->assertEquals($expected, $read($field));
  }

  public static function dataProviderDeclarationReadsBackAsItWasWritten(): \Iterator {
    $derive = new Derive('{{courier}}-run', Transform::Machine);
    $discover = new PathExists('composer.json');
    $template = new Template('{{orchard}}-{{fruit}}');

    yield 'description' => [
      static fn(Field $field): Field => $field->description('Pick the produce.'),
      static fn(Field $field): string => $field->descriptionText(),
      'Pick the produce.',
    ];

    yield 'help' => [
      static fn(Field $field): Field => $field->help('Crates are weighed at the bench.'),
      static fn(Field $field): string => $field->helpText(),
      'Crates are weighed at the bench.',
    ];

    yield 'placeholder' => [
      static fn(Field $field): Field => $field->placeholder('E.g. Golden Beetroot'),
      static fn(Field $field): string => $field->placeholderText(),
      'E.g. Golden Beetroot',
    ];

    yield 'completion' => [
      static fn(Field $field): Field => $field->complete(['Apple', 'Apricot']),
      static fn(Field $field): array|\Closure => $field->completion(),
      ['Apple', 'Apricot'],
    ];

    yield 'ghost' => [
      static fn(Field $field): Field => $field->ghost(),
      static fn(Field $field): bool => $field->isGhost(),
      TRUE,
    ];

    yield 'page size' => [
      static fn(Field $field): Field => $field->pageSize(8),
      static fn(Field $field): ?int => $field->pageRows(),
      8,
    ];

    yield 'multiple' => [
      static fn(Field $field): Field => $field->multiple(),
      static fn(Field $field): bool => $field->isMultiple(),
      TRUE,
    ];

    yield 'required' => [
      static fn(Field $field): Field => $field->required(),
      static fn(Field $field): bool => $field->isRequired(),
      TRUE,
    ];

    yield 'revealable' => [
      static fn(Field $field): Field => $field->revealable(),
      static fn(Field $field): bool => $field->isRevealable(),
      TRUE,
    ];

    yield 'confirmation' => [
      static fn(Field $field): Field => $field->confirmation(),
      static fn(Field $field): bool => $field->isConfirmation(),
      TRUE,
    ];

    yield 'external editor' => [
      static fn(Field $field): Field => $field->externalEditor(),
      static fn(Field $field): bool => $field->isExternalEditor(),
      TRUE,
    ];

    yield 'standalone' => [
      static fn(Field $field): Field => $field->standalone(),
      static fn(Field $field): RenderMode => $field->renderMode(),
      RenderMode::Standalone,
    ];

    yield 'inline' => [
      static fn(Field $field): Field => $field->standalone(FALSE),
      static fn(Field $field): RenderMode => $field->renderMode(),
      RenderMode::Inline,
    ];

    yield 'derive' => [
      static fn(Field $field): Field => $field->derive($derive),
      static fn(Field $field): ?Derive => $field->derivation(),
      $derive,
    ];

    yield 'discover' => [
      static fn(Field $field): Field => $field->discover($discover),
      static fn(Field $field): mixed => $field->discovery(),
      $discover,
    ];

    yield 'environment name' => [
      static fn(Field $field): Field => $field->env('ORCHARD_BASKET'),
      static fn(Field $field): string => $field->envName(),
      'ORCHARD_BASKET',
    ];

    yield 'environment aliases' => [
      static fn(Field $field): Field => $field->envAliases(['BASKET', 'CRATE']),
      static fn(Field $field): array => $field->envAliasesList(),
      ['BASKET', 'CRATE'],
    ];

    yield 'picker constraints' => [
      static fn(Field $field): Field => $field->filesOnly()->extensions(['csv'])->maxSize(2048),
      static fn(Field $field): FilePickerConstraints => $field->pickerConstraints(),
      new FilePickerConstraints(FilePickerMode::File, ['csv'], 2048),
    ];

    yield 'picker constraints in any order' => [
      static fn(Field $field): Field => $field->maxSize(2048)->extensions(['csv'])->filesOnly(),
      static fn(Field $field): FilePickerConstraints => $field->pickerConstraints(),
      new FilePickerConstraints(FilePickerMode::File, ['csv'], 2048),
    ];

    yield 'picker directories only' => [
      static fn(Field $field): Field => $field->extensions(['csv'])->directoriesOnly(),
      static fn(Field $field): FilePickerConstraints => $field->pickerConstraints(),
      new FilePickerConstraints(FilePickerMode::Directory, ['csv']),
    ];

    yield 'number bounds' => [
      static fn(Field $field): Field => $field->min(200)->max(9000)->step(50),
      static fn(Field $field): ?NumberBounds => $field->numberBounds(),
      new NumberBounds(200, 9000, 50),
    ];

    yield 'number bounds in any order' => [
      static fn(Field $field): Field => $field->step(50)->max(9000)->min(200),
      static fn(Field $field): ?NumberBounds => $field->numberBounds(),
      new NumberBounds(200, 9000, 50),
    ];

    yield 'number bounds with one end' => [
      static fn(Field $field): Field => $field->max(9000),
      static fn(Field $field): ?NumberBounds => $field->numberBounds(),
      new NumberBounds(NULL, 9000),
    ];

    yield 'date bounds' => [
      static fn(Field $field): Field => $field->minDate(new \DateTimeImmutable('2026-01-01'))->maxDate(new \DateTimeImmutable('2026-12-31'))->weekStart(Weekday::Sunday),
      static fn(Field $field): ?DateBounds => $field->dateBounds(),
      new DateBounds(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'), Weekday::Sunday),
    ];

    yield 'date bounds in any order' => [
      static fn(Field $field): Field => $field->weekStart(Weekday::Sunday)->maxDate(new \DateTimeImmutable('2026-12-31'))->minDate(new \DateTimeImmutable('2026-01-01')),
      static fn(Field $field): ?DateBounds => $field->dateBounds(),
      new DateBounds(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'), Weekday::Sunday),
    ];

    yield 'date bounds start the week on monday' => [
      static fn(Field $field): Field => $field->minDate(new \DateTimeImmutable('2026-01-01')),
      static fn(Field $field): ?DateBounds => $field->dateBounds(),
      new DateBounds(new \DateTimeImmutable('2026-01-01')),
    ];

    yield 'selection bounds' => [
      static fn(Field $field): Field => $field->minSelections(2)->maxSelections(3),
      static fn(Field $field): ?SelectionBounds => $field->selectionBounds(),
      new SelectionBounds(2, 3),
    ];

    yield 'selection bounds in any order' => [
      static fn(Field $field): Field => $field->maxSelections(3)->minSelections(2),
      static fn(Field $field): ?SelectionBounds => $field->selectionBounds(),
      new SelectionBounds(2, 3),
    ];

    yield 'picker start' => [
      static fn(Field $field): Field => $field->startIn('/orchard'),
      static fn(Field $field): string => $field->pickerStart(),
      '/orchard',
    ];

    yield 'picker hidden entries' => [
      static fn(Field $field): Field => $field->showHidden(),
      static fn(Field $field): bool => $field->isShowingHidden(),
      TRUE,
    ];

    yield 'template' => [
      static fn(Field $field): Field => $field->pattern($template),
      static fn(Field $field): ?Template => $field->template(),
      $template,
    ];

    yield 'rating captions' => [
      static fn(Field $field): Field => $field->captions([1 => 'Unripe', 5 => 'Ripe']),
      static fn(Field $field): array => $field->ratingCaptions(),
      [1 => 'Unripe', 5 => 'Ripe'],
    ];

    yield 'query minimum length' => [
      static fn(Field $field): Field => $field->optionsFrom(static fn(): array => [])->minQuery(3),
      static fn(Field $field): int => $field->queryMinLength(),
      3,
    ];

    yield 'schema default' => [
      static fn(Field $field): Field => $field->schemaDefault('apple'),
      static fn(Field $field): mixed => $field->schemaDefaultValue(),
      'apple',
    ];
  }

  public function testDeclaredNullDefaultIsStillDeclaredInMachineOutput(): void {
    $field = new Field('basket', 'Basket contents');

    $this->assertFalse($field->isSchemaDefault());
    $this->assertTrue($field->schemaDefault(NULL)->isSchemaDefault());
    $this->assertNull($field->schemaDefaultValue());
  }

  #[DataProvider('dataProviderEachBoundReachesTheValueItMeasures')]
  public function testEachBoundReachesTheValueItMeasures(Field $field, mixed $value, ?string $violation): void {
    $this->assertSame($violation, $field->boundsViolation($value));
  }

  public static function dataProviderEachBoundReachesTheValueItMeasures(): \Iterator {
    $numbers = static fn(): Field => (new Field('weight', 'Weight', FieldType::Number))->min(200)->max(9000);
    $dates = static fn(): Field => (new Field('harvest', 'Harvest date', FieldType::Calendar))
      ->minDate(new \DateTimeImmutable('2026-01-01'))->maxDate(new \DateTimeImmutable('2026-12-31'));
    $counts = static fn(): Field => (new Field('basket', 'Basket contents', FieldType::Select))->multiple()->minSelections(2)->maxSelections(3);

    yield 'number in range' => [$numbers(), 1200, NULL];
    yield 'number below' => [$numbers(), 10, 'between 200 and 9000'];
    yield 'number above' => [$numbers(), 90000, 'between 200 and 9000'];
    yield 'date in range' => [$dates(), '2026-07-15', NULL];
    yield 'date outside' => [$dates(), '2025-07-15', 'between 2026-01-01 and 2026-12-31'];
    yield 'count in range' => [$counts(), ['apple', 'carrot'], NULL];
    yield 'count below' => [$counts(), ['apple'], 'between 2 and 3 items'];
    yield 'unbounded' => [new Field('courier', 'Courier'), 'Valley Runs', NULL];
  }

  public function testFieldWithNoBoundsDeclaredReadsBackNone(): void {
    $field = new Field('basket', 'Basket contents');

    $this->assertNull($field->numberBounds());
    $this->assertNull($field->dateBounds());
    $this->assertNull($field->selectionBounds());
    $this->assertTrue($field->pickerConstraints()->isUnconstrained());
  }

  #[DataProvider('dataProviderContradictoryBoundPartIsRefused')]
  public function testContradictoryBoundPartIsRefused(\Closure $declare, string $says): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($says);

    $declare(new Field('basket', 'Basket contents'));
  }

  public static function dataProviderContradictoryBoundPartIsRefused(): \Iterator {
    yield 'max below min' => [
      static fn(Field $field): Field => $field->min(9000)->max(200),
      'Number bounds declare a minimum of 9000 above the maximum of 200.',
    ];

    yield 'min above max' => [
      static fn(Field $field): Field => $field->max(200)->min(9000),
      'Number bounds declare a minimum of 9000 above the maximum of 200.',
    ];

    yield 'max date before min date' => [
      static fn(Field $field): Field => $field->minDate(new \DateTimeImmutable('2026-12-31'))->maxDate(new \DateTimeImmutable('2026-01-01')),
      'Date bounds declare a minimum of 2026-12-31 after the maximum of 2026-01-01.',
    ];

    yield 'min selections below one' => [
      static fn(Field $field): Field => $field->minSelections(0),
      'Selection bounds declare a minimum of 0 below one.',
    ];

    yield 'max selections below one' => [
      static fn(Field $field): Field => $field->maxSelections(0),
      'Selection bounds declare a maximum of 0 below one.',
    ];

    yield 'max size below one byte' => [
      static fn(Field $field): Field => $field->maxSize(0),
      'File picker constraints declare a maximum size of 0 below one byte.',
    ];
  }

  public function testValueOutsideDeclaredBoundIsRefusedWithTheRangeItMissed(): void {
    $field = (new Field('weight', 'Weight', FieldType::Number))->default(1200)->min(200)->max(9000);

    $this->assertFalse($field->accept(10));
    $this->assertSame('Enter a number between 200 and 9000.', $field->refusal());
    $this->assertSame(1200, $field->value());

    $this->assertTrue($field->accept(400));
  }

  #[DataProvider('dataProviderLimitIsRefusedInTheVoiceOfWhatItGoverns')]
  public function testLimitIsRefusedInTheVoiceOfWhatItGoverns(Field $field, mixed $value, string $says): void {
    $this->assertFalse($field->accept($value));
    $this->assertSame($says, $field->refusal());
  }

  public static function dataProviderLimitIsRefusedInTheVoiceOfWhatItGoverns(): \Iterator {
    yield 'a number is entered' => [
      (new Field('weight', 'Weight', FieldType::Number))->min(200)->max(9000),
      10,
      'Enter a number between 200 and 9000.',
    ];

    yield 'a date is what it must be' => [
      (new Field('harvest', 'Harvest date', FieldType::Calendar))->minDate(new \DateTimeImmutable('2026-01-01'))->maxDate(new \DateTimeImmutable('2026-12-31')),
      '2025-07-15',
      'must be between 2026-01-01 and 2026-12-31.',
    ];

    yield 'a count is selected' => [
      (new Field('basket', 'Basket contents', FieldType::Select))->multiple()->minSelections(2)->maxSelections(3),
      ['apple'],
      'Select between 2 and 3 items.',
    ];
  }

  #[DataProvider('dataProviderRequiredFieldRefusesAnEmptyAnswer')]
  public function testRequiredFieldRefusesAnEmptyAnswer(mixed $value, bool $accepted): void {
    $field = (new Field('basket', 'Basket contents'))->required();

    $this->assertSame($accepted, $field->accept($value));
  }

  public static function dataProviderRequiredFieldRefusesAnEmptyAnswer(): \Iterator {
    yield 'empty string' => ['', FALSE];
    yield 'empty list' => [[], FALSE];
    yield 'nothing' => [NULL, FALSE];
    // Strictly compared, so a decision against and a count of none are answers
    // rather than omissions.
    yield 'false' => [FALSE, TRUE];
    yield 'zero' => [0, TRUE];
    yield 'a value' => ['apple', TRUE];
  }

  public function testMissingRequiredAnswerIsExplainedByTheLabelUnlessItSaysOtherwise(): void {
    $derived = (new Field('basket', 'Basket contents'))->required();
    $declared = (new Field('basket', 'Basket contents'))->required(TRUE, 'Pick at least one crate.');

    $this->assertSame('Basket contents is required.', $derived->requiredViolation(''));
    $this->assertSame('Pick at least one crate.', $declared->requiredViolation(''));
    $this->assertNull((new Field('basket', 'Basket contents'))->requiredViolation(''));
  }

  public function testFieldHandsBackWhatItWasDeclaredToRefuseAndNormalizeWith(): void {
    $validate = static fn(mixed $value): ?string => NULL;
    $transform = static fn(mixed $value): mixed => $value;
    $field = (new Field('courier', 'Courier'))->required(TRUE, 'Name the courier.')->validate($validate)->transform($transform);

    $this->assertSame('Name the courier.', $field->requiredMessage());
    $this->assertSame($validate, $field->validator());
    $this->assertSame($transform, $field->transformer());

    $bare = new Field('courier', 'Courier');

    $this->assertSame('', $bare->requiredMessage());
    $this->assertNotInstanceOf(\Closure::class, $bare->validator());
    $this->assertNotInstanceOf(\Closure::class, $bare->transformer());
  }

  public function testAcceptedValueIsNormalizedBeforeItIsHeld(): void {
    $field = (new Field('courier', 'Courier'))->transform(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value);

    $this->assertTrue($field->accept('  Valley Runs  '));
    $this->assertSame('Valley Runs', $field->value());
  }

  public function testRefusedValueIsNeverNormalized(): void {
    $field = (new Field('courier', 'Courier'))
      ->transform(static fn(mixed $value): string => 'transformed')
      ->validate(static fn(mixed $value): string => 'Enter a courier.');

    $this->assertFalse($field->accept('Valley Runs'));
    $this->assertNull($field->value());
  }

  #[DataProvider('dataProviderAnswerIsListWhenTheFieldCollectsOne')]
  public function testAnswerIsListWhenTheFieldCollectsOne(Field $field, bool $list, bool $choice): void {
    $this->assertSame($list, $field->isCollectingList());
    $this->assertSame($choice, $field->isMultiChoice());
  }

  public static function dataProviderAnswerIsListWhenTheFieldCollectsOne(): \Iterator {
    yield 'one value' => [new Field('courier', 'Courier'), FALSE, FALSE];
    yield 'several picks' => [(new Field('basket', 'Basket', FieldType::Select))->multiple(), TRUE, TRUE];
    yield 'several paths' => [(new Field('crates', 'Crates', FieldType::FilePicker))->multiple(), TRUE, FALSE];
    yield 'a ranking' => [new Field('order', 'Order', FieldType::Reorder), TRUE, TRUE];
  }

  public function testOptionsAreDrawnInTheOrderTheyWereDeclared(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))
      ->heading('Fruit')
      ->option('apple', 'Apple')
      ->separator()
      ->heading('Vegetables')
      ->option('carrot', 'Carrot');

    $kinds = array_map(static fn(object $option): OptionType => $option->type, $field->optionsList());

    $expected = [OptionType::Heading, OptionType::Option, OptionType::Separator, OptionType::Heading, OptionType::Option];
    $this->assertSame($expected, $kinds);
    $this->assertSame(['apple', 'carrot'], $field->selectableValues());
  }

  public function testOptionValueStaysTheStringItWasDeclaredAs(): void {
    // Rows are held as a list carrying their own value, so a numeric-looking
    // value is never coerced the way an array key would be.
    $field = (new Field('grade', 'Grade', FieldType::Select))->option('0', 'Unripe')->option('1', 'Ripe');

    $this->assertSame(['0', '1'], $field->selectableValues());
    $this->assertSame('Unripe', $field->optionOf('0')?->label);
    $this->assertTrue($field->accept('0'));
    $this->assertSame('0', $field->value());
  }

  public function testDeclaringValueTwiceReplacesTheOptionWhereItAlreadySits(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))
      ->option('apple', 'Apple')
      ->option('carrot', 'Carrot')
      ->option('apple', 'Golden Apple');

    $this->assertCount(2, $field->optionsList());
    $this->assertSame('Golden Apple', $field->optionOf('apple')?->label);
    $this->assertSame(['apple', 'carrot'], $field->selectableValues());
  }

  public function testOptionWithNoLabelDrawsItsOwnValue(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))->option('apple');

    $this->assertSame('apple', $field->optionOf('apple')?->label);
    $this->assertNotInstanceOf(Option::class, $field->optionOf('carrot'));
  }

  #[DataProvider('dataProviderValueOutsideTheOptionsIsRefused')]
  public function testValueOutsideTheOptionsIsRefused(Field $field, mixed $value, ?string $error): void {
    $this->assertSame($error, $field->optionViolation($value));
  }

  public static function dataProviderValueOutsideTheOptionsIsRefused(): \Iterator {
    $basket = static fn(): Field => (new Field('basket', 'Basket contents', FieldType::Select))
      ->option('apple', 'Apple')
      ->option('carrot', 'Carrot', disabled: TRUE, disabled_reason: 'Out of season.')
      ->option('turnip', 'Turnip', disabled: TRUE);

    yield 'a listed value' => [$basket(), 'apple', NULL];
    yield 'an unlisted value' => [$basket(), 'plum', 'value "plum" is not one of: apple'];
    yield 'a disabled value' => [$basket(), 'carrot', 'option "carrot" is disabled: Out of season.'];
    yield 'a disabled value with no reason' => [$basket(), 'turnip', 'option "turnip" is disabled'];
    yield 'no options at all' => [new Field('basket', 'Basket', FieldType::Select), 'plum', NULL];
    yield 'nothing to constrain' => [new Field('courier', 'Courier'), 'Valley Runs', NULL];

    yield 'one value where a list is owed' => [
      (new Field('basket', 'Basket', FieldType::Select))->multiple()->option('apple', 'Apple'),
      'apple',
      'value must be a list',
    ];

    yield 'a ranking that misses an option' => [
      (new Field('order', 'Order', FieldType::Reorder))->option('apple')->option('carrot'),
      ['apple'],
      'must rank every option exactly once (apple, carrot)',
    ];

    yield 'a full ranking' => [
      (new Field('order', 'Order', FieldType::Reorder))->option('apple')->option('carrot'),
      ['apple', 'carrot'],
      NULL,
    ];

    yield 'a list of listed values' => [
      (new Field('basket', 'Basket', FieldType::Select))->multiple()->option('apple')->option('carrot'),
      ['apple', 'carrot'],
      NULL,
    ];

    yield 'a list carrying an unlisted value' => [
      (new Field('basket', 'Basket', FieldType::Select))->multiple()->option('apple')->option('carrot'),
      ['apple', 'plum'],
      'value "plum" is not one of: apple, carrot',
    ];
  }

  public function testValueIsRefusedWhenTheQueryResolvedToNothingThatCarriesIt(): void {
    // Options that follow a query constrain the value to whatever they resolved
    // to, so resolving to nothing means the value does not exist.
    $field = (new Field('basket', 'Basket contents', FieldType::Search))->optionsFrom(static fn(): array => []);

    $this->assertSame('value "plum" was not found', $field->optionViolation('plum'));
  }

  #[DataProvider('dataProviderOptionsAreUnsettledWhileSomethingOwesThem')]
  public function testOptionsAreUnsettledWhileSomethingOwesThem(Field $field, bool $settled, bool $dynamic): void {
    $this->assertSame($settled, $field->isSettledOptions());
    $this->assertSame($dynamic, $field->isDynamicOptions());
  }

  public static function dataProviderOptionsAreUnsettledWhileSomethingOwesThem(): \Iterator {
    $field = static fn(): Field => new Field('basket', 'Basket contents', FieldType::Select);

    yield 'declared' => [$field()->option('apple', 'Apple'), TRUE, FALSE];
    yield 'declared as a map' => [$field()->options(['apple' => 'Apple']), TRUE, FALSE];
    yield 'loaded once' => [$field()->options(static fn(): array => []), FALSE, FALSE];
    yield 'resolved from the answers' => [$field()->options(static fn(array $answers): array => []), FALSE, TRUE];
    yield 'resolved from a query' => [$field()->optionsFrom(static fn(): array => []), FALSE, TRUE];
  }

  public function testWhatOwesTheOptionsIsReadBackAsItWasDeclared(): void {
    $loader = static fn(): array => ['apple' => 'Apple'];
    $resolver = static fn(array $answers): array => ['carrot' => 'Carrot'];
    $source = static fn(string $query, array $answers): array => ['plum' => 'Plum'];

    $field = (new Field('basket', 'Basket contents', FieldType::Search))->options($loader)->options($resolver)->optionsFrom($source);

    $this->assertSame($loader, $field->loader());
    $this->assertSame($resolver, $field->resolver());
    $this->assertSame($source, $field->fetcher());
  }

  public function testOptionsDeclaredAsMapAreAddedInOrder(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))->option('apple', 'Apple')->options(['carrot' => 'Carrot', 7 => 'Plum seven']);

    $this->assertSame(['apple', 'carrot', '7'], $field->selectableValues());
    $this->assertSame('Plum seven', $field->optionOf('7')?->label);
  }

  public function testSettlingTheOptionsRetiresTheLoaderThatOwedThem(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))->options(static fn(): array => ['apple' => 'Apple']);

    $field->settle(['apple' => 'Apple', 'carrot' => 'Carrot']);

    $this->assertSame(['apple', 'carrot'], $field->selectableValues());
    $this->assertNotInstanceOf(\Closure::class, $field->loader());
    $this->assertTrue($field->isSettledOptions());
  }

  public function testOptionsThatAreNotMapOfLabelsSettleToNone(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))->option('apple', 'Apple');

    $this->assertSame([], $field->settle('not a map')->optionsList());
  }

  public function testValueThatDoesNotFitTheDeclaredShapeIsRefused(): void {
    $field = (new Field('crate', 'Crate code', FieldType::Template))->pattern(new Template('{{orchard}}-{{fruit}}'));

    $this->assertNull($field->templateViolation('valley-apple'));
    $this->assertNull($field->templateViolation(''));
    $this->assertNull((new Field('courier', 'Courier'))->templateViolation('anything'));

    $this->assertFalse($field->accept('valley'));
    $this->assertStringContainsString('does not match the template', (string) $field->refusal());
  }

  public function testShapeIsMeasuredAndNormalizedWhole(): void {
    $seen = NULL;
    $field = (new Field('crate', 'Crate code', FieldType::Template))
      ->pattern(new Template('{{orchard}}-{{fruit}}'))
      ->validate(static function (mixed $value) use (&$seen): ?string {
        $seen = $value;

        return $value === 'VALLEY-APPLE' ? NULL : 'Unknown crate.';
      })
      ->transform(static fn(mixed $value): string => is_string($value) ? strtoupper($value) : '');

    // The shape is filled in slot by slot and normalized and refused whole, so
    // neither ever sees a part of it. The validator judges the normalized
    // value, because that is the one held.
    $this->assertFalse($field->accept('valley-pear'));
    $this->assertSame('VALLEY-PEAR', $seen);
    $this->assertSame('Unknown crate.', $field->refusal());

    $this->assertTrue($field->accept('valley-apple'));
    $this->assertSame('VALLEY-APPLE', $field->value());
  }

  public function testPathOutsideTheDeclaredLimitsIsRefused(): void {
    $field = (new Field('manifest', 'Manifest', FieldType::FilePicker))
      ->filesOnly()->extensions(['csv']);

    $this->assertNull($field->pickerViolation(''));
    $this->assertSame('an existing file', $field->pickerViolation('/orchard/missing.csv'));
    // Limits left on a field that browses nothing govern nothing.
    $this->assertNull((new Field('courier', 'Courier'))->filesOnly()->extensions(['csv'])->pickerViolation('/orchard/missing.csv'));

    $this->assertFalse($field->accept('/orchard/missing.csv'));
    $this->assertSame('Choose an existing file.', $field->refusal());
  }

  #[DataProvider('dataProviderDeclarationThatCouldNotBeHonouredIsRefused')]
  public function testDeclarationThatCouldNotBeHonouredIsRefused(\Closure $declare, string $says): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($says);

    $declare(new Field('basket', 'Basket contents', FieldType::Select));
  }

  public static function dataProviderDeclarationThatCouldNotBeHonouredIsRefused(): \Iterator {
    yield 'an unportable name' => [
      static fn(Field $field): Field => $field->env('ORCHARD-BASKET'),
      'which is not portable',
    ];

    yield 'an unportable alias' => [
      static fn(Field $field): Field => $field->envAliases(['9BASKET']),
      'which is not portable',
    ];

    yield 'an alias repeating the name' => [
      static fn(Field $field): Field => $field->env('BASKET')->envAliases(['BASKET']),
      'declares the environment variable "BASKET" twice',
    ];

    yield 'an alias repeating an alias' => [
      static fn(Field $field): Field => $field->envAliases(['CRATE', 'CRATE']),
      'declares the environment variable "CRATE" twice',
    ];

    yield 'a caption off the scale' => [
      static fn(Field $field): Field => $field->min(1)->max(5)->captions([9 => 'Ripe']),
      'captions the point 9, which is outside its scale of between 1 and 5',
    ];

    yield 'a page of no rows' => [
      static fn(Field $field): Field => $field->pageSize(0),
      'a page shows at least one',
    ];

    yield 'a query floor of no characters' => [
      static fn(Field $field): Field => $field->minQuery(0),
      'it must be at least one character',
    ];
  }

  public function testEditModeDrawsGroupedDisabledAndDividedOptions(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))
      ->heading('Fruit')
      ->option('apple', 'Apple')
      ->separator()
      ->option('carrot', 'Carrot', disabled: TRUE, disabled_reason: 'Out of season.')
      ->default('apple');

    $lines = explode("\n", $field->open()->render($this->theme()));

    $this->assertStringContainsString('Fruit', $lines[0]);
    $this->assertStringContainsString('Apple', $lines[1]);
    $this->assertStringContainsString('─', $lines[2]);
    $this->assertStringContainsString('Carrot', $lines[3]);
    $this->assertStringContainsString('Out of season.', $lines[3]);
  }

  public function testDescriptionIsDrawnWhetherOrNotTheFieldIsOpen(): void {
    // What is being asked is worth saying before the row is opened: a reader
    // decides what to answer without opening anything.
    $field = (new Field('basket', 'Basket contents'))->description('Pick the produce.')->default('apple');

    $this->assertStringContainsString('Pick the produce.', $field->render($this->theme()));
    $this->assertStringContainsString('Pick the produce.', $field->open()->render($this->theme()));
  }

  public function testDescriptionUnderSettledRowLinesUpWithTheAnswer(): void {
    $field = (new Field('basket', 'Basket contents'))->description('Pick the produce.')->default('apple');

    // The explanation steps in to the column the answer starts in, so the row
    // above it reads as the thing it explains.
    $this->assertSame(['  Basket contents  apple', '                   Pick the produce.'], explode("\n", $field->render($this->theme())));
  }

  public function testChosenOptionIsMarkedAcrossOneValueAndSeveral(): void {
    $one = (new Field('basket', 'Basket contents', FieldType::Select))->option('apple', 'Apple')->option('carrot', 'Carrot')->default('carrot');
    $several = (new Field('basket', 'Basket contents', FieldType::Select))
      ->multiple()
      ->option('apple', 'Apple')
      ->option('carrot', 'Carrot')
      ->option('plum', 'Plum')
      ->default(['apple', 'carrot']);

    // A single choice is a radio list and several is a checkbox list, which is
    // the editor's shape rather than the row's: the field hands the region over
    // and the kind decides what fills it.
    $this->assertSame(['○ Apple', '● Carrot'], $this->optionLines($one));
    $this->assertSame(['❯ ◼ Apple', '◼ Carrot', '◻ Plum'], $this->optionLines($several));
  }

  public function testSeveralAnswersReadAsOneLineWhileTheFieldIsSettled(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))
      ->multiple()
      ->option('apple', 'Apple')
      ->option('carrot', 'Carrot')
      ->default(['apple', 'carrot']);

    $this->assertSame('  Basket contents  apple, carrot', $field->render($this->theme()));
  }

  public function testRowSaysItsOptionsAreStillComingRatherThanReadingAsEmpty(): void {
    $field = (new Field('basket', 'Basket contents', FieldType::Select))->options(static fn(): array => ['apple' => 'Apple']);

    // Nothing has asked the loader yet, which is what a reader meets while a
    // panel that fetches its own rows is being opened.
    $this->assertSame('  Basket contents  Loading…', $field->render($this->theme()));

    $this->assertSame('  Basket contents', $field->settle(['apple' => 'Apple'])->render($this->theme()));
  }

  public function testBadgeSitsAtTheEdgeOfTheFrameRatherThanBesideTheAnswer(): void {
    $field = (new Field('courier', 'Courier'))->default('Valley Runs')->badge('edited');

    $row = $field->render(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::None)));

    // The badge belongs in a column of its own, so it is set against the width
    // the theme lays the frame out to rather than against the answer's length.
    $this->assertStringStartsWith('  Courier  Valley Runs', $row);
    $this->assertStringEndsWith(' edited ', $row);
    $this->assertSame(40, Ansi::width($row));
  }

  public function testOpenFieldSaysWhatItAcceptsUntilSomethingIsRefused(): void {
    $field = (new Field('weight', 'Weight', FieldType::Number))
      ->constrain('a weight between 200 and 9000')
      ->min(200)->max(9000)
      ->open();

    $this->assertStringContainsString('a weight between 200 and 9000', $field->render($this->theme()));

    // The two share one line and never appear together, so the refusal is what
    // is drawn from the moment there is one.
    $this->assertFalse($field->accept(10));

    $rendered = $field->render($this->theme());
    $this->assertStringContainsString('Enter a number between 200 and 9000.', $rendered);
    $this->assertStringNotContainsString('a weight between 200 and 9000', $rendered);
  }

  /**
   * The option rows an open field draws, with the label prefix taken off.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   *
   * @return list<string>
   *   The rows.
   */
  protected function optionLines(Field $field): array {
    $lines = explode("\n", $field->open()->render($this->theme()));

    return array_map(static fn(string $line): string => trim(str_replace('Basket contents', '', $line)), $lines);
  }

  /**
   * A theme with colour off, so the assertions read as plain strings.
   */
  protected function theme(): DefaultTheme {
    return new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE));
  }

}
