<?php

/**
 * @file
 * Board: a packing bench drawn as aligned text and marks with no borders.
 *
 * A board block holds a heading spread across the frame, rules, and 1 pair
 * per crate: the crate and its status left of a divider, its last step right
 * of it. Every tick rebuilds the board, turns the spinner beside the crate
 * being weighed, and packs the next crate. The marks come from an enum of the
 * script's own that implements MarkInterface.
 *
 * Usage:
 *   php playground/23-board.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\MarkInterface;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\Tone;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

/**
 * The marks the bench draws beside a crate.
 */
enum CrateMark: string implements MarkInterface {

  case Packed = 'packed';

  case Queued = 'queued';

  /**
   * {@inheritdoc}
   */
  public function glyph(): Glyph {
    return $this === self::Packed ? new Glyph('✓', '+') : new Glyph('·', '.');
  }

  /**
   * {@inheritdoc}
   */
  public function tone(): ?Tone {
    return $this === self::Packed ? Tone::Success : Tone::Muted;
  }

}

$fruit = ['Apple', 'Pear', 'Plum', 'Cherry', 'Peach'];
$board = new Board('bench');

// Each crate takes 4 ticks to weigh, then the next one starts.
$fill = function (int $count) use ($fruit, $board): void {
  $current = intdiv($count, 4) % (count($fruit) + 1);

  $board->clear()->frame($count)
    ->spread([Styled::strong('PACKING BENCH')], [Styled::muted(sprintf('tick %d', $count))])
    ->rule()
    ->pair([Styled::strong('CRATE'), Styled::strong('STATUS')], [Styled::strong('LAST STEP')]);

  foreach ($fruit as $index => $name) {
    $status = match (TRUE) {
      $index < $current => [CrateMark::Packed, 'packed'],
      $index === $current => [new Spinner(), 'weighing'],
      default => [CrateMark::Queued, 'queued'],
    };
    $step = match (TRUE) {
      $index < $current => 'Sealed',
      $index === $current => Styled::strong('Weighing', Tone::Accent),
      default => Styled::muted('Not started'),
    };

    $board->pair([$name, $status], [$step]);
  }

  $board->rule()->line(CrateMark::Packed, ' ', sprintf('%d of %d packed', min($current, count($fruit)), count($fruit)));
};

$fill(0);

$form = Form::create('Packing station')
  ->panel('Bench', function (PanelBuilder $p) use ($board): void {
    $p->add($board);
  });

$tui = (new Tui($form))->live($fill, 250);

try {
  // Interactive on a terminal; headless otherwise, where nothing ticks.
  echo $tui->run()->toJson() . PHP_EOL;
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
