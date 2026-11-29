<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Buttons;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Screen\Screen;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\ScreenRenderer;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\Resize;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Tests\Fixtures\Block\BlankTracked;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the size a live tick is given and a listing kept in sight.
 */
#[CoversClass(ScreenController::class)]
#[CoversClass(ScreenRenderer::class)]
#[CoversClass(Size::class)]
#[CoversClass(Listing::class)]
#[Group('screen')]
final class LiveListingTest extends TestCase {

  public function testTickIsGivenTheRoomThePanelMayFill(): void {
    $sizes = [];
    $panel = $this->panel((new Listing('crates'))->rows(['a' => ['Apple']]));
    $tester = $this->tester($panel)->live(static function (int $count, Size $size) use (&$sizes): void {
      $sizes[] = $size;
    });

    $tester->run(new Tick(), new Resize(60, 30), new Tick());

    // The resize interrupts a wait, which ticks too.
    $this->assertCount(3, $sizes);
    $this->assertSame(60, $sizes[0]->columns);
    // The header and the footer take a row each and the buttons take theirs
    // beside the panel, so the panel may fill the rest whatever it draws.
    $this->assertGreaterThan(1, $sizes[0]->rows);
    $this->assertLessThan(20 - 2, $sizes[0]->rows);
    $this->assertSame($sizes[0]->rows + 10, $sizes[2]->rows);
  }

