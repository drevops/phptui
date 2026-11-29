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
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\ScreenRenderer;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\Resize;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Tests\Fixtures\Block\BlankTracked;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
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
    $panel->in('notes')->add(new Markup('note', 'Crates leave at noon.'));
    $panel->in('crates')->add($listing);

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

      return (new ScreenRenderer(new DefaultTheme(60, ['color' => FALSE, 'unicode' => TRUE])))->space($region, $panel, 20);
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

    return (new ScreenTester($panel))->rows(20)->cols(60)->options(['unicode' => TRUE, 'color' => FALSE])->keys(KeyMapManager::create('view', [$down, $up]));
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

    $this->region(self::CONTENT)->scrolls();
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

    $this->region('notes')->content();
    $this->region('crates')->content();
    $this->scrolls();
  }

}
