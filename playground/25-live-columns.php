<?php

/**
 * @file
 * Live columns: 2 lists side by side under a full-width header.
 *
 * An inline sub-panel draws its 2-column layout in place, between a board
 * pinned above it and a note packed below it. The left column lists pallets
 * with their crates nested under them and is as wide as its widest line, and
 * the right column lists the stalls behind a divider with a space each side.
 * "j" and "k" move the crate selection, "n" and "p" move the stall
 * selection, and each column scrolls to keep its own selection in sight.
 * The header's left side is cut with an ellipsis when the terminal is too
 * narrow for it.
 *
 * Usage:
 *   php playground/25-live-columns.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\TwoColumnLayout;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Theme\Tone;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

$fruit = ['Apple', 'Apricot', 'Banana', 'Cherry', 'Grape', 'Lemon', 'Mango', 'Melon', 'Orange', 'Peach', 'Pear', 'Plum'];

// Each pallet holds 3 crates. The crate being weighed spins, and each one
// takes 4 ticks.
$crates = static function (int $count) use ($fruit): array {
  $current = intdiv($count, 4) % (count($fruit) * 3);
  $rows = [];
  $parents = [];

  foreach ($fruit as $index => $name) {
    $pallet = strtolower($name);
    $rows[$pallet] = [Styled::strong($name), Styled::muted('pallet')];

    foreach (range(1, 3) as $crate) {
      $place = $index * 3 + $crate - 1;
      $key = $pallet . '-' . $crate;
      $status = match (TRUE) {
        $place < $current => 'packed',
        $place === $current => [new Spinner(), Styled::strong('weighing', Tone::Accent)],
        default => Styled::muted('queued'),
      };
      $rows[$key] = [sprintf('Crate %02d', $place), $status];
      $parents[$key] = $pallet;
    }
  }

  return [$rows, $parents];
};

$stalls = [];

foreach ($fruit as $index => $name) {
  $stalls[strtolower($name)] = [sprintf('Stall %02d', $index + 1), $name];
}

[$rows, $parents] = $crates(0);
$left = (new Listing('crates', [Styled::strong('CRATE'), Styled::strong('STATUS')]))->rows($rows, $parents)->select('apple');
$right = (new Listing('stalls', [Styled::strong('STALL'), Styled::strong('FRUIT')]))->rows($stalls)->select('apple');

$columns = (new Panel('columns', 'Columns'))->layout(new TwoColumnLayout())->inline();
$columns->in(RegionName::Left)->content()->scrolls()->pad(BorderSide::RIGHT)->add($left);
$columns->in(RegionName::Right)->scrolls()->border(BorderSide::LEFT, Border::Line)->pad(BorderSide::LEFT)->add($right);

$header = (new Board('header'))->spread(['Packing bench: weighing every crate before the noon market'], ['bench 4'])->rule();

$form = Form::create('Packing bench')
  ->panel('Crates', function (PanelBuilder $p) use ($header, $columns): void {
    $p->pin($header);
    $p->add($columns);
    $p->tail(new Markup('note', 'Crates leave at noon.'));
  });

$tui = (new Tui($form))
  ->keys('default', [
    new Command('crate down', static function (Answers $answers) use ($left): void {
      $left->move(1);
    }, 'j'),
    new Command('crate up', static function (Answers $answers) use ($left): void {
      $left->move(-1);
    }, 'k'),
    new Command('stall down', static function (Answers $answers) use ($right): void {
      $right->move(1);
    }, 'n'),
    new Command('stall up', static function (Answers $answers) use ($right): void {
      $right->move(-1);
    }, 'p'),
  ])
  ->live(function (int $count) use ($crates, $left): void {
    [$rows, $parents] = $crates($count);
    $left->rows($rows, $parents)->frame($count);
  }, 250);

try {
  // Interactive on a terminal; headless otherwise, where nothing ticks.
  echo $tui->run()->toJson() . PHP_EOL;
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
