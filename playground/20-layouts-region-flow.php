<?php

/**
 * @file
 * Region flow: 2 blocks side by side in one region, or one under the other.
 *
 * A region runs the blocks inside it in one direction - down it by default,
 * across it when it is told to. A region that flows across puts 2 blocks on the
 * same line, such as a trail and a block of markup, without a nested layout.
 *
 * The regions around the form are the session's rather than the form's, so
 * what stands in them is stated on the facade: ->place() puts a block in a
 * named region, and ->flow() turns that region across. The standard furniture
 * goes in first, so a placed block lands after the trail or the key hints its
 * region already holds.
 *
 * A flow has 2 ends: ->place() packs a block from the start of the axis, and
 * its "tail" argument packs it from the end. Where the 2 runs meet, the head
 * keeps its space and the tail is cut.
 *
 * 2 sessions run one after the other, the same form and the same 2 placed
 * blocks in both, and only the regions differ. Drive each with the arrow keys
 * and leave it with Escape; the frames stay on screen to be compared.
 *
 * Usage:
 *   php playground/20-layouts-region-flow.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Tui;
use Playground\Layouts\MarketLayout;
use Playground\Layouts\MarketLayoutName;

require __DIR__ . '/../vendor/autoload.php';
// The require makes the class loadable; a real consumer would autoload it.
require __DIR__ . '/layouts/MarketLayout.php';
require __DIR__ . '/layouts/MarketLayoutName.php';

// A layout is named rather than described inline, so the same one serves this
// script and 20-layouts-custom.php. Its header keeps 2 rows.
LayoutManager::register(MarketLayoutName::Market, MarketLayout::class);

// The 2 sessions below ask the same questions.
$form = static fn (): Form => Form::create('Orchard')
  ->panel('Delivery', function (PanelBuilder $p): void {
    $p->text('Courier')->default('Valley Runs');
    $p->number('Basket weight')->default(1200)->min(200)->max(9000);
  });

// The box marks where the frame ends, so the rows of the header and the footer
// can be counted. Normal spacing draws no blank row between blocks, because
// that row would take 1 of the header's 2 rows.
$run = static function (string $said, LayoutNameInterface $layout, Axis $flow) use ($form): void {
  echo $said . PHP_EOL . PHP_EOL;

  (new Tui($form()))
    ->layout($layout)
    ->theme(ThemeName::Default)->option(ThemeOption::Border, Border::Rounded)->option(ThemeOption::Spacing, Spacing::Normal)
    ->place(RegionName::Header, new Markup('preview', '(read-only preview)'))
    ->place(RegionName::Footer, new Markup('version', 'v1.2.3'), tail: TRUE)
    ->flow(RegionName::Header, $flow)
    ->flow(RegionName::Footer, $flow)
    ->clearOnExit(FALSE)
    ->run();

  echo PHP_EOL;
};

try {
  $run('Across: the note shares the header row, and the version the footer row.', LayoutName::Default, Axis::Columns);
  // A region treats every kind of block alike, so the note stacks under the
  // trail as a field stacks under a field, when there are rows for it.
  $run('Down: the note stacks under the trail, and the one-row footer cuts the version.', MarketLayoutName::Market, Axis::Rows);
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
catch (CollectException $exception) {
  fwrite(STDERR, $exception->getMessage() . PHP_EOL);
  exit(1);
}

// Regions arrange drawing and nothing else, so the answers read exactly as
// they would under any other arrangement.
echo 'Both sessions collected the same two answers.' . PHP_EOL;
