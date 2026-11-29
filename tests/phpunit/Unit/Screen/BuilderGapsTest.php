<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Progress;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Screen\Assembler;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\TwoColumnLayout;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the declarations and guards the main paths never reach.
 */
#[CoversClass(Actions::class)]
#[CoversClass(Assembler::class)]
#[CoversClass(Legend::class)]
#[CoversClass(Markup::class)]
#[CoversClass(Panel::class)]
#[CoversClass(PanelBuilder::class)]
#[CoversClass(Progress::class)]
#[Group('screen')]
final class BuilderGapsTest extends TestCase {

  public function testTheFirstActionDeclaredIsSelectedUntilAnotherIsGiven(): void {
    // Drawn with colour and with the cursor on the row, since which button
    // would be pressed is a question about the row that has it, and the answer
    // is carried by style alone. Unboxed, so the row under test is the whole
    // of what the block draws.
    $theme = new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Border, Border::None));
    $actions = (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');
    $actions->focus();

    $first = $actions->render($theme);
    $second = $actions->select('cancel')->render($theme);

    $this->assertNotSame($first, $second);
    $this->assertSame('❯ [ Submit ]  [ Cancel ]', Ansi::strip($second));
    $this->assertStringContainsString($theme->actionSelected('Cancel'), $second);
  }

  public function testButtonsNobodyIsOnMarkNoneOfThemselves(): void {
    $theme = new DefaultTheme(80);
    $actions = (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');

    // Off the row there is no button a key press would reach, so none of them
    // is drawn as the one it would reach.
    $this->assertStringNotContainsString($theme->actionSelected('Submit'), $actions->render($theme));
    $this->assertStringContainsString($theme->actionButton('Submit'), $actions->render($theme));
  }

  public function testSelectingAnActionThatWasNeverDeclaredSaysWhichExist(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Actions has no row with key "save" to select. Its rows: submit, cancel.');

    (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel')->select('save');
  }

  public function testSelectingNoActionClearsTheSelection(): void {
    $actions = (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');

    $this->assertSame('submit', $actions->selected());
    $this->assertNull($actions->select(NULL)->selected());
    $this->assertFalse($actions->activate());
  }

  #[DataProvider('dataProviderMovingAlongTheActionsStopsAtTheEnds')]
  public function testMovingAlongTheActionsStopsAtTheEnds(?string $from, int $delta, string $expected): void {
    $actions = (new Actions())->action('submit', 'Submit')->action('draft', 'Draft')->action('cancel', 'Cancel')->select($from);

    $this->assertSame($expected, $actions->move($delta)->selected());
  }

  public static function dataProviderMovingAlongTheActionsStopsAtTheEnds(): \Iterator {
    yield 'right steps on' => ['submit', 1, 'draft'];
    yield 'left stops at the first' => ['submit', -1, 'submit'];
    yield 'right stops at the last' => ['cancel', 1, 'cancel'];
    yield 'a long move stops at the last' => ['submit', 5, 'cancel'];
    yield 'nothing selected lands on the first' => [NULL, 1, 'submit'];
  }

  public function testActionsWithholdTheEndOfTheFormAndSayWhy(): void {
    $actions = new Actions();

    $this->assertNull($actions->refusal());
    $this->assertSame('Basket contents is required.', $actions->refuse('Basket contents is required.')->refusal());
    $this->assertNull($actions->refuse(NULL)->refusal());
  }

  public function testWithheldSubmitIsSaidOnTheRowAboveTheButtons(): void {
    $actions = (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');

    // The reason belongs to the buttons it withholds, so it is drawn against
    // them rather than left to whatever else the region holds - and it goes
    // the moment they are allowed through again. Unboxed, so the rows under
    // test are the whole of what the block draws.
    $theme = new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::None));

    $this->assertSame("  Basket contents is required.\n  [ Submit ]  [ Cancel ]", $actions->refuse('Basket contents is required.')->render($theme));
    $this->assertSame('  [ Submit ]  [ Cancel ]', $actions->refuse(NULL)->render($theme));
  }

  public function testLegendForgetsWhatNoLongerApplies(): void {
    $legend = (new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('accept', Action::Activate));

    $this->assertSame('', $legend->clear()->render($this->theme()));
  }

  public function testEveryBlockThatCarriesAnIdSaysWhatItIs(): void {
    $this->assertSame('intro', (new Markup('intro', 'Pick the produce.'))->id());
    $this->assertSame('packing', (new Progress('packing', 'Packing'))->id());
  }

  public function testWorkWithNoStepsCannotReportProgress(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Progress row "packing" declares 0 steps; a determinate bar needs at least one step (omit steps() for a spinner).');

    (new Progress('packing', 'Packing'))->steps(0);
  }

  public function testLeavingPanelMakesItDrawAsRowAgain(): void {
    $panel = (new Panel('advanced', 'Advanced'))->layout(new TwoColumnLayout())->enter();

    $this->assertSame('  Advanced ›', $panel->leave()->render($this->theme()));
  }

  public function testPanelReadsWhereItsOwnRowsGoOffItsLayout(): void {
    // The same question a screen asks its layout, asked of a panel's own: this
    // one names no content region, so its rows go in the one it declared
    // first rather than being lost.
    $this->assertSame('content', (new Panel('main', 'Delivery'))->layout(new PanelLayout())->place()->name());
    $this->assertSame('left', (new Panel('main', 'Delivery'))->layout(new TwoColumnLayout())->place()->name());
  }

  public function testBuilderPlacesBlocksInWhicheverRegionWasNamed(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->layout(LayoutName::TwoColumn);
      $p->in(RegionName::Left)->text('Courier', 'courier');
      $p->in(RegionName::Right)->markup('Weighed at the bench.', id: 'note');
    });

    $this->assertCount(1, $panel->in(RegionName::Left)->blocks());
    $this->assertCount(1, $panel->in(RegionName::Right)->blocks());
  }

  public function testNamingRegionTheLayoutNeverDeclaredIsCaughtWhereItIsWritten(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown region "sidebar".');

    (new PanelBuilder('main', 'Delivery'))->layout(LayoutName::TwoColumn)->in(OrchardRegion::Sidebar);
  }

  public function testBuilderTakesBlockItWasHandedReadyMade(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->add(new Markup('intro', 'Pick the produce.'));
    });

    $this->assertCount(1, $panel->in(RegionName::Content)->blocks());
  }

  public function testFieldDeclaresEveryCapabilityItClaimsThroughItsBuilder(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->text('Organic only?', 'organic')->default('yes');
      $p->select('Basket contents', 'basket')
        ->option('apple', 'Apple')
        ->default('apple')
        ->required()
        ->validate(static fn(mixed $value): ?string => $value === 'apple' ? NULL : 'Pick apple.')
        ->when(Condition::eq('organic', 'yes'))
        ->help('Every crate is weighed at the packing bench.');
    });

    $this->assertSame(['organic' => 'yes', 'basket' => 'apple'], (new Collector())->collect($panel));
  }

  public function testColumnsLayoutTrimsWhenItsFixedRegionsCannotAllFit(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Columns);

        $this->region(OrchardRegion::Sidebar)->fixed(24);
        $this->region(OrchardRegion::Main)->fixed(20);
      }

    };

    // Twelve columns cannot hold a sidebar of twenty-four and a main of any
    // width: the fixed region is cut back rather than the sizes overrunning.
    $sizes = $layout->arrange(12);

    $this->assertSame(12, array_sum($sizes));
    $this->assertSame(['sidebar' => 12, 'main' => 0], $sizes);
  }

  public function testLayoutOfFixedRegionsAloneNeedsNoRemainderDivided(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);

        $this->region(OrchardRegion::Top)->fixed(2);
        $this->region(OrchardRegion::Bottom)->fixed(3);
      }

    };

    $this->assertSame(['top' => 2, 'bottom' => 3], $layout->arrange(40));
  }

  public function testMarkupBlockDrawsItsTitleAboveItsBody(): void {
    $this->assertSame("Yields\nTwelve crates.", (new Markup('yields', 'Twelve crates.', 'Yields'))->render($this->theme()));
  }

  public function testSpinningWorkAdvancesItsFrameRatherThanCount(): void {
    $progress = new Progress('fetching', 'Fetching');

    $first = $progress->render($this->theme());
    $second = $progress->advance()->render($this->theme());

    $this->assertNotSame($first, $second);
  }

  public function testTheAssemblerOffersTheButtonsThatEndForm(): void {
    $this->assertSame(['submit', 'cancel'], (new Assembler())->actions()->names());
  }

  /**
   * A theme with colour off, so the assertions read as plain strings.
   */
  protected function theme(): DefaultTheme {
    return new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE));
  }

  /**
   * Declare a panel and hand back the block it declared.
   *
   * @param \Closure $declare
   *   The declaration, given the panel builder.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The panel block.
   */
  protected function panel(\Closure $declare): Panel {
    $builder = new PanelBuilder('main', 'Delivery');
    $declare($builder);
    $builder->seal();

    return $builder->block();
  }

}
