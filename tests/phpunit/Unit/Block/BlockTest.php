<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\AbstractBlock;
use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Progress;
use DrevOps\PhpTui\Block\TableSpec;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Primitive\ProgressReporter;
use DrevOps\PhpTui\Screen\Assembler;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Traits\ResetsTranslatorTrait;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the blocks: each composes the theme's elements into its own output.
 */
#[CoversClass(AbstractBlock::class)]
#[CoversClass(Breadcrumb::class)]
#[CoversClass(Legend::class)]
#[CoversClass(Markup::class)]
#[CoversClass(Actions::class)]
#[CoversClass(Progress::class)]
#[Group('block')]
final class BlockTest extends TestCase {

  use ResetsTranslatorTrait;

  public function testBreadcrumbJoinsItsSegments(): void {
    $theme = $this->theme();

    $this->assertSame('Orchard › Delivery', (new Breadcrumb('Orchard', 'Delivery'))->render($theme));
  }

  public function testBreadcrumbOfOneSegmentDrawsNoSeparator(): void {
    $this->assertSame('Orchard', (new Breadcrumb('Orchard'))->render($this->theme()));
  }

  public function testBreadcrumbRedrawsItselfAsTheTrailChanges(): void {
    $breadcrumb = new Breadcrumb('Orchard');

    $this->assertSame('Orchard › Delivery', $breadcrumb->trail('Orchard', 'Delivery')->render($this->theme()));
  }

  public function testLegendReadsAsKeyThenWhatItDoes(): void {
    $legend = (new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('accept', Action::Activate), new Hint('cancel', Action::Quit));

    $this->assertSame('↵ to accept · Q to cancel', $legend->render($this->theme()));
  }

  public function testLegendWithNoKeysDrawsNothing(): void {
    $this->assertSame('', (new Legend())->render($this->theme()));
  }

  public function testLegendReadsItsKeysOutOfTheBindingsItAdvertises(): void {
    $keys = KeyMapManager::create()->navigation();
    $legend = (new Legend())->advertise($keys, new Hint('move', Action::MoveUp, Action::MoveDown), new Hint('select', Action::Activate));

    // The glyph comes from the live binding rather than from a second copy of
    // it, so a retuned key changes the line that advertises it.
    $this->assertSame('↑/↓ to move · ↵ to select', $legend->render($this->theme()));
  }

  public function testLegendDropsFragmentWhoseActionsNothingReaches(): void {
    $keys = KeyMapManager::create()->navigation();
    $legend = (new Legend())->advertise($keys, new Hint('grab', Action::Grab), new Hint('quit', Action::Quit));

    // Nothing in this scope grabs, so the fragment is dropped rather than drawn
    // as a label with no key in front of it.
    $this->assertSame('Q to quit', $legend->render($this->theme()));
  }

  public function testAdvertisingAgainReplacesWhatAppliedBefore(): void {
    $keys = KeyMapManager::create()->navigation();
    $legend = (new Legend())->advertise($keys, new Hint('move', Action::MoveUp));

    // A legend says what applies right now, so advertising a second set is what
    // it says from then on rather than a line that grows as focus moves.
    $this->assertSame('Q to quit', $legend->advertise($keys, new Hint('quit', Action::Quit))->render($this->theme()));

    $this->assertSame('', $legend->clear()->render($this->theme()));
  }

  public function testAdvertisedKeysAreDrawnInTheActiveLanguage(): void {
    Translator::shared(new Translator('uk'));

    // A fragment is translated where it is declared and the line around it
    // where it is drawn, so nothing English is left between the key and what
    // it does - Ukrainian joins the two without a preposition.
    $legend = (new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('move', Action::MoveUp));

    $this->assertSame('↑ рух', $legend->render($this->theme()));
  }

