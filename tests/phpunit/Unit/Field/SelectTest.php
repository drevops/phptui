<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Field\AbstractField;
use DrevOps\PhpTui\Field\Capability\FilterCapableTrait;
use DrevOps\PhpTui\Field\Capability\OptionsCapableTrait;
use DrevOps\PhpTui\Field\Capability\PagingCapableTrait;
use DrevOps\PhpTui\Field\Capability\SelectionBoundedCapableTrait;
use DrevOps\PhpTui\Field\Capability\SelectionCapableTrait;
use DrevOps\PhpTui\Field\Select;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\ArrayKeyStream;
use DrevOps\PhpTui\Testing\FieldRunner;
use DrevOps\PhpTui\Tests\Traits\AssertsPagingTrait;
use DrevOps\PhpTui\Tests\Traits\MixedOptionsTrait;
use DrevOps\PhpTui\Theme\DefaultTheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the select field, single-choice and multiple-choice.
 */
#[CoversClass(Select::class)]
#[CoversClass(AbstractField::class)]
#[CoversTrait(OptionsCapableTrait::class)]
#[CoversTrait(SelectionCapableTrait::class)]
#[CoversTrait(SelectionBoundedCapableTrait::class)]
#[CoversTrait(FilterCapableTrait::class)]
#[CoversTrait(PagingCapableTrait::class)]
#[Group('field')]
final class SelectTest extends TestCase {

  use AssertsPagingTrait;
  use MixedOptionsTrait;

