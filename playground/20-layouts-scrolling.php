<?php

/**
 * @file
 * Scrolling an arrangement: every line of a grid moving together as one.
 *
 * Outside a grid, each region scrolls its own blocks by an offset. The windows
 * of a grid are side by side, so moving 1 of them alone would split a visual
 * row. A grid is therefore drawn whole and scrolled by 1 offset.
 *
 * The form below is one grid of 6 windows, with a row of the form's own above
 * them and another below, in a frame that is too short for it. The arrow keys
 * scroll all of it together, and the overflow mark shows which edge the rest is
 * past.
 *
 * The box marks where the frame ends.
 *
 * Usage:
 *   php playground/20-layouts-scrolling.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

// 3 visual rows of 2 windows, with a row of the form's own above them and
// another below. Both rows scroll with the grid.
$form = Form::create('Market stall')
  ->panel('Order', function (PanelBuilder $p): void {
    $p->layout(2, 2, 2);

    $p->text('Order name')->default('Weekly Box');

    $p->panel('Fruit', function (PanelBuilder $sp): void {
      $sp->select('Fruit')->default('apple')->options([
        'apple' => 'Apple',
        'pear' => 'Pear',
        'plum' => 'Plum',
      ]);
    });
    $p->panel('Vegetables', function (PanelBuilder $sp): void {
      $sp->select('Vegetables')->multiple()->default(['carrot'])->options([
        'carrot' => 'Carrot',
        'leek' => 'Leek',
        'tomato' => 'Tomato',
      ]);
    });
    $p->panel('Herbs', function (PanelBuilder $sp): void {
      $sp->confirm('Herb bundle?')->default(TRUE);
    });
    $p->panel('Delivery', function (PanelBuilder $sp): void {
      $sp->toggle('Slot')->default('morning')->options([
        'morning' => 'Morning',
        'afternoon' => 'Afternoon',
      ]);
    });
    $p->panel('Ripeness', function (PanelBuilder $sp): void {
      $sp->toggle('Ripeness')->default('ripe')->options([
        'ripe' => 'Ripe',
        'unripe' => 'Unripe',
      ]);
    });
    $p->panel('Freshness', function (PanelBuilder $sp): void {
      $sp->rating('Freshness')->default(4)->min(1)->max(5);
    });

    $p->markup('Crates are weighed at the bench.');
  });

try {
  // The capped height keeps the frame shorter than the grid on every terminal,
  // so the grid always scrolls. Normal spacing draws no blank row between
  // blocks.
  $answers = (new Tui($form))
    ->theme(ThemeName::Default)->option(ThemeOption::Border, Border::Rounded)->option(ThemeOption::Spacing, Spacing::Normal)->option(ThemeOption::MaxHeight, 11)
    ->clearOnExit(FALSE)
    ->run();
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
catch (CollectException $exception) {
  fwrite(STDERR, $exception->getMessage() . PHP_EOL);
  exit(1);
}

// The offset arranges drawing and nothing else, so the answers read exactly as
// they would in a frame with room for the whole grid.
echo $answers->toSummary() . PHP_EOL;