  public function testLegendOutOfRoomDropsWholeHintsFromTheEnd(): void {
    $legend = (new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('move', Action::MoveUp, Action::MoveDown), new Hint('accept', Action::Activate), new Hint('cancel', Action::Quit));
    $whole = $legend->render($this->theme());

    // A hint cut mid-word reads as a different word, so a narrow frame loses
    // its last hints whole - and the narrowest frame still shows the first.
    $short = $legend->render(new DefaultTheme(Ansi::width($whole) + 3, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));
    $tight = $legend->render(new DefaultTheme(12, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    $this->assertStringEndsWith('↵ to accept', $short);
    $this->assertSame('↑/↓ to move', $tight);
  }

  #[DataProvider('dataProviderLegendOutOfRoomDropsKeptHintsLast')]
  public function testLegendOutOfRoomDropsKeptHintsLast(int $width, string $expected): void {
    $legend = (new Legend())->advertise(
      KeyMapManager::create()->navigation(),
      new Hint('toggle', Key::char('t')),
      new Hint('tick all', Key::char('a')),
      (new Hint('continue', Key::char('c')))->keep(),
      (new Hint('quit', Action::Quit))->keep(),
    );

    $this->assertSame($expected, $legend->render(new DefaultTheme($width, ThemeOptions::create()->with(ThemeOption::Color, FALSE))));
  }

  /**
   * Provides frame widths and the legend line each one draws.
   *
   * @return iterable<string, array{int, string}>
   *   The width and the expected line.
   */
  public static function dataProviderLegendOutOfRoomDropsKeptHintsLast(): iterable {
    yield 'every hint fits' => [59, 'T to toggle · A to tick all · C to continue · Q to quit'];
    yield 'last hint not kept drops first' => [58, 'T to toggle · C to continue · Q to quit'];
    yield 'kept hints stay in declared order' => [43, 'T to toggle · C to continue · Q to quit'];
    yield 'every hint not kept drops before a kept one' => [42, 'C to continue · Q to quit'];
    yield 'only kept hints fit' => [29, 'C to continue · Q to quit'];
    yield 'last kept hint drops first' => [28, 'C to continue'];
    yield 'first kept hint stays at any width' => [5, 'C to continue'];
  }

  public function testMarkupDrawsItsBodyAndItsTitleWhenItHasOne(): void {
    $theme = $this->theme();

    $this->assertSame('Weighed at the bench.', (new Markup('note', 'Weighed at the bench.'))->render($theme));
    $this->assertSame("Yields\nTwelve crates.", (new Markup('yields', 'Twelve crates.', 'Yields'))->render($theme));
  }

  public function testMarkupKeepsTheLineBreaksItWasGiven(): void {
    $rendered = (new Markup('note', "First.\nSecond."))->render($this->theme());

    $this->assertSame(['First.', 'Second.'], explode("\n", $rendered));
  }

  public function testMarkupDeclaringEdgesStillDrawsOnlyItsOwnContent(): void {
    $markup = (new Markup('notice', 'Deliveries leave at dawn.', 'Notice'))->border();

    // A block never learns the space it was given, so it declares the edges and
    // draws its rows; whatever knows the rectangle puts the box around them.
    $this->assertTrue($markup->isBordered());
    $this->assertSame("Notice\nDeliveries leave at dawn.", $markup->render($this->theme()));
  }

  public function testMarkupAsTableAlignsTheRowsUnderTheirHeaders(): void {
    $markup = (new Markup('yields', 'Yields per crate'))->table(['Produce', 'Crates'], [['Apple', '12'], ['Carrot', '8']]);

    $this->assertSame(['Produce', 'Crates'], $markup->tableSpec()?->headers);

    $rendered = $markup->render($this->theme());

    $this->assertStringContainsString('Yields per crate', $rendered);
    $this->assertStringContainsString('│ Produce │ Crates │', $rendered);
    $this->assertStringContainsString('│ Apple   │ 12     │', $rendered);
    $this->assertStringContainsString('│ Carrot  │ 8      │', $rendered);
  }

  public function testMarkupWithNothingToSayDrawsNoCardAroundIt(): void {
    // A card with neither a title, a body nor a grid has nothing to frame, so
    // it draws nothing rather than an empty box.
    $this->assertSame('', (new Markup('spacer', ''))->border()->render($this->theme()));
  }

  public function testMarkupCarriesNoTableUntilItIsGivenOne(): void {
    $this->assertNotInstanceOf(TableSpec::class, (new Markup('yields', 'Yields per crate'))->tableSpec());
    $this->assertFalse((new Markup('yields', 'Yields per crate'))->isBordered());
  }

  public function testMarkupHandsBackTheContentItDraws(): void {
    $markup = new Markup('notice', 'Deliveries leave at dawn.', 'Notice');

    $this->assertSame('Notice', $markup->titleText());
    $this->assertSame('Deliveries leave at dawn.', $markup->bodyText());
    $this->assertSame('Weighed at the bench.', $markup->body('Weighed at the bench.')->bodyText());
  }

  public function testProgressHandsBackTheWorkItRuns(): void {
    $work = static function (ProgressReporter $reporter): void {
      $reporter->advance();
    };

    $this->assertNotInstanceOf(\Closure::class, (new Progress('packing', 'Packing crates'))->workload());
    $this->assertSame($work, (new Progress('packing', 'Packing crates'))->work($work)->workload());
  }

  public function testProgressTrailsTheIndicatorWithWhatTheWorkIsDoing(): void {
    $bar = (new Progress('packing', 'Packing crates'))->steps(10)->advance(4, 'Apples');
    $spinner = (new Progress('fetching', 'Fetching the price list'))->label('Orchards');

    $this->assertSame('  Packing crates [████░░░░░░] 4/10 Apples', $bar->render($this->theme()));
    $this->assertSame('  ⠋ Fetching the price list Orchards', $spinner->render($this->theme()));
  }

  #[DataProvider('dataProviderDeclaredTextIsDrawnInTheActiveLanguage')]
  public function testDeclaredTextIsDrawnInTheActiveLanguage(\Closure $make, string $source, string $translated): void {
    $block = $make();
    $this->assertInstanceOf(AbstractBlock::class, $block);

    $this->assertSame($source, $block->render($this->theme()));

    // The block keeps its source text, so it follows a language set after it
    // was declared and returns to the source when the language is cleared.
    Translator::shared(new Translator('es', [
      [
        'es' => [
          'Yields per crate' => "Cosecha\npor caja",
          'Packing crates' => 'Llenando cajas',
          'Apples' => 'Manzanas',
        ],
      ],
    ]));
    $this->assertSame($translated, $block->render($this->theme()));

    Translator::shared(NULL);
    $this->assertSame($source, $block->render($this->theme()));
  }

  /**
   * Provides blocks and what each one draws without and with a translation.
   *
   * @return \Iterator<string, array{\Closure, string, string}>
   *   The block factory, the source drawing and the translated drawing.
   */
  public static function dataProviderDeclaredTextIsDrawnInTheActiveLanguage(): \Iterator {
    $grid = "\n  \n  ╭───────┬────╮\n  │ Apple │ 12 │\n  ╰───────┴────╯";

    yield 'table body' => [
      static fn(): Markup => (new Markup('yields', 'Yields per crate'))->table([], [['Apple', '12']]),
      '  Yields per crate' . $grid,
      "  Cosecha\n  por caja" . $grid,
    ];
    yield 'table body with no translation' => [
      static fn(): Markup => (new Markup('yields', 'Yields per row'))->table([], [['Apple', '12']]),
      '  Yields per row' . $grid,
      '  Yields per row' . $grid,
    ];
    yield 'progress bar' => [
      static fn(): Progress => (new Progress('packing', 'Packing crates'))->steps(10)->label('Apples'),
      '  Packing crates [░░░░░░░░░░] 0/10 Apples',
      '  Llenando cajas [░░░░░░░░░░] 0/10 Manzanas',
    ];
    yield 'progress spinner' => [
      static fn(): Progress => (new Progress('packing', 'Packing crates'))->label('Apples'),
      '  ⠋ Packing crates Apples',
      '  ⠋ Llenando cajas Manzanas',
    ];
    yield 'progress label reported by the work' => [
      static function (): Progress {
        $progress = (new Progress('packing', 'Packing crates'))->steps(1)->work(static function (ProgressReporter $reporter): void {
          $reporter->advance('Apples');
        });
        $progress->activate();

        return $progress;
      },
      '  Packing crates [██████████] 1/1 Apples',
      '  Llenando cajas [██████████] 1/1 Manzanas',
    ];
    yield 'progress texts with no translation' => [
      static fn(): Progress => (new Progress('sorting', 'Sorting crates'))->label('Manzanas'),
      '  ⠋ Sorting crates Manzanas',
      '  ⠋ Sorting crates Manzanas',
    ];
  }

  public function testActionsFrameEveryLabelAndMarkTheRowThatHasTheCursor(): void {
    $actions = (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');
    $theme = new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::None));

    // The buttons are a row the cursor lands on like any other, so they say so
    // the way any other does - and a row nobody is on marks no button as the
    // one that would be pressed, because pressing is not a key away from there.
    $this->assertSame('  [ Submit ]  [ Cancel ]', $actions->render($theme));

    $actions->focus();

    $this->assertSame('❯ [ Submit ]  [ Cancel ]', $actions->render($theme));
  }

  public function testActionsDeclareRulesAboveAndBelowRatherThanFullEdges(): void {
    $actions = (new Assembler())->actions();

    // The buttons are an ordinary block declaring two of the four sides, so a
    // rule above and below is the same statement as a box with sides left off.
    $this->assertTrue($actions->isBordered());
    $this->assertSame(BorderSide::TOP | BorderSide::BOTTOM, $actions->borderSides());
    $this->assertFalse(BorderSide::draws($actions->borderSides(), BorderSide::LEFT));
  }

  public function testActionsTakeAnyLabelsTheFormDeclares(): void {
    $actions = (new Actions())->action('save', 'Save draft')->action('submit', 'Submit');

    $this->assertSame(['save', 'submit'], $actions->names());
  }

  public function testProgressDrawsBarWhenTheWorkReportsTotal(): void {
    $progress = (new Progress('packing', 'Packing crates'))->steps(10)->advance(4);

    $this->assertSame('  Packing crates [████░░░░░░] 4/10', $progress->render($this->theme()));
  }

  public function testProgressDrawsSpinnerWhenTheLengthIsUnknown(): void {
    $progress = new Progress('fetching', 'Fetching the price list');

    $this->assertSame('  ⠋ Fetching the price list', $progress->render($this->theme()));
  }

  public function testProgressMarksTheRowThatHasTheCursor(): void {
    $progress = (new Progress('packing', 'Packing crates'))->steps(10)->advance(4);
    $progress->focus();

    // Starting the work is one key press away from the row, so the row says
    // when the reader is standing on it - as every other row that acts does.
    $this->assertSame('❯ Packing crates [████░░░░░░] 4/10', $progress->render($this->theme()));
  }

  public function testProgressAdvancesNoFurtherThanItsTotal(): void {
    $progress = (new Progress('packing', 'Packing'))->steps(3)->advance(9);

    $this->assertSame('  Packing [██████████] 3/3', $progress->render($this->theme()));
  }

  #[DataProvider('dataProviderEveryBlockRefusesThemeThatCannotDrawIt')]
  public function testEveryBlockRefusesThemeThatCannotDrawIt(\Closure $make, string $says): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($says);

    // A theme is only required to be a ThemeInterface; the elements a block
    // needs are declared separately, so one that declares none cannot draw it -
    // and the failure names both rather than leaving a blank line.
    $make()->render($this->createStub(ThemeInterface::class));
  }

  public static function dataProviderEveryBlockRefusesThemeThatCannotDrawIt(): \Iterator {
    yield 'breadcrumb' => [static fn(): Breadcrumb => new Breadcrumb('Orchard'), 'cannot draw a breadcrumb'];
    yield 'legend' => [static fn(): Legend => (new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('accept', Action::Activate)), 'cannot draw a legend'];
    yield 'markup' => [static fn(): Markup => new Markup('intro', 'Pick the produce.'), 'cannot draw a markup block'];
    yield 'actions' => [static fn(): Actions => (new Actions())->action('submit', 'Submit'), 'cannot draw an actions block'];
    yield 'progress' => [static fn(): Progress => new Progress('packing', 'Packing'), 'cannot draw a progress block'];
    yield 'panel' => [static fn(): Panel => new Panel('main', 'Delivery'), 'cannot draw a panel'];
    yield 'field' => [static fn(): Field => new Field('courier', 'Courier'), 'cannot draw a field'];
  }

  /**
   * A theme with colour off, so the assertions read as plain strings.
   */
  protected function theme(): DefaultTheme {
    return new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE));
  }

}