  public function testNavigatesAndSelects(): void {
    $field = new Select(['a' => 'Apple', 'b' => 'Banana', 'c' => 'Cherry'], 'a');

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Down),
      Key::named(KeyName::Down),
      Key::named(KeyName::Up),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame('b', $value);
    $this->assertStringContainsString('●', $field->view(new DefaultTheme()));
  }

  public function testDefaultHighlight(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], 'b');

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame('b', $value);
  }

  public function testBoundsClamp(): void {
    $field = new Select(['a' => 'A', 'b' => 'B']);

    $field->handle(Key::named(KeyName::Up));
    $this->assertSame('a', $field->value());

    $field->handle(Key::named(KeyName::Down));
    $field->handle(Key::named(KeyName::Down));
    $this->assertSame('b', $field->value());
  }

  public function testRefusalIsShownUnderTheList(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], 'a');

    $field->refused('Not allowed.');

    $this->assertStringContainsString('Not allowed.', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testCancel(): void {
    $field = new Select(['a' => 'A', 'b' => 'B']);

    $field->handle(Key::named(KeyName::Escape));

    $this->assertTrue($field->isCancelled());
  }

  public function testSetKeysInjectsBindings(): void {
    // An injected scope map takes over from the lazy default: the vim select
    // scope binds j to move-down, which the default preset does not.
    $field = (new Select(['a' => 'A', 'b' => 'B'], 'a'))
      ->setKeys(KeyMapManager::create('vim')->forField(FieldType::Select));

    $field->handle(Key::char('j'));

    $this->assertSame('b', $field->value());
  }

  public function testNavigationSkipsHeadingsSeparatorsAndDisabled(): void {
    $field = new Select($this->mixedOptions());

    // From Apple (0): Down skips the heading to Banana (2); Down skips the
    // separator and the disabled Cherry to Date (5).
    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Down),
      Key::named(KeyName::Down),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame('d', $value);
  }

  public function testUpSkipsBackOverDisabled(): void {
    $field = new Select($this->mixedOptions());

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Down),
      Key::named(KeyName::Down),
      Key::named(KeyName::Up),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame('b', $value);
  }

  public function testDefaultOnDisabledFallsBackToFirstSelectable(): void {
    $field = new Select($this->mixedOptions(), 'c');

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame('a', $value);
  }

  public function testRendersHeadingSeparatorAndDisabledReason(): void {
    $view = Ansi::strip((new Select($this->mixedOptions()))->view(new DefaultTheme()));

    $this->assertStringContainsString('Fruits', $view);
    $this->assertStringContainsString('Cherry (out of stock)', $view);
    $this->assertStringContainsString('──', $view);
  }

  public function testShowsHighlightedOptionDescription(): void {
    $field = new Select([
      new Option('apple', 'Apple', 'Crisp and sweet.'),
      new Option('banana', 'Banana', 'Rich in potassium.'),
    ], 'apple');

    $view = Ansi::strip($field->view(new DefaultTheme()));
    $this->assertStringContainsString('Crisp and sweet.', $view);
    $this->assertStringNotContainsString('Rich in potassium.', $view);

    $field->handle(Key::named(KeyName::Down));
    $view = Ansi::strip($field->view(new DefaultTheme()));
    $this->assertStringContainsString('Rich in potassium.', $view);
    $this->assertStringNotContainsString('Crisp and sweet.', $view);
  }

  public function testOmitsDescriptionWhenHighlightedOptionHasNone(): void {
    $field = new Select([
      new Option('apple', 'Apple', 'Crisp and sweet.'),
      new Option('banana', 'Banana'),
    ], 'banana');

    // The highlighted Banana has no description, and Apple's never leaks in.
    $this->assertSame("○ Apple\n● Banana", Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testMultipleShowsCursorOptionDescription(): void {
    $field = new Select([
      new Option('apple', 'Apple', 'Crisp and sweet.'),
      new Option('banana', 'Banana', 'Rich in potassium.'),
    ], [], TRUE);

    $this->assertStringContainsString('Crisp and sweet.', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testWrapsDescriptionToContentWidth(): void {
    $field = new Select([
      new Option('apple', 'Apple', 'Crisp and sweet and best eaten fresh from the tree.'),
    ], 'apple');

    $theme = new DefaultTheme(24);
    $lines = explode("\n", Ansi::strip($field->view($theme)));

    // The option row plus at least two wrapped description lines, each fitting.
    $this->assertGreaterThan(2, count($lines));
    foreach (array_slice($lines, 1) as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), mb_strlen($line));
    }
  }

  public function testOmitsDescriptionWhenPanelTooNarrow(): void {
    $field = new Select([new Option('apple', 'Apple', 'Crisp and sweet.')], 'apple');

    $this->assertStringNotContainsString('Crisp', Ansi::strip($field->view(new DefaultTheme(6))));
  }

  public function testNonSelectableRowDescriptionNeverShows(): void {
    // With no selectable option the cursor parks on the heading; its
    // description must not render as an option description.
    $field = new Select([new Option('', 'Fruit', 'group note', OptionType::Heading)]);

    $this->assertStringNotContainsString('group note', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testNoSelectableRowYieldsNoValue(): void {
    $field = new Select([new Option('', 'Group', '', OptionType::Heading)]);

    $field->handle(Key::named(KeyName::Enter));

    $this->assertFalse($field->isComplete());
    $this->assertSame('', $field->value());
  }

  public function testRejectsNonPositivePageSize(): void {
    $this->assertRejectsNonPositivePageSize(static fn(int $size): Select => new Select(['a' => 'A'], page_size: $size), 0);
  }

  public function testPagesLongOptionList(): void {
    $this->assertPagesAndFollowsCursor(static fn(int $size): Select => new Select(self::pagingOptions(), page_size: $size));
  }

  public function testHints(): void {
    $labels = array_map(static fn(Hint $hint): string => $hint->label, (new Select(['a' => 'A']))->hints());

    $this->assertSame(['move', 'accept', 'cancel'], $labels);
  }

  #[DataProvider('dataProviderHotkeyAcceptsItsOption')]
  public function testHotkeyAcceptsItsOption(string $char, string $expected): void {
    $field = new Select(['apple' => '[A]pple', 'banana' => '[B]anana', 'cherry' => 'Cherr[y]'], 'apple', hotkeys: TRUE);

    $field->handle(Key::char($char));

    $this->assertTrue($field->isComplete());
    $this->assertSame($expected, $field->value());
    $this->assertStringContainsString('[B]anana', Ansi::strip($field->view(new DefaultTheme())));
  }

  public static function dataProviderHotkeyAcceptsItsOption(): \Iterator {
    yield 'lowercase key' => ['b', 'banana'];
    yield 'uppercase key' => ['B', 'banana'];
    yield 'letter inside the label' => ['y', 'cherry'];
  }

  #[DataProvider('dataProviderHotkeyIsIgnored')]
  public function testHotkeyIsIgnored(bool $hotkeys, Key $key): void {
    $field = new Select(['apple' => '[A]pple', 'banana' => '[B]anana', 'cherry' => 'Cherry'], 'apple', hotkeys: $hotkeys);

    $field->handle($key);

    $this->assertFalse($field->isComplete());
    $this->assertSame('apple', $field->value());
  }

  public static function dataProviderHotkeyIsIgnored(): \Iterator {
    yield 'hotkeys off' => [FALSE, Key::char('b')];
    yield 'unclaimed letter' => [TRUE, Key::char('c')];
    yield 'named key' => [TRUE, Key::named(KeyName::Tab)];
  }

  public function testHotkeyOnDisabledOptionDoesNothing(): void {
    $field = new Select([new Option('apple', '[A]pple'), new Option('banana', '[B]anana', '', OptionType::Option, TRUE)], 'apple', hotkeys: TRUE);

    $field->handle(Key::char('b'));

    $this->assertFalse($field->isComplete());
    $this->assertSame('apple', $field->value());
  }

  public function testContestedHotkeyIsDropped(): void {
    // Rows from a loader arrive mid-session, so a contested key is dropped
    // for both rows rather than thrown.
    $field = new Select(['apple' => '[A]pple', 'apricot' => '[A]pricot', 'banana' => '[B]anana'], 'banana', hotkeys: TRUE);

    $field->handle(Key::char('a'));
    $this->assertFalse($field->isComplete());

    $field->handle(Key::char('b'));
    $this->assertSame('banana', $field->value());
  }

  public function testHotkeyYieldsToAnActionBinding(): void {
    // The vim select scope binds j to move-down, so "[J]ackfruit" does not
    // claim it.
    $field = (new Select(['apple' => '[A]pple', 'jackfruit' => '[J]ackfruit', 'kiwi' => 'Kiwi'], 'apple', hotkeys: TRUE))
      ->setKeys(KeyMapManager::create('vim')->forField(FieldType::Select));

    $field->handle(Key::char('j'));

    $this->assertFalse($field->isComplete());
    $this->assertSame('jackfruit', $field->value());
  }

  public function testMultipleHotkeyTogglesAndMovesTheCursor(): void {
    $field = new Select(['apple' => '[A]pple', 'banana' => '[B]anana', 'cherry' => '[C]herry'], [], TRUE, hotkeys: TRUE);

    $field->handle(Key::char('c'));
    $field->handle(Key::char('A'));
    $this->assertSame(['apple', 'cherry'], $field->value());
    $this->assertFalse($field->isComplete());

    // The cursor rests on Apple, so Space toggles it back off.
    $field->handle(Key::named(KeyName::Space));
    $this->assertSame(['cherry'], $field->value());

    $field->handle(Key::char('c'));
    $this->assertSame([], $field->value());
  }

  public function testMultipleHotkeyBypassesTheFilter(): void {
    $field = new Select(['apple' => '[A]pple', 'banana' => '[B]anana', 'cherry' => 'Cherry'], [], TRUE, hotkeys: TRUE);

    // An unclaimed character still filters.
    $field->handle(Key::char('h'));
    $this->assertSame('h', $field->filter());

    // Apple is filtered out, so its hotkey toggles it without moving the
    // cursor off Cherry and without reaching the filter.
    $field->handle(Key::char('a'));
    $this->assertSame('h', $field->filter());
    $this->assertSame(['apple'], $field->value());

    $field->handle(Key::named(KeyName::Space));
    $this->assertSame(['apple', 'cherry'], $field->value());
  }

  public function testMultipleHotkeyOnDisabledOptionIsConsumed(): void {
    $field = new Select([new Option('apple', '[A]pple'), new Option('banana', '[B]anana', '', OptionType::Option, TRUE)], [], TRUE, hotkeys: TRUE);

    $field->handle(Key::char('b'));

    $this->assertSame([], $field->value());
    $this->assertSame('', $field->filter());
  }

  public function testMultipleToggleAndAccept(): void {
    $field = new Select(['a' => 'Apple', 'b' => 'Banana', 'c' => 'Cherry'], [], TRUE);

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Space),
      Key::named(KeyName::Down),
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame(['a', 'b'], $value);
  }

  public function testMultipleDefaultSelected(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], ['b'], TRUE);

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame(['b'], $value);
  }

  public function testMultipleFilterNarrowsThenToggles(): void {
    $field = new Select(['apple' => 'Apple', 'apricot' => 'Apricot', 'banana' => 'Banana'], [], TRUE);

    $field->handle(Key::char('b'));
    $field->handle(Key::char('a'));
    $field->handle(Key::char('n'));
    $this->assertStringContainsString('Banana', $field->view(new DefaultTheme()));
    $this->assertStringNotContainsString('Apple', $field->view(new DefaultTheme()));

    $field->handle(Key::named(KeyName::Space));
    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame(['banana'], $value);
  }

  public function testMultipleFilterBackspaceRestoresList(): void {
    $field = new Select(['apple' => 'Apple', 'banana' => 'Banana'], [], TRUE);

    $field->handle(Key::char('b'));
    $this->assertStringNotContainsString('Apple', $field->view(new DefaultTheme()));

    $field->handle(Key::named(KeyName::Backspace));
    $this->assertStringContainsString('Apple', $field->view(new DefaultTheme()));
  }

  public function testMultipleSelectAllAndNone(): void {
    $field = new Select(['a' => 'A', 'b' => 'B', 'c' => 'C'], [], TRUE);

    $field->handle(Key::named(KeyName::Right));
    $this->assertSame(['a', 'b', 'c'], $field->value());

    $field->handle(Key::named(KeyName::Left));
    $this->assertSame([], $field->value());
  }

  public function testMultipleCancel(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], [], TRUE);

    FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Escape)));

    $this->assertTrue($field->isCancelled());
  }

  public function testMultipleUpMovesCursorBack(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], [], TRUE);

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Down),
      Key::named(KeyName::Up),
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame(['a'], $value);
  }

  public function testMultipleToggleOffDeselects(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], ['b'], TRUE);

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Down),
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame([], $value);
  }

  public function testMultipleToggleWithNoMatchesIsNoop(): void {
    $field = new Select(['a' => 'Apple'], [], TRUE);

    $field->handle(Key::char('z'));
    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame([], $value);
  }

  public function testMultipleHints(): void {
    $hints = array_map(static fn(Hint $hint): array => [$hint->label, $hint->actions], (new Select(['a' => 'A'], [], TRUE))->hints());

    $this->assertSame([
      ['select', [Action::Toggle]],
      ['move', [Action::MoveUp, Action::MoveDown]],
      ['select none or all', [Action::SelectNone, Action::SelectAll]],
      ['accept', [Action::Accept]],
      ['cancel', [Action::Cancel]],
    ], $hints);
  }

  public function testMultipleSpaceSkipsDisabledAndTogglesSelectable(): void {
    $field = new Select($this->mixedOptions(), [], TRUE);

    // Toggle Apple, skip the heading to Banana and toggle it, skip the
    // separator and the disabled Cherry to Date and toggle it.
    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Space),
      Key::named(KeyName::Down),
      Key::named(KeyName::Space),
      Key::named(KeyName::Down),
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame(['a', 'b', 'd'], $value);
  }

  public function testMultipleSelectAllSkipsDisabled(): void {
    $field = new Select($this->mixedOptions(), [], TRUE);

    $field->handle(Key::named(KeyName::Right));

    $this->assertSame(['a', 'b', 'd'], $field->value());
  }

  public function testMultipleDefaultExcludesDisabled(): void {
    $field = new Select($this->mixedOptions(), ['c', 'a'], TRUE);

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Enter)));

    $this->assertSame(['a'], $value);
  }

  public function testMultipleFilterDropsHeadingsAndSeparators(): void {
    $field = new Select($this->mixedOptions(), [], TRUE);

    $field->handle(Key::char('b'));
    $field->handle(Key::char('a'));
    $field->handle(Key::char('n'));
    $view = Ansi::strip($field->view(new DefaultTheme()));

    $this->assertStringContainsString('Banana', $view);
    $this->assertStringNotContainsString('Fruits', $view);
    $this->assertStringNotContainsString('Apple', $view);
    $this->assertStringNotContainsString('──', $view);
  }

  public function testMultipleDisabledMatchingFilterIsShownButNotToggleable(): void {
    $field = new Select($this->mixedOptions(), [], TRUE);

    $field->handle(Key::char('e'));
    $field->handle(Key::char('r'));
    $field->handle(Key::char('r'));
    $this->assertStringContainsString('Cherry (out of stock)', Ansi::strip($field->view(new DefaultTheme())));

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame([], $value);
  }

  public function testMultipleRendersHeadingSeparatorAndDisabled(): void {
    $view = Ansi::strip((new Select($this->mixedOptions(), [], TRUE))->view(new DefaultTheme()));

    $this->assertStringContainsString('Fruits', $view);
    $this->assertStringContainsString('Cherry (out of stock)', $view);
    $this->assertStringContainsString('──', $view);
  }

  public function testMultipleFilterStaysSubstringNotFuzzy(): void {
    $field = new Select(['banana' => 'Banana', 'apple' => 'Apple'], [], TRUE);

    // "bn" is a subsequence of "Banana" but not a substring, so the checkbox
    // list - which stays substring-only - narrows it away.
    $field->handle(Key::char('b'));
    $field->handle(Key::char('n'));

    $this->assertStringNotContainsString('Banana', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testMultipleRejectsNonPositivePageSize(): void {
    $this->assertRejectsNonPositivePageSize(static fn(int $size): Select => new Select(['a' => 'A'], [], TRUE, page_size: $size), -3);
  }

  public function testMultiplePagesLongOptionList(): void {
    $this->assertPagesAndFollowsCursor(static fn(int $size): Select => new Select(self::pagingOptions(), [], TRUE, page_size: $size));
  }

  public function testMultipleOffersTheCountOutsideItsBoundsRatherThanRefusingIt(): void {
    $field = new Select(['a' => 'A', 'b' => 'B', 'c' => 'C'], [], TRUE, selection_bounds: new SelectionBounds(2));

    // One selection is below the minimum of two, and is still offered: how many
    // are enough is measured where the answer is held.
    $field->handle(Key::named(KeyName::Space));
    $field->handle(Key::named(KeyName::Enter));

    $this->assertTrue($field->isComplete());
    $this->assertSame(['a'], $field->value());
    $this->assertNull($field->error());
  }

  public function testMultipleStatesItsBoundsUntilOneIsMissed(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], [], TRUE, selection_bounds: new SelectionBounds(NULL, 1));

    $this->assertStringContainsString('Select at most 1 item.', Ansi::strip($field->view(new DefaultTheme())));

    // The reason gives way to nothing else: it lands where the standing
    // statement of the same limit was, so the two never stack.
    $field->refused('Select at most 1 item.');
    $view = Ansi::strip($field->view(new DefaultTheme()));

    $this->assertSame(1, substr_count($view, 'Select at most 1 item.'));
  }

  public function testMultipleAcceptsWithinBounds(): void {
    $field = new Select(['a' => 'A', 'b' => 'B', 'c' => 'C'], [], TRUE, selection_bounds: new SelectionBounds(1, 2));

    $value = FieldRunner::run($field, ArrayKeyStream::of(
      Key::named(KeyName::Space),
      Key::named(KeyName::Enter),
    ));

    $this->assertSame(['a'], $value);
    $this->assertTrue($field->isComplete());
  }

  #[DataProvider('dataProviderSelectionBounds')]
  public function testSelectionBounds(?SelectionBounds $bounds): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], [], TRUE, selection_bounds: $bounds);

    $this->assertSame($bounds, $field->selectionBounds());
  }

  /**
   * Provides the bounds a multiple select may be declared with.
   *
   * @return \Iterator<string, array{\DrevOps\PhpTui\Block\SelectionBounds|null}>
   *   The bounds, or NULL for an unbounded selection.
   */
  public static function dataProviderSelectionBounds(): \Iterator {
    yield 'bounded' => [new SelectionBounds(1, 2)];
    yield 'unbounded' => [NULL];
  }

  public function testMultipleSelectionHintShownInView(): void {
    $field = new Select(['a' => 'A', 'b' => 'B'], [], TRUE, selection_bounds: new SelectionBounds(1, 2));
    $view = Ansi::strip($field->view(new DefaultTheme()));

    // The active limit is surfaced, capitalized, below the option list.
    $this->assertStringContainsString('Select between 1 and 2 items.', $view);
    $this->assertGreaterThan(strpos($view, 'B'), strpos($view, 'Select between 1 and 2 items.'));
  }

  public function testHighlightedDetailSitsAboveTheConstraint(): void {
    $field = new Select([
      new Option('a', 'A', 'Crisp and sweet, the everyday choice.'),
      new Option('b', 'B'),
    ], [], TRUE, selection_bounds: new SelectionBounds(1, 2));

    $view = Ansi::strip($field->view(new DefaultTheme()));

    // The detail changes as the highlight moves, so it belongs against the list
    // it follows rather than below a limit that never moves.
    $this->assertLessThan(strpos($view, 'Select between 1 and 2 items.'), strpos($view, 'Crisp and sweet, the everyday choice.'));
  }

  public function testMultipleSelectionHintReadsApartFromAnOptionDescription(): void {
    $theme = new DefaultTheme();
    $field = new Select([
      new Option('a', 'A', 'Crisp and sweet, the everyday choice.'),
      new Option('b', 'B'),
    ], [], TRUE, selection_bounds: new SelectionBounds(1, 2));

    $view = $field->view($theme);

    // The two lines sit next to each other, so drawn in one style the limit
    // the field is stating cannot be told from prose about the highlighted
    // option.
    $this->assertStringContainsString($this->styleOf($theme->fieldConstraint(...)) . 'Select between 1 and 2 items.', $view);
    $this->assertStringContainsString($this->styleOf($theme->fieldOptionDescription(...)) . 'Crisp and sweet, the everyday choice.', $view);
    $this->assertNotSame($this->styleOf($theme->fieldConstraint(...)), $this->styleOf($theme->fieldOptionDescription(...)));
  }

  /**
   * The escape sequence a theme style opens with.
   *
   * @param callable(string): string $style
   *   The style to sample.
   *
   * @return string
   *   The sequence preceding the styled text.
   */
  protected function styleOf(callable $style): string {
    $sample = $style('@');

    return substr($sample, 0, (int) strpos($sample, '@'));
  }

}
