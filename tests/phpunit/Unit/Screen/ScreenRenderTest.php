<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\DefaultLayout;
use DrevOps\PhpTui\Screen\Layout\GridLayout;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\TwoColumnLayout;
use DrevOps\PhpTui\Screen\Screen;
use DrevOps\PhpTui\Screen\ScreenRenderer;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests drawing: the layout sizes, the region flows, the block renders.
 */
#[CoversClass(ScreenRenderer::class)]
#[Group('screen')]
final class ScreenRenderTest extends TestCase {

  public function testEachRegionDrawsItsBlocksInOrder(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Breadcrumb('Orchard', 'Delivery'));
    $screen->in(RegionName::Content)->add(new Markup('intro', 'Pick the produce.'));
    $screen->in(RegionName::Footer)->add((new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('accept', Action::Activate)));

    $lines = $this->render($screen, 40, 6);

    $this->assertSame('Orchard › Delivery', $lines[0]);
    $this->assertSame('Pick the produce.', $lines[1]);
    $this->assertSame('↵ to accept', $lines[5]);
  }

  public function testRegionIsGivenExactlyTheRowsItsLayoutAllowed(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add(new Markup('long', implode("\n", array_fill(0, 20, 'row'))));

    // A header and footer of one row each leave four for the content.
    $lines = $this->render($screen, 40, 6);

    $this->assertCount(6, $lines);
    // The last of those four carries the mark saying there is more below it.
    $this->assertSame(['', 'row', 'row', 'row', 'row                                    ▼', ''], $lines);
  }

  public function testPinnedRegionClipsWhereScrollingOneWouldNot(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Markup('over', "one\ntwo\nthree"));

    $lines = $this->render($screen, 40, 6);

    // The header is one row, so only the first line of three survives.
    $this->assertSame('one', $lines[0]);
    $this->assertSame('', $lines[1]);
  }

  public function testScrollingRegionShowsLaterWindowOnceScrolled(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add(new Markup('rows', "one\ntwo\nthree\nfour\nfive\nsix"));

    $screen->in(RegionName::Content)->scrollTo(2);
    $lines = $this->render($screen, 40, 6);

    // Four rows of content, starting two in, with the first marked because two
    // rows are now out of sight above it.
    $this->assertSame(['', 'three                                  ▲', 'four', 'five', 'six', ''], $lines);
  }

  public function testPinnedRegionCannotBeScrolled(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Region "header" does not scroll, so it cannot be scrolled to row 2.');

    (new DefaultLayout())->in(RegionName::Header)->scrollTo(2);
  }

  public function testScrollingStopsAtTheLastRowRatherThanRunningPastIt(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add(new Markup('rows', "one\ntwo\nthree\nfour\nfive\nsix"));

    $screen->in(RegionName::Content)->scrollTo(99);

    // Six rows into four leaves two: the window stops there rather than
    // scrolling the content off the top of itself.
    $this->assertSame(['', 'three                                  ▲', 'four', 'five', 'six', ''], $this->render($screen, 40, 6));
  }

  public function testMarkedRowKeepsTheStylingOfTheRowItWasCutFrom(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)
      ->add((new Field('courier', 'Courier'))->default('Valley Runs of the Long Green Valley'))
      ->add((new Field('weight', 'Weight'))->default('1200'));

    $theme = new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark)->with(ThemeOption::Spacing, Spacing::Normal));
    $marked = explode("\n", (new ScreenRenderer($theme))->render($screen, 40, 3))[1];

    // The mark sits at the region's edge, so a row already filling the width is
    // cut to make room for it, ending in the ellipsis, and keeps its colour.
    $this->assertStringContainsString("\033[32mValley Runs of the Long Gre\033[90m…\033[0m", $marked);
    $this->assertStringEndsWith('▼', Ansi::strip($marked));
    $this->assertSame(40, Ansi::width($marked));
  }

  public function testPinnedRegionSaysNothingAboutWhatItClipped(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Markup('over', "one\ntwo\nthree"));

    // Only a region you can move through says there is more, because there is
    // no way to reach what a pinned one dropped.
    $this->assertSame('one', $this->render($screen, 40, 6)[0]);
  }

  public function testFramedScreenIsBoxedAndDrawsItsRegionsInside(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Breadcrumb('Orchard', 'Delivery'));
    $screen->in(RegionName::Content)->add(new Markup('intro', 'Pick the produce.'));

    $lines = $this->render($screen, 24, 6, Border::Rounded);

    $this->assertCount(6, $lines);
    $this->assertSame('╭──────────────────────╮', $lines[0]);
    $this->assertSame('│ Orchard › Delivery   │', $lines[1]);
    $this->assertSame('│ Pick the produce.    │', $lines[2]);
    $this->assertSame('╰──────────────────────╯', $lines[5]);
  }

  public function testRenderKeepsTheLinesEachScreenRegionDrewInsideTheFrame(): void {
    $inner = (new Panel('main', 'Delivery'))->layout(new TwoColumnLayout())->enter();
    $inner->in(RegionName::Left)->add(new Markup('l', 'left'));
    $inner->in(RegionName::Right)->add(new Markup('r', 'right'));

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Breadcrumb('Orchard'));
    $screen->in(RegionName::Content)->add($inner);

    $renderer = new ScreenRenderer(new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::Rounded)), Border::Rounded);
    $renderer->render($screen, 24, 5);
    $regions = $renderer->regions();

    // Only the screen's own regions are kept, not those of the panel's layout,
    // and each is drawn to the columns inside the frame and its gutter.
    $this->assertSame(['header', 'content', 'footer'], array_keys($regions));
    $this->assertSame('Orchard', rtrim($regions['header'][0]));
    $this->assertSame(20, Ansi::width($regions['header'][0]));
    $this->assertSame('left      right', rtrim($regions['content'][0]));

    // Each render starts the record again.
    $renderer->render((new Screen())->layout(new PanelLayout()), 24, 5);

    $this->assertArrayNotHasKey('header', $renderer->regions());
  }

  public function testFrameFallsBackToTheGlyphsThatNeedNoUnicode(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add(new Markup('intro', 'Pick the produce.'));

    $theme = new DefaultTheme(20, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, FALSE));
    $lines = explode("\n", (new ScreenRenderer($theme, Border::Rounded))->render($screen, 20, 5));

    $this->assertSame('+------------------+', $lines[0]);
    $this->assertSame('| Pick the prod... |', $lines[2]);
  }

  public function testThemeThatCannotDrawTheChromeSaysSo(): void {
    // The frame belongs to no block, so the theme is asked for it directly -
    // and a theme that declares none of it cannot draw one.
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('cannot draw a border');

    (new ScreenRenderer($this->createStub(ThemeInterface::class), Border::Line))->render((new Screen())->layout(new DefaultLayout()), 20, 5);
  }

  public function testBlocksInOneRegionStackDownItByDefault(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)
      ->add(new Markup('first', 'First.'))
      ->add(new Markup('second', 'Second.'));

    $lines = $this->render($screen, 40, 6);

    // One under the other, in the order they were added, with the air the
    // default spacing asks for between them.
    $this->assertSame('First.', $lines[1]);
    $this->assertSame('', $lines[2]);
    $this->assertSame('Second.', $lines[3]);
  }

  public function testBlocksStackAgainstEachOtherWhereTheThemeAsksForNoAir(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)
      ->add(new Markup('first', 'First.'))
      ->add(new Markup('second', 'Second.'));

    $theme = new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Spacing, Spacing::Normal));
    $lines = array_map(rtrim(...), explode("\n", (new ScreenRenderer($theme))->render($screen, 40, 6)));

    $this->assertSame('First.', $lines[1]);
    $this->assertSame('Second.', $lines[2]);
  }

  public function testBlockWithNothingToSayCostsNoRowAtAll(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)
      ->add(new Markup('first', 'First.'))
      ->add(new Markup('silent', ''))
      ->add(new Markup('second', 'Second.'));

    $lines = $this->render($screen, 40, 6);

    // The silent block is not there at all, so the air between the two that
    // did draw is the one blank row the spacing asks for rather than three.
    $this->assertSame(['', 'First.', '', 'Second.', '', ''], $lines);
  }

  public function testBlocksRunAcrossRegionThatFlowsThatWay(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Header)->flow(Axis::Columns);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Header)
      ->add(new Breadcrumb('Orchard'))
      ->add(new Markup('clock', '09:14'));

    $lines = $this->render($screen, 40, 6);

    // Side by side, without nesting a layout to do it.
    $this->assertSame('Orchard 09:14', $lines[0]);
  }

  public function testColumnsDrawSideBySideOnTheSameRows(): void {
    $screen = (new Screen())->layout(new TwoColumnLayout());
    $screen->in(RegionName::Left)->add(new Markup('l', "left one\nleft two"));
    $screen->in(RegionName::Right)->add(new Markup('r', 'right one'));

    $lines = $this->render($screen, 24, 2);

    $this->assertSame('left one    right one', rtrim($lines[0]));
    $this->assertSame('left two', rtrim($lines[1]));
  }

  public function testAnEnteredPanelDrawsItsOwnLayoutIntoTheRegion(): void {
    $inner = (new Panel('main', 'Delivery'))->layout(new TwoColumnLayout())->enter();
    $inner->in(RegionName::Left)->add(new Markup('l', 'left'));
    $inner->in(RegionName::Right)->add(new Markup('r', 'right'));

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($inner);

    $lines = $this->render($screen, 20, 4);

    // The panel is where the second layout starts, which is where depth comes
    // from rather than a fifth level.
    $this->assertSame('left      right', $lines[1]);
  }

  public function testEnteredPanelTakesWhatTheBlocksBesideItLeave(): void {
    $inner = (new Panel('main', 'Delivery'))->layout(new PanelLayout())->enter();
    $inner->in(RegionName::Content)->add(new Markup('l', "one\ntwo"));

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add(new Markup('over', 'above'))->add($inner)->add(new Markup('under', 'below'));
    $screen->in(RegionName::Content)->tail(new Markup('version', 'v1.2.3'));

    $lines = $this->render($screen, 20, 9);

    // The panel takes the rows its own layout comes to and no more, so what
    // was placed after it follows its last row rather than the region's - and
    // what packs from the end still packs from the end.
    $this->assertSame(['', 'above', '', 'one', 'two', '', 'below', 'v1.2.3', ''], array_map(rtrim(...), $lines));
  }

  public function testEnteredPanelTakesTheRegionWholeOnceYouGoDeeper(): void {
    $deeper = (new Panel('advanced', 'Advanced'))->layout(new PanelLayout())->enter();
    $deeper->in(RegionName::Content)->add(new Markup('c', 'certifier'));

    $inner = (new Panel('main', 'Delivery'))->layout(new PanelLayout())->enter();
    $inner->in(RegionName::Content)->add(new Markup('l', 'courier'))->add($deeper);

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($inner)->add(new Markup('under', 'below'));

    $lines = $this->render($screen, 20, 6);

    // Going deeper replaces the view: the rows beside the panel go with it,
    // wherever they were placed.
    $this->assertSame(['', 'certifier', '', '', '', ''], array_map(rtrim(...), $lines));
  }

  public function testNestedPanelDrawsRowYouSelect(): void {
    $child = (new Panel('advanced', 'Advanced'))->layout(new DefaultLayout());

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($child);

    $this->assertSame('  Advanced ›', $this->render($screen, 20, 4)[1]);
  }

  public function testGridIsMeasuredTheWayItIsDrawn(): void {
    $grid = new GridLayout(2, 1);
    $hub = (new Panel('hub', 'Hub'))->layout($grid)->enter();
    $grid->in($grid->leading())->add(new Markup('intro', 'Pick the produce.'));

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($hub);

    $placed = 0;

    foreach (['fruit' => 'Fruit', 'veg' => 'Vegetables', 'dairy' => 'Dairy'] as $id => $title) {
      $window = (new Panel($id, $title))->layout(new DefaultLayout());
      $window->in(RegionName::Content)->add(new Markup($id . '-note', "one\ntwo"));
      $grid->named($grid->windows()[$placed])->add($window);
      $placed++;
    }

    $renderer = new ScreenRenderer(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    // Every region is measured on its own, and the arrangement is what adds
    // them up: the row above, then two windows sharing three rows, then the
    // window below sharing none - so two windows side by side cost the rows of
    // one rather than of both. Every line but the last carries the row telling
    // it from the next.
    $sizes = $renderer->sizes($grid, 40);
    $this->assertSame(1, $renderer->extent($grid, 'above')[0]);
    $this->assertSame(3, $renderer->extent($grid, 'window-1')[0]);
    $this->assertSame(['above' => 2, 'window-1' => 4, 'window-2' => 4, 'window-3' => 3, 'below' => 0], $sizes);

    // The arrangement is measured as one surface too, which is what it is
    // moved against when it outruns its space.
    $this->assertSame([9, 6], $renderer->reach($grid, $grid->window(3)->blocks()[0]));

    // What was counted is what is drawn: the windows come to exactly those
    // rows, so a surface moved against them shows what it says it does.
    $drawn = $this->render($screen, 40, 11);
    $this->assertSame('  Dairy ›', $drawn[7]);
    $this->assertSame('two', $drawn[9]);
  }

  public function testBlockPackedFromTheEndSitsAgainstTheFarEdgeOfTheFlow(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Footer)->flow(Axis::Columns);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Footer)->add((new Legend())->advertise(KeyMapManager::create()->navigation(), new Hint('accept', Action::Activate)))->tail(new Markup('version', 'v1.2.3'));

    // A footer flows its key hints from one end and a version string from the
    // other, without a second arrangement to put them there.
    $this->assertSame('↵ to accept                       v1.2.3', $this->render($screen, 40, 6)[5]);
  }

  public function testBlockPackedFromTheEndSitsOnTheLastRowWhereTheFlowRunsDown(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);

        $this->region(RegionName::Content);
      }

    };

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('intro', 'Pick the produce.'))->tail(new Markup('version', 'v1.2.3'));

    // The same statement with the axis turned: the end of a flow running down
    // a region is its last row.
    $this->assertSame(['Pick the produce.', '', '', '', '', 'v1.2.3'], $this->render($screen, 40, 6));
  }

  public function testWindowPackedFromTheEndIsDrawnTheWayItWasMeasured(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);

        $this->region(RegionName::Content)->content()->previews();
      }

    };

    $window = (new Panel('fruit', 'Fruit'))->layout(new DefaultLayout());
    $window->in(RegionName::Content)->add(new Markup('note', "apples\npears"));

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->tail($window);

    $renderer = new ScreenRenderer(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    // A window shows what is behind it whichever end of the flow it was packed
    // from, so the rows it is counted at are the rows it draws.
    $this->assertSame(3, $renderer->extent($layout, 'content')[0]);
    $this->assertSame(['  Fruit ›', 'apples', 'pears'], $this->render($screen, 40, 3));
  }

  public function testLineIsAsDeepAsTheDeepestRegionDrawnOnIt(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);

        $this->region(RegionName::Left)->content();
        $this->region(RegionName::Right)->content();
      }

      #[\Override]
      public function lines(): array {
        return [['left', 'right']];
      }

      #[\Override]
      public function arrange(int $available, array $measured = []): array {
        return ['left' => 1, 'right' => 3];
      }

      #[\Override]
      public function share(int $available, int $count, ChromeElementsInterface $chrome): int {
        return intdiv($available, max(1, $count));
      }

    };

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('one', 'pears'));
    $screen->in(RegionName::Right)->add(new Markup('two', "apples\ncherries\nplums"));

    // An arrangement of a consumer's own can give the regions of a line sizes
    // of their own, and the line has to reach the deepest of them rather than
    // however deep whichever of them is named first happens to be.
    $this->assertSame(['pears                 apples', '                      cherries', '                      plums'], $this->render($screen, 40, 3));
  }

  public function testWhereTheTwoEndsMeetTheHeadKeepsItsSpaceAndTheTailIsCut(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Header)->flow(Axis::Columns);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Header)->add(new Markup('trail', 'Orchard › Delivery › Certification'))->tail(new Markup('version', 'v1.2.3'));
    $screen->in(RegionName::Footer)->add(new Markup('legend', 'Legend'))->tail(new Markup('build', 'built today'));

    $lines = $this->render($screen, 40, 6);

    // Whichever axis they meet on, what packs from the start keeps every cell
    // it drew and what packs from the end loses what will not fit: across the
    // header the version string is cut, and down a one-row footer there is no
    // row left for what was packed at its end.
    $this->assertSame('Orchard › Delivery › Certification v1.2.', $lines[0]);
    $this->assertSame('Legend', $lines[5]);
  }

  public function testUnboxedFrameSetsTheButtonsApartWithNothing(): void {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($this->actions());

    // A frame with no box has no line to lend them, so the buttons cost the one
    // row they draw and nothing is ruled off.
    $this->assertSame(['', '  [ Submit ]  [ Cancel ]', '', '', '', ''], $this->render($screen, 30, 6));
  }

  public function testOutlinedRegionDrawsItsOwnEdgesInsideTheCellsItWasGranted(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Content)->border(BorderSide::ALL, Border::Line, 'Notes');

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Header)->add(new Markup('trail', 'Orchard'));
    $screen->in(RegionName::Content)->add(new Markup('notes', "Pick the produce.\nWeigh the crates."));

    // The box spends a row top and bottom and a column each side of the four
    // rows the layout granted, so two rows of the note are left in sight.
    $this->assertSame([
      'Orchard',
      '┌─ Notes ──────────────────────┐',
      '│Pick the produce.             │',
      '│Weigh the crates.             │',
      '└──────────────────────────────┘',
      '',
    ], $this->render($screen, 32, 6));
  }

  public function testOutlinedRegionFallsBackToItsContentsWhenTheBoxWouldNotFit(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Header)->border(BorderSide::ALL, Border::Line);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Header)->add(new Markup('trail', 'Orchard'));

    // One row has no room for a box and anything inside it, so the row goes to
    // the contents and no edge is drawn.
    $this->assertSame('Orchard', $this->render($screen, 32, 6)[0]);
  }

  public function testCaptionWiderThanItsEdgeIsCutRatherThanPushingTheCornerOff(): void {
    $layout = new DefaultLayout();
    $layout->in(RegionName::Content)->border(BorderSide::ALL, Border::Line, 'A caption nothing this narrow could hold');

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('notes', 'Pick.'));

    $lines = $this->render($screen, 20, 6);

    // The box stays the width the layout granted whatever it was captioned.
    $this->assertSame(20, Ansi::width($lines[1]));
    $this->assertStringEndsWith('┐', $lines[1]);
  }

  public function testContentColumnIsAsWideAsItsWidestLine(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content();

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fruit', "Apple\nWatermelon\nFig"));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    // Sized by its rows, the column would be 3 columns wide.
    $this->assertSame(['Apple     Crates', 'Watermelon', 'Fig'], $this->render($screen, 30, 3));
  }

  public function testScrollingContentColumnIsMeasuredOverEveryLineAndLeavesRoomForTheMark(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content()->scrolls();

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fruit', "Fig\nPear\nPlum\nWatermelon"));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    // The widest line is below the window, and the mark takes 1 more column,
    // so the window's last line keeps its text beside the mark.
    $this->assertSame(['Fig        Crates', 'Pear      v'], $this->unicode($screen, 30, 2, FALSE));
  }

  public function testContentColumnCountsItsEdgesAndPadding(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content()->border(BorderSide::LEFT | BorderSide::RIGHT, Border::Line)->pad(BorderSide::LEFT | BorderSide::RIGHT, 2);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fruit', 'Fig'));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame(['│  Fig  │Crates'], $this->unicode($screen, 30, 1, TRUE));
  }

  /**
   * Tests that a column running across is as wide as its head and tail runs.
   *
   * @param list<string> $tail
   *   What the region packs from the end of its flow.
   * @param string $expected
   *   The row drawn.
   */
  #[DataProvider('dataProviderContentColumnRunningAcrossIsAsWideAsBothRuns')]
  public function testContentColumnRunningAcrossIsAsWideAsBothRuns(array $tail, string $expected): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content()->flow(Axis::Columns);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fig', 'Fig'))->add(new Markup('pear', 'Pear'));

    foreach ($tail as $index => $text) {
      $screen->in(RegionName::Left)->tail(new Markup('tail-' . $index, $text));
    }

    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame([$expected], $this->render($screen, 30, 1));
  }

  /**
   * Provides the tail runs and the row each draws.
   *
   * @return \Iterator<string, array{list<string>, string}>
   *   The cases.
   */
  public static function dataProviderContentColumnRunningAcrossIsAsWideAsBothRuns(): \Iterator {
    yield 'head only' => [[], 'Fig PearCrates'];
    yield 'head and tail' => [['09:14'], 'Fig Pear 09:14Crates'];
  }

  public function testRowsLayoutStillSizesContentRegionByItsRows(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);
        $this->region(RegionName::Content)->content();
        $this->region(RegionName::Footer)->content();
      }

    };

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('fruit', "Apple\nWatermelon"));
    $screen->in(RegionName::Footer)->add(new Markup('done', 'Done.'));

    $this->assertSame(['Apple', 'Watermelon', 'Done.'], $this->render($screen, 30, 5));
  }

  public function testDividerBetweenColumnsHasSpaceOnEachSide(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content()->pad(BorderSide::RIGHT);
    $layout->in(RegionName::Right)->border(BorderSide::LEFT, Border::Line)->pad(BorderSide::LEFT);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fruit', "Apple\nWatermelon"));
    $screen->in(RegionName::Right)->add(new Markup('crates', "Crate 01\nCrate 02"));

    $this->assertSame(['Apple      │ Crate 01', 'Watermelon │ Crate 02'], $this->unicode($screen, 30, 2, TRUE));
  }

  public function testPaddingAboveAndBelowCountsInTheRegionsRows(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);
        $this->region(RegionName::Content)->content()->pad(BorderSide::TOP | BorderSide::BOTTOM | BorderSide::LEFT);
        $this->region(RegionName::Footer)->content();
      }

    };

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('pick', 'Pick.'));
    $screen->in(RegionName::Footer)->add(new Markup('done', 'Done.'));

    $renderer = new ScreenRenderer(new DefaultTheme(30, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    $this->assertSame(['content' => 3, 'footer' => 1], $renderer->sizes($layout, 6));
    $this->assertSame(1, $renderer->inside($layout->in(RegionName::Content), 3));
    $this->assertSame(['', ' Pick.', '', 'Done.'], $this->render($screen, 30, 6));
  }

  public function testAxisTooSmallForItsPaddingDropsOnlyThatPadding(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);
        $this->region(RegionName::Content)->fixed(1)->pad(BorderSide::ALL);
      }

    };

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('pick', 'Pick.'));
    $renderer = new ScreenRenderer(new DefaultTheme(30, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    // 1 row has no room for the rows above and below, so only the columns
    // either side are kept, and the contents keep the row.
    $this->assertSame([' Pick.'], $this->render($screen, 30, 1));
    $this->assertSame(1, $renderer->inside($layout->in(RegionName::Content), 1));

    $columns = new TwoColumnLayout();
    $columns->in(RegionName::Left)->fixed(2)->pad(BorderSide::LEFT | BorderSide::RIGHT);
    $narrow = (new Screen())->layout($columns);
    $narrow->in(RegionName::Left)->add(new Markup('fig', 'F'));
    $narrow->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    // 2 columns have no room for a column either side and the contents.
    $this->assertSame(['F Crates'], $this->render($narrow, 30, 1));
  }

  public function testBlockRowCountsTopPaddingOnlyWhereItIsDrawn(): void {
    $fig = new Markup('fig', 'Fig');
    $pear = new Markup('pear', 'Pear');

    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);
        $this->scrolls();
        $this->region(RegionName::Header)->fixed(1)->pad(BorderSide::TOP);
        $this->region(RegionName::Content)->fixed(2)->pad(BorderSide::TOP);
      }

    };

    $layout->in(RegionName::Header)->add($fig);
    $layout->in(RegionName::Content)->add($pear);
    $renderer = new ScreenRenderer(new DefaultTheme(30, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    // 1 row leaves no room for the padding, so it is not drawn and the block
    // sits on the first row; 2 rows hold the padding and the block below it.
    $this->assertSame([3, 0], $renderer->reach($layout, $fig));
    $this->assertSame([3, 2], $renderer->reach($layout, $pear));
  }

  public function testContentColumnMeasuresTheFurnitureBesideAnEnteredPanel(): void {
    $inner = (new Panel('main', 'Delivery'))->layout(new PanelLayout())->enter();
    $inner->in(RegionName::Content)->add(new Markup('crate', 'a'));

    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->content();

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('heading', 'Wide heading'))->add($inner);
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame('Wide headingCrates', $this->unicode($screen, 30, 3, TRUE)[0]);
  }

  public function testScrollingRowCutAndMarkedKeepsItsEllipsis(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(12)->scrolls();

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add((new Board('detail'))->line('Weighed crate 01 at the bench')->line('Weighed crate 02 at the bench'));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    // The row in sight carries the mark, so its text is cut short of it and
    // still ends in the ellipsis.
    $this->assertSame(['Weighed cr…▼Crates'], $this->unicode($screen, 40, 1, TRUE));
  }

  #[DataProvider('dataProviderLineCutAtColumnEdgeEndsInTheEllipsis')]
  public function testLineCutAtColumnEdgeEndsInTheEllipsis(bool $unicode, string $expected): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(12);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add((new Board('detail'))->line('Started 00:00:03, took 0:01:00'));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame($expected . 'Crates', $this->unicode($screen, 40, 1, $unicode)[0]);
  }

  /**
   * Provides each display mode and the cut line it draws.
   *
   * @return \Iterator<string, array{bool, string}>
   *   The cases.
   */
  public static function dataProviderLineCutAtColumnEdgeEndsInTheEllipsis(): \Iterator {
    yield 'unicode' => [TRUE, 'Started 00:…'];
    yield 'ascii' => [FALSE, 'Started 0...'];
  }

  #[DataProvider('dataProviderDividerCutAtColumnEdgeAddsNoMark')]
  public function testDividerCutAtColumnEdgeAddsNoMark(bool $unicode, string $rule, string $cut): void {
    $field = (new Field('fruit', 'Fruit', FieldType::Select))->option('apple', 'Apple')->separator()->option('pear', 'Pear, picked this morning')->default('apple');
    $screen = (new Screen())->layout(new PanelLayout());
    $screen->in(RegionName::Content)->add($field->open());

    $lines = $this->unicode($screen, 24, 3, $unicode);

    // The divider fills the row to the edge; a label cut there is marked.
    $this->assertSame(str_repeat(' ', 9) . str_repeat($rule, 15), $lines[1]);
    $this->assertSame(str_repeat(' ', 9) . $cut, $lines[2]);
  }

  /**
   * Provides each display mode, its rule glyph and the cut label it draws.
   *
   * @return \Iterator<string, array{bool, string, string}>
   *   The cases.
   */
  public static function dataProviderDividerCutAtColumnEdgeAddsNoMark(): \Iterator {
    yield 'unicode' => [TRUE, '─', '○ Pear, picked…'];
    yield 'ascii' => [FALSE, '-', '( ) Pear, pi...'];
  }

  public function testLineThatFitsItsColumnIsLeftAlone(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(12);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add((new Board('detail'))->line('Took 0:01:00'));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame('Took 0:01:00Crates', $this->unicode($screen, 40, 1, TRUE)[0]);
  }

  public function testTrailingBlanksPastTheColumnEdgeAddNoMark(): void {
    $theme = new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE));
    $fruit = new Markup('fruit', 'Apple' . str_repeat(' ', 20));
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(12);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add($fruit);
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    // The block pads its line past the column's edge but draws no text there.
    $this->assertGreaterThan(12, Ansi::width($fruit->render($theme)));
    $this->assertSame('Apple       Crates', rtrim((new ScreenRenderer($theme))->render($screen, 40, 1)));
  }

  public function testLineBlockAlreadyCutKeepsOneEllipsis(): void {
    $long = 'Started 00:00:03, took 0:01:00 and ended rejected by the packer';

    // The block cuts the line at the content width, and the column cuts it
    // again; only the column's mark is left.
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(12);
    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add((new Board('detail'))->line($long));
    $screen->in(RegionName::Right)->add(new Markup('crates', 'Crates'));

    $this->assertSame('Started 00:…Crates', $this->unicode($screen, 30, 1, TRUE)[0]);

    // A line the block cut to fit inside the region is not cut again.
    $full = (new Screen())->layout(new PanelLayout());
    $full->in(RegionName::Content)->add((new Board('detail'))->line($long));

    $this->assertSame('Started 00:00:03, took 0:…', $this->unicode($full, 30, 1, TRUE)[0]);
  }

  public function testGridWindowCutEndsInTheEllipsis(): void {
    $grid = new GridLayout(2);
    $hub = (new Panel('hub', 'Hub'))->layout($grid)->enter();

    foreach (['fruit' => 'Fruit', 'veg' => 'Vegetables'] as $placed => $title) {
      $window = (new Panel($placed, $title))->layout(new DefaultLayout());
      $window->in(RegionName::Content)->add(new Markup($placed . '-note', 'Weigh every crate before the noon market opens'));
      $grid->named($grid->windows()[$placed === 'fruit' ? 0 : 1])->add($window);
    }

    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Content)->add($hub);

    $lines = $this->unicode($screen, 40, 6, TRUE);
    $cut = array_values(array_filter($lines, static fn(string $line): bool => str_contains($line, 'Weigh')));

    $this->assertNotEmpty($cut);
    $this->assertSame(2, substr_count($cut[0], '…'), 'Each window ends its cut line in the mark.');
  }

  public function testAnEmptyLayoutDrawsNothingAtAll(): void {
    $layout = new class() extends AbstractLayout {

      public function __construct() {
        parent::__construct(Axis::Rows);
      }

    };

    $this->assertSame([], $this->render((new Screen())->layout($layout), 40, 6));
  }

  /**
   * Tests that a screen draws what its own setters declare.
   *
   * @param \Closure(\DrevOps\PhpTui\Screen\Screen): mixed $declare
   *   What the screen declares.
   * @param \DrevOps\PhpTui\Theme\Border $themed
   *   The border style of the theme.
   * @param \DrevOps\PhpTui\Theme\Border $frame
   *   The frame the renderer is given.
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   * @param list<string> $expected
   *   The rows, trailing spaces kept.
   */
  #[DataProvider('dataProviderScreenDrawsWhatItDeclares')]
  public function testScreenDrawsWhatItDeclares(\Closure $declare, Border $themed, Border $frame, int $columns, int $rows, array $expected): void {
    // The only region is sized by its contents, so the layout leaves rows.
    $layout = new PanelLayout();
    $layout->in(RegionName::Content)->content();

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Content)->add(new Markup('fruit', "Apple\nFig"));
    $declare($screen);

    $theme = new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Border, $themed));

    $this->assertSame($expected, explode("\n", (new ScreenRenderer($theme, $frame))->render($screen, $columns, $rows)));
  }

  /**
   * Data provider for testScreenDrawsWhatItDeclares().
   */
  public static function dataProviderScreenDrawsWhatItDeclares(): \Iterator {
    $nothing = static fn(Screen $s): Screen => $s;

    yield 'nothing, no frame' => [$nothing, Border::Double, Border::None, 10, 5, ['Apple     ', 'Fig       ']];
    yield 'nothing, the frame of the renderer' => [$nothing, Border::Double, Border::Line, 10, 5, ['┌────────┐', '│ Apple  │', '│ Fig    │', '└────────┘']];
    yield 'edges in the style of the theme' => [static fn(Screen $s): Screen => $s->border(), Border::Double, Border::None, 10, 5, ['╔════════╗', '║Apple   ║', '║Fig     ║', '╚════════╝']];
    yield 'edges in the style of a theme without a border' => [static fn(Screen $s): Screen => $s->border(), Border::None, Border::None, 10, 5, ['Apple     ', 'Fig       ']];
    yield 'edges in a stated style, with a title' => [
      static fn(Screen $s): Screen => $s->border(BorderSide::ALL, Border::Rounded, 'Crop'),
      Border::Double,
      Border::None,
      10,
      5,
      ['╭─ Crop ─╮', '│Apple   │', '│Fig     │', '╰────────╯'],
    ];
    yield 'some of the edges' => [static fn(Screen $s): Screen => $s->border(BorderSide::TOP | BorderSide::LEFT, Border::Line), Border::Double, Border::None, 10, 5, ['┌─────────', '│Apple    ', '│Fig      ']];
    yield 'edges in place of the frame of the renderer' => [static fn(Screen $s): Screen => $s->border(BorderSide::ALL, Border::Line), Border::Double, Border::Double, 10, 5, ['┌────────┐', '│Apple   │', '│Fig     │', '└────────┘']];
    yield 'a style of none in place of the frame of the renderer' => [static fn(Screen $s): Screen => $s->border(style: Border::None), Border::Double, Border::Double, 10, 5, ['Apple     ', 'Fig       ']];
    yield 'no sides in place of the frame of the renderer' => [static fn(Screen $s): Screen => $s->border(BorderSide::NONE), Border::Double, Border::Double, 10, 5, ['Apple     ', 'Fig       ']];
    yield 'edges with no row left inside them' => [static fn(Screen $s): Screen => $s->border(), Border::Line, Border::None, 10, 2, ['Apple     ', 'Fig       ']];
    yield 'edges with no column left inside them' => [static fn(Screen $s): Screen => $s->border(), Border::Line, Border::None, 2, 5, ['A…', 'F…']];
    yield 'fullscreen' => [static fn(Screen $s): Screen => $s->fullscreen(), Border::Double, Border::None, 10, 4, ['Apple     ', 'Fig       ', '          ', '          ']];
    yield 'fullscreen inside its own edges' => [static fn(Screen $s): Screen => $s->fullscreen()->border(), Border::Line, Border::None, 10, 5, ['┌────────┐', '│Apple   │', '│Fig     │', '│        │', '└────────┘']];
    yield 'fullscreen inside the frame of the renderer' => [static fn(Screen $s): Screen => $s->fullscreen(), Border::Line, Border::Line, 10, 5, ['┌────────┐', '│ Apple  │', '│ Fig    │', '│        │', '└────────┘']];
  }

  public function testFullscreenFillsTheColumnsTheLayoutLeaves(): void {
    $layout = new TwoColumnLayout();
    $layout->in(RegionName::Left)->fixed(3);
    $layout->in(RegionName::Right)->fixed(4);

    $screen = (new Screen())->layout($layout);
    $screen->in(RegionName::Left)->add(new Markup('fruit', 'Fig'));
    $screen->in(RegionName::Right)->add(new Markup('crate', 'Pear'));

    $renderer = new ScreenRenderer(new DefaultTheme(10, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    $this->assertSame('FigPear', $renderer->render($screen, 10, 1));
    $this->assertSame('FigPear   ', $renderer->render($screen->fullscreen(), 10, 1));
  }

  /**
   * Draw a screen and return its rows.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen.
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   * @param \DrevOps\PhpTui\Theme\Border $style
   *   The frame drawn around every region at once.
   *
   * @return list<string>
   *   The rows.
   */
  protected function render(Screen $screen, int $columns, int $rows, Border $style = Border::None): array {
    $rendered = (new ScreenRenderer(new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, $style)), $style))->render($screen, $columns, $rows);

    return $rendered === '' ? [] : array_map(rtrim(...), explode("\n", $rendered));
  }

  /**
   * Draw a screen in a forced display mode and return its rows.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen.
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   * @param bool $unicode
   *   Whether the theme draws Unicode glyphs rather than their ASCII stand-ins.
   *
   * @return list<string>
   *   The rows, trailing spaces trimmed.
   */
  protected function unicode(Screen $screen, int $columns, int $rows, bool $unicode): array {
    $theme = new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));

    return array_map(rtrim(...), explode("\n", (new ScreenRenderer($theme))->render($screen, $columns, $rows)));
  }

  /**
   * Draw a screen inside a box and return its rows, trailing spaces kept.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen.
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   *
   * @return list<string>
   *   The rows.
   */
  protected function framed(Screen $screen, int $columns, int $rows): array {
    $theme = new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::Line));

    return explode("\n", (new ScreenRenderer($theme, Border::Line))->render($screen, $columns, $rows));
  }

  /**
   * The buttons that end a form.
   */
  protected function actions(): Actions {
    return (new Actions())->action('submit', 'Submit')->action('cancel', 'Cancel');
  }

}
