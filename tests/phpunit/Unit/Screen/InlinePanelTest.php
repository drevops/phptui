<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\KeyRouter;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\TwoColumnLayout;
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\ScreenRenderer;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests a nested panel drawing its layout in place of a row.
 */
#[CoversClass(Panel::class)]
#[CoversClass(PanelBuilder::class)]
#[CoversClass(ScreenController::class)]
#[CoversClass(ScreenRenderer::class)]
#[CoversClass(KeyRouter::class)]
#[Group('screen')]
final class InlinePanelTest extends TestCase {

  public function testInlinePanelDrawsItsColumnsBetweenFullWidthLines(): void {
    [$panel] = $this->bench(self::crates(3), self::crates(3));
    $tester = $this->tester($panel);

    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));
    $header = $this->row($last, 'Packing bench, run 4');
    $crates = $this->row($last, 'CRATE');
    $note = $this->row($last, 'Crates leave at noon.');

    $this->assertLessThan($crates, $header);
    $this->assertLessThan($note, $crates);
    $this->assertFalse($this->contains($last, 'Columns'), 'The inline panel draws no row of its own.');
    $this->assertTrue($this->contains($last, 'Crate 00', '│', 'Crate 00'), 'The 2 columns share a row with the divider between them.');
  }

  public function testEachColumnFollowsItsOwnSelection(): void {
    [$panel, $left, $right] = $this->bench(self::crates(40), self::crates(40));
    $right->select(0);
    $tester = $this->tester($panel, $left);

    $tester->run(...array_fill(0, 25, 'j'));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯ Crate 25'), 'The left selection is in sight.');
    $this->assertTrue($this->contains($last, '❯ Crate 00'), 'The right column did not move with the left one.');
    $this->assertFalse($this->contains($last, '  Crate 00  apples  │'), 'The left column scrolled past its first crate.');
    $this->assertTrue($this->contains($last, 'Packing bench, run 4'), 'The line above the columns stays in place.');
    $this->assertTrue($this->contains($last, 'Crates leave at noon.'), 'The tail below the columns stays in place.');
    $this->assertTrue($this->contains($last, 'CRATE', 'CRATE'), 'Each column holds its header row.');
  }

  public function testFollowingColumnKeepsItsTail(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $columns->in(RegionName::Left)->add((new Listing('left'))->rows(self::crates(3)));
    $steps = new Board('steps');

    foreach (range(1, 30) as $step) {
      $steps->line(sprintf('Step %02d', $step));
    }

    $columns->in(RegionName::Right)->follows()->add($steps);
    $panel->place()->add($columns);

    $tester = $this->tester($panel);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, 'Step 30'));
    $this->assertFalse($this->contains($last, 'Step 01'));
    $this->assertTrue($this->contains($last, 'Crate 00'));
  }

  public function testContentColumnOfInlinePanelIsAsWideAsItsWidestLine(): void {
    $left = (new Listing('left', ['CRATE', 'FRUIT', 'STATUS']))->rows(array_map(static fn(int $index): array => [sprintf('Crate %02d', $index), 'apples', 'packed'], range(0, 18)))->select(0);
    $right = (new Board('steps'))->line('Weigh crate 01')->line('Weigh crate 02');
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $columns->in(RegionName::Left)->content()->scrolls()->pad(BorderSide::RIGHT)->add($left);
    $columns->in(RegionName::Right)->border(BorderSide::LEFT, Border::Line)->pad(BorderSide::LEFT)->add($right);

    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->add($columns);

    $tester = $this->tester($panel);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    // Sized by its 19 rows, the column would cut its last column off.
    $this->assertTrue($this->contains($last, '  CRATE     FRUIT   STATUS  │ Weigh crate 01'), 'The header keeps its last column, and the divider has a space each side.');
    $this->assertTrue($this->contains($last, '❯ Crate 00  apples  packed  │ Weigh crate 02'), 'The first row keeps its last column beside the pane.');
    $this->assertTrue($this->contains($last, '  Crate 14  apples  packed▼ │'), 'The overflow mark takes the column kept for it.');
  }

  public function testFieldInInlinePanelTakesTheCursor(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $courier = new Field('courier', 'Courier');
    $driver = new Field('driver', 'Driver');
    $columns->in(RegionName::Left)->add(new Markup('note', 'Pick a courier.'))->add($courier);
    $columns->in(RegionName::Right)->add($driver);
    $panel->place()->add($columns);

    $router = new KeyRouter($panel);

    $this->assertSame($courier, $router->focused());
  }

  public function testHiddenInlinePanelIsSkippedByTheCursor(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline()->hide();
    $columns->in(RegionName::Left)->add(new Field('courier', 'Courier'));
    $after = new Field('driver', 'Driver');
    $panel->place()->add($columns)->add($after);

    $this->assertSame($after, (new KeyRouter($panel))->focused());
  }

  #[DataProvider('dataProviderSpareLeavesTheRowsTheNeighboursDoNotTake')]
  public function testSpareLeavesTheRowsTheNeighboursDoNotTake(Spacing $spacing, bool $tail, int $expected): void {
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $region = (new Region('content'))->pin(new Markup('bench', 'Bench 4'))->add($columns)->add(new Markup('note', 'Weigh every crate.'));

    if ($tail) {
      $region->tail(new Markup('leave', 'Crates leave at noon.'));
    }

    $renderer = new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Spacing, $spacing)));

    $this->assertSame($expected, $renderer->spare($region, $columns, 20));
    $this->assertSame($columns, $region->inlinePanel());
    $this->assertNull($renderer->held($region->scrolls()));
  }

  public static function dataProviderSpareLeavesTheRowsTheNeighboursDoNotTake(): \Iterator {
    yield 'padded with a tail' => [Spacing::Padded, TRUE, 14];
    yield 'padded without a tail' => [Spacing::Padded, FALSE, 16];
    yield 'compact with a tail' => [Spacing::Compact, TRUE, 17];
    yield 'compact without a tail' => [Spacing::Compact, FALSE, 18];
  }

  public function testLaterInlinePanelIsRowToEnter(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $first = (new Panel('crates', 'Crates'))->layout(new PanelLayout())->inline();
    $courier = new Field('courier', 'Courier');
    $first->place()->add($courier);
    $second = (new Panel('stalls', 'Stalls'))->layout(new PanelLayout())->inline();
    $second->place()->add(new Field('driver', 'Driver'));
    $panel->place()->add($first)->add($second);

    $router = (new KeyRouter($panel))->bind(KeyMapManager::create('default'));
    $this->assertSame($courier, $router->focused());

    $router->handle(Key::named(KeyName::Down));
    $this->assertSame($second, $router->focused());
  }

  public function testScrollingArrangementFollowsTheFocusInsideAnInlinePanel(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new StackedLayout());
    $panel->in(RegionName::Above)->add(new Markup('note', 'Weigh every crate.'));
    $columns = (new Panel('columns', 'Columns'))->layout(new PanelLayout())->inline();

    foreach (range(0, 29) as $index) {
      $columns->place()->add(new Field(sprintf('crate_%02d', $index), sprintf('Crate %02d', $index)));
    }

    $panel->in(RegionName::Below)->add($columns);

    $tester = (new ScreenTester($panel))->columns(60)->rows(20)->option(ThemeOption::Unicode, TRUE)->option(ThemeOption::Color, FALSE);
    $tester->run(...array_fill(0, 25, Key::named(KeyName::Down)));

    $last = $this->lines($tester->frame(-1));

    $this->assertTrue($this->contains($last, '❯', 'Crate 25'));
    $this->assertFalse($this->contains($last, 'Weigh every crate.'));
  }

  #[DataProvider('dataProviderReachLocatesBlocksInColumns')]
  public function testReachLocatesBlocksInColumns(bool $bordered, int $expected): void {
    $layout = new TwoColumnLayout();
    $courier = new Field('courier', 'Courier');
    $layout->in(RegionName::Left)->add(new Markup('a', 'Apple'))->add(new Markup('b', 'Banana'))->add(new Markup('c', 'Cherry'));
    $layout->in(RegionName::Right)->add(new Markup('note', 'Pick a courier.'))->add($courier);

    if ($bordered) {
      $layout->in(RegionName::Right)->border(BorderSide::ALL, Border::Line);
    }

    $renderer = new ScreenRenderer(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Spacing, Spacing::Compact)));

    $this->assertSame($expected, $renderer->reach($layout, $courier)[1]);
    $this->assertSame(-1, $renderer->reach($layout, new Field('driver', 'Driver'))[1]);
  }

  public static function dataProviderReachLocatesBlocksInColumns(): \Iterator {
    yield 'unbordered' => [FALSE, 1];
    yield 'bordered' => [TRUE, 2];
  }

  public function testRegionRunningAcrossDrawsItsTailBelowTheInlinePanel(): void {
    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $columns->in(RegionName::Left)->add(new Markup('left', 'Apples'));
    $columns->in(RegionName::Right)->add(new Markup('right', 'Pears'));
    $panel->place()->flow(Axis::Columns)->add($columns)->tail(new Markup('note', 'Crates leave at noon.'));

    $tester = $this->tester($panel);
    $tester->run(new Tick());

    $last = $this->lines($tester->frame(-1));

    $this->assertLessThan($this->row($last, 'Crates leave at noon.'), $this->row($last, 'Apples'));
    $this->assertTrue($this->contains($last, 'Apples', 'Pears'));
  }

  public function testInlinedPassesOverHiddenAndTailPanels(): void {
    $hidden = (new Panel('hidden', 'Hidden'))->layout(new TwoColumnLayout())->inline()->hide();
    $tailed = (new Panel('tailed', 'Tailed'))->layout(new TwoColumnLayout())->inline();
    $row = (new Panel('row', 'Row'))->layout(new PanelLayout());
    $region = (new Region('content'))->add($hidden)->add($row)->tail($tailed);

    $this->assertNull($region->inlinePanel());
  }

  #[DataProvider('dataProviderDepthsGiveEachRegionItsRows')]
  public function testDepthsGiveEachRegionItsRows(bool $across, array $expected): void {
    $layout = $across ? new TwoColumnLayout() : new PanelLayout();

    $this->assertSame($expected, (new ScreenRenderer(new DefaultTheme(60)))->depths($layout, 12));
  }

  public static function dataProviderDepthsGiveEachRegionItsRows(): \Iterator {
    yield 'a layout running across gives every region every row' => [TRUE, ['left' => 12, 'right' => 12]];
    yield 'a layout running down divides the rows' => [FALSE, ['content' => 12]];
  }

  public function testInlineAndModalExcludeEachOther(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Panel "columns" cannot be both modal and inline');

    (new Panel('columns', 'Columns'))->inline()->modal();
  }

  public function testModalAndInlineExcludeEachOther(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Panel "columns" cannot be both modal and inline');

    (new Panel('columns', 'Columns'))->modal()->inline();
  }

  public function testBuilderDeclaresAnInlinePanel(): void {
    $form = Form::create('Packing bench')->panel('Bench', static function (PanelBuilder $p): void {
      $p->panel('Columns', static function (PanelBuilder $c): void {
        $c->layout(TwoColumnLayout::class)->inline();
      });
    });

    $columns = $form->root()->children()[0]->children()[0];

    $this->assertTrue($columns->isInline());
    $this->assertFalse((new Panel('plain', 'Plain'))->isInline());
  }

  /**
   * A bench: a line above an inline panel of 2 listings, and a note below.
   *
   * @return array{\DrevOps\PhpTui\Block\Panel,\DrevOps\PhpTui\Block\Listing,\DrevOps\PhpTui\Block\Listing}
   *   The panel and the listings in its left and right columns.
   */
  protected function bench(array $left_rows, array $right_rows): array {
    $left = (new Listing('left', ['CRATE']))->rows($left_rows)->select(0);
    $right = (new Listing('right', ['CRATE']))->rows($right_rows);
    $columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
    $columns->in(RegionName::Left)->scrolls()->add($left);
    $columns->in(RegionName::Right)->scrolls()->border(BorderSide::LEFT, Border::Line)->add($right);

    $panel = (new Panel('bench', 'Packing bench'))->layout(new PanelLayout());
    $panel->place()->pin((new Board('header'))->line('Packing bench, run 4'))->add($columns)->tail(new Markup('note', 'Crates leave at noon.'));

    return [$panel, $left, $right];
  }

  /**
   * A tester on a 60 by 20 terminal, with 'j' moving a listing down.
   */
  protected function tester(Panel $panel, ?Listing $listing = NULL): ScreenTester {
    $down = new Command('down', static function () use ($listing): void {
      $listing?->move(1);
    }, 'j');

    return (new ScreenTester($panel))->columns(60)->rows(20)->option(ThemeOption::Unicode, TRUE)->option(ThemeOption::Color, FALSE)->keys(KeyMapManager::create('view', [$down]));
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
   * Whether 1 row holds every one of the given fragments, in order.
   *
   * @param list<string> $lines
   *   The rows.
   * @param string ...$fragments
   *   The fragments 1 row must hold, left to right.
   */
  protected function contains(array $lines, string ...$fragments): bool {
    foreach ($lines as $line) {
      $at = 0;

      foreach ($fragments as $fragment) {
        $found = strpos($line, $fragment, $at);

        if ($found === FALSE) {
          continue 2;
        }

        $at = $found + strlen($fragment);
      }

      return TRUE;
    }

    return FALSE;
  }

}

/**
 * Test fixture: 2 content-sized regions moving as 1 surface.
 */
final class StackedLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Above)->content();
    $this->region(RegionName::Below)->content();
    $this->scrolls();
  }

}