  public function testTickWithOneParameterStillRuns(): void {
    $counts = [];
    $tester = $this->tester($this->panel(new Listing('crates')))->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    });

    $tester->run(new Tick(), new Tick());

    $this->assertSame([1, 2], $counts);
  }

  public function testTickOnPanelWithNoFurnitureIsGivenWholeBody(): void {
    $sizes = [];
    $panel = $this->panel(new Listing('crates'));
    $tester = $this->tester($panel)->layout(ContentOnlyLayout::class)->live(static function (int $count, Size $size) use (&$sizes): void {
      $sizes[] = $size->rows;
    });
    $panel->buttons(new Buttons(FALSE));

    $tester->run(new Tick());

    $this->assertSame([20], $sizes);
  }

  #[DataProvider('dataProviderCommandKeepsTheSelectedRowInSight')]
  public function testCommandKeepsTheSelectedRowInSight(int $presses, string $shown, string $hidden): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->panel($listing), $listing);

    $tester->run(...array_fill(0, $presses, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', $shown), sprintf('"%s" is selected and in sight.', $shown));
    $this->assertFalse($this->contains($last, $hidden), sprintf('"%s" has scrolled out of sight.', $hidden));
  }

  public static function dataProviderCommandKeepsTheSelectedRowInSight(): \Iterator {
    yield 'moved past the bottom edge' => [20, 'Crate 20', 'Crate 01'];
    yield 'moved to the last row' => [45, 'Crate 39', 'Crate 10'];
  }

  public function testMovingBackUpScrollsTheRegionBack(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->panel($listing), $listing);

    $tester->run(...[...array_fill(0, 30, 'j'), ...array_fill(0, 28, 'k')]);

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 02'));
    $this->assertFalse($this->contains($last, 'Crate 30'));
  }

  public function testUnselectedListingLeavesTheRegionAtTheTop(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40));
    $tester = $this->tester($this->panel($listing), $listing);

    $tester->run(new Tick());

    $this->assertTrue($this->contains($this->lines($tester->frame(-1)), 'Crate 00'));
  }

  public function testFocusedRowWinsOverTheTrackedLine(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(39);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add(new Field('courier', 'Courier'))->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, 'Courier'));
    $this->assertFalse($this->contains($last, 'Crate 39'));
  }

  public function testCommandAfterTheWheelBringsTheSelectionBackInSight(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->panel($listing), $listing);

    $tester->run(...[...array_fill(0, 20, 'j'), ...array_fill(0, 15, Key::named(KeyName::MouseWheelUp)), 'j']);
    $wheeled = $this->lines($tester->frame(-2));
    $moved = $this->lines($tester->frame(-1));

    $this->assertFalse($this->contains($wheeled, '❯', 'Crate 20'), 'The wheel looks away from the selection.');
    $this->assertTrue($this->contains($moved, '❯', 'Crate 21'), 'The next command follows the selection again.');
  }

  public function testScrollingArrangementKeepsTheSelectedRowInSight(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(0);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new MovingLayout());
    $panel->in(OrchardRegion::Notes)->add(new Markup('note', 'Crates leave at noon.'));
    $panel->in(OrchardRegion::Crates)->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(...array_fill(0, 25, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 25'));
    $this->assertFalse($this->contains($last, 'Crates leave at noon.'));
  }

  #[DataProvider('dataProviderBlockAboveTheListingIsMeasuredAsDrawn')]
  public function testBlockAboveTheListingIsMeasuredAsDrawn(bool $bordered): void {
    $note = (new Board('note'))->line('Crates leave at noon.');

    if ($bordered) {
      $note->border(style: Border::Line);
    }

    $listing = (new Listing('crates'))->rows(self::crates(40))->select(0);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add($note)->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(...array_fill(0, 20, 'j'));

    $this->assertTrue($this->contains($this->lines($tester->frame(-1)), '❯', 'Crate 20'));
  }

  public static function dataProviderBlockAboveTheListingIsMeasuredAsDrawn(): \Iterator {
    yield 'bordered' => [TRUE];
    yield 'unbordered' => [FALSE];
  }

  public function testSpaceCountsTheEdgesOfBorderedBlocksBesideThePanel(): void {
    $space = static function (bool $bordered): int {
      $note = new Markup('note', 'Crates leave at noon.');

      if ($bordered) {
        $note->border();
      }

      $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
      $region = (new Region('content'))->add($note)->add($panel);

      return (new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE))))->space($region, $panel, 20);
    };

    $this->assertSame($space(FALSE) - 2, $space(TRUE));
  }

  public function testTrackedBlockThatDrawsNothingIsPassedOver(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(30);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add(new BlankTracked())->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 30'));
    $this->assertFalse($this->contains($last, 'Crate 00'));
  }

  #[DataProvider('dataProviderHeldRowsStayInSightAsTheRowsScroll')]
  public function testHeldRowsStayInSightAsTheRowsScroll(int $presses, string $selected, string $hidden): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->bench($listing), $listing);

    $tester->run(...array_fill(0, $presses, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, 'Bench 4'), 'The pinned board stays in sight.');
    $this->assertTrue($this->contains($last, 'CRATE'), 'The header row stays in sight.');
    $this->assertTrue($this->contains($last, 'Crates leave at noon.'), 'The tail stays in sight.');
    $this->assertTrue($this->contains($last, '❯', $selected), sprintf('"%s" is selected and in sight.', $selected));
    $this->assertFalse($this->contains($last, $hidden), sprintf('"%s" has scrolled out of sight.', $hidden));
  }

  public static function dataProviderHeldRowsStayInSightAsTheRowsScroll(): \Iterator {
    yield 'moved past the bottom edge' => [20, 'Crate 20', 'Crate 01'];
    yield 'moved to the last row' => [45, 'Crate 39', 'Crate 10'];
  }

  public function testHeldRowsKeepTheirOrder(): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->bench($listing), $listing);

    $tester->run(...array_fill(0, 20, 'j'));

    $last = $this->lines($tester->frame(-1));
    $bench = $this->row($last, 'Bench 4');
    $header = $this->row($last, 'CRATE');
    $selected = $this->row($last, 'Crate 20');
    $tail = $this->row($last, 'Crates leave at noon.');

    $this->assertLessThan($header, $bench);
    $this->assertLessThan($selected, $header);
    $this->assertLessThan($tail, $selected);
    $this->assertStringContainsString('▲', $last[$header + 1], 'The window is marked below the header row.');
    $this->assertStringNotContainsString('▲', $last[$header]);
    $this->assertStringContainsString('▼', $last[$tail - 2], 'The window is marked above the blank row before the tail.');
  }

  public function testHeaderScrollsWhenTheListingIsNotTheFirstBlockScrolled(): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add(new Markup('note', 'Weigh every crate.'))->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(...array_fill(0, 25, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 25'));
    $this->assertFalse($this->contains($last, 'CRATE'));
    $this->assertFalse($this->contains($last, 'Weigh every crate.'));
  }

  public function testBlankBlockDoesNotOpenTheScrolledRows(): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add(new BlankTracked())->add($listing);

    $tester = $this->tester($panel, $listing);
    $tester->run(...array_fill(0, 25, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 25'));
    $this->assertTrue($this->contains($last, 'CRATE'));
  }

  public function testFocusedRowHeldInPlaceLeavesTheRegionWhereItWas(): void {
    $listing = (new Listing('crates'))->rows(self::crates(40))->select(39);
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add($listing)->tail(new Field('courier', 'Courier'));

    $tester = $this->tester($panel, $listing);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, 'Courier'));
    $this->assertTrue($this->contains($last, 'Crate 00'));
    $this->assertFalse($this->contains($last, 'Crate 39'));
  }

  public function testWheelScrollsOnlyTheRowsBetweenTheHeldOnes(): void {
    $listing = (new Listing('crates', ['CRATE']))->rows(self::crates(40))->select(0);
    $tester = $this->tester($this->bench($listing), $listing);

    $tester->run(...array_fill(0, 5, Key::named(KeyName::MouseWheelDown)));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, 'Bench 4'));
    $this->assertTrue($this->contains($last, 'CRATE'));
    $this->assertTrue($this->contains($last, 'Crates leave at noon.'));
    $this->assertFalse($this->contains($last, 'Crate 00'));
  }

  #[DataProvider('dataProviderHeldCountsTheRowsAtEachEnd')]
  public function testHeldCountsTheRowsAtEachEnd(Spacing $spacing, bool $scrolls, bool $pinned, bool $header, bool $tail, ?array $expected): void {
    $region = new Region('content');

    if ($scrolls) {
      $region->scrolls();
    }

    if ($pinned) {
      $region->pin((new Board('bench'))->line('Bench 4')->line('Shift 2'));
    }

    $region->add((new Listing('crates', $header ? ['CRATE'] : []))->rows(self::crates(3)));

    if ($tail) {
      $region->tail(new Markup('note', 'Crates leave at noon.'));
    }

    $renderer = new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Spacing, $spacing)));

    $this->assertSame($expected, $renderer->held($region));
  }

  public static function dataProviderHeldCountsTheRowsAtEachEnd(): \Iterator {
    yield 'not scrolling' => [Spacing::Padded, FALSE, TRUE, TRUE, TRUE, NULL];
    yield 'nothing held' => [Spacing::Padded, TRUE, FALSE, FALSE, FALSE, [0, 0]];
    yield 'header only' => [Spacing::Padded, TRUE, FALSE, TRUE, FALSE, [1, 0]];
    yield 'pinned and header, padded' => [Spacing::Padded, TRUE, TRUE, TRUE, FALSE, [4, 0]];
    yield 'pinned and header, compact' => [Spacing::Compact, TRUE, TRUE, TRUE, FALSE, [3, 0]];
    yield 'pinned with no header, padded' => [Spacing::Padded, TRUE, TRUE, FALSE, FALSE, [3, 0]];
    yield 'tail, padded' => [Spacing::Padded, TRUE, FALSE, FALSE, TRUE, [0, 2]];
    yield 'tail, compact' => [Spacing::Compact, TRUE, FALSE, FALSE, TRUE, [0, 1]];
    yield 'everything, padded' => [Spacing::Padded, TRUE, TRUE, TRUE, TRUE, [4, 2]];
  }

  public function testHeldIsNullForRegionRunningAcross(): void {
    $region = (new Region('content'))->scrolls()->flow(Axis::Columns)->pin(new Markup('note', 'Bench 4'));

    $this->assertNull((new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE))))->held($region));
  }

  #[DataProvider('dataProviderShortRegionCutsTheWindowFirst')]
  public function testShortRegionCutsTheWindowFirst(int $rows, array $expected): void {
    $screen = (new Screen())->layout(new ContentOnlyLayout());
    $screen->in(RegionName::Content)->pin((new Board('bench'))->line('Bench 4')->line('Shift 2'))->add((new Listing('crates'))->rows(self::crates(40)))->tail(new Markup('note', 'Crates leave at noon.'));

    $frame = (new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Spacing, Spacing::Compact))))->render($screen, 60, $rows);

    $this->assertSame($expected, array_map(rtrim(...), $this->lines($frame)));
  }

  public static function dataProviderShortRegionCutsTheWindowFirst(): \Iterator {
    yield 'room for 1 row of the window' => [4, ['Bench 4', 'Shift 2', '  Crate 00  apples                                         ▼', 'Crates leave at noon.']];
    yield 'no room for the window' => [3, ['Bench 4', 'Shift 2', 'Crates leave at noon.']];
    yield 'no room for the tail' => [2, ['Bench 4', 'Shift 2']];
    yield 'no room for every pinned row' => [1, ['Bench 4']];
  }

  /**
   * A panel with a board pinned above a listing and a note in its tail.
   */
  protected function bench(Listing $listing): Panel {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->pin((new Board('bench'))->line('Bench 4'))->add($listing)->tail(new Markup('note', 'Crates leave at noon.'));

    return $panel;
  }

  /**
   * The index of the first row holding a fragment.
   *
   * @param list<string> $lines
   *   The rows.
   * @param string $fragment
   *   The fragment.
   */
  protected function row(array $lines, string $fragment): int {
    foreach ($lines as $index => $line) {
      if (str_contains($line, $fragment)) {
        return $index;
      }
    }

    $this->fail(sprintf('No row holds "%s".', $fragment));
  }

  /**
   * A tester on a 60 by 20 terminal, with 'j' and 'k' moving a listing.
   */
  protected function tester(Panel $panel, ?Listing $listing = NULL): ScreenTester {
    $down = new Command('down', static function () use ($listing): void {
      $listing?->move(1);
    }, 'j');
    $up = new Command('up', static function () use ($listing): void {
      $listing?->move(-1);
    }, 'k');

    return (new ScreenTester($panel))->columns(60)->rows(20)->option(ThemeOption::Unicode, TRUE)->option(ThemeOption::Color, FALSE)->keys(KeyMapManager::create('view', [$down, $up]));
  }

  /**
   * A panel with a listing in its scrolling content region.
   */
  protected function panel(Listing $listing): Panel {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add($listing);

    return $panel;
  }

  /**
   * Rows keyed 0 onwards, each naming its crate.
   *
   * @return array<int, list<string>>
   *   The rows.
   */
  protected static function crates(int $count): array {
    return array_map(static fn(int $index): array => [sprintf('Crate %02d', $index), 'apples'], range(0, $count - 1));
  }

  /**
   * A frame's rows, stripped of escape sequences.
   *
   * @return list<string>
   *   The rows.
   */
  protected function lines(string $frame): array {
    return explode("\n", Ansi::strip($frame));
  }

  /**
   * Whether 1 row holds every one of the given fragments.
   *
   * @param list<string> $lines
   *   The rows.
   * @param string ...$fragments
   *   The fragments 1 row must hold together.
   */
  protected function contains(array $lines, string ...$fragments): bool {
    foreach ($lines as $line) {
      $found = array_filter($fragments, static fn(string $fragment): bool => str_contains($line, $fragment));

      if (count($found) === count($fragments)) {
        return TRUE;
      }
    }

    return FALSE;
  }

}

/**
 * Test fixture: a screen layout of 1 content region and no furniture.
 */
final class ContentOnlyLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Content)->scrolls();
  }

}

/**
 * Test fixture: a note above the crates, both moving as 1 surface.
 */
final class MovingLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(OrchardRegion::Notes)->content();
    $this->region(OrchardRegion::Crates)->content();
    $this->scrolls();
  }

}
