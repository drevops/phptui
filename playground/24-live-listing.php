<?php

/**
 * @file
 * Live listing: a long list of crates with a selection kept in sight.
 *
 * A listing block holds 1 row per crate under a header row aligned to the
 * same columns. Every tick turns the spinner beside the crate being weighed
 * and packs the next one. "j" and "k" move the selection, and the panel's
 * content region scrolls to keep the selected row in sight however short the
 * terminal is. A markup pinned above the listing shows the room "fit()" is
 * given, from the first frame and again after each resize, and a note packed
 * at the tail stays below the rows. Both stay in place with the header row
 * while the crates scroll between them.
 *
 * Usage:
 *   php playground/24-live-listing.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Theme\Tone;
use DrevOps\PhpTui\Tui;
use Playground\Marks\CrateMark;

require __DIR__ . '/../vendor/autoload.php';
// The require makes the enum loadable; a real consumer would autoload it.
require __DIR__ . '/marks/CrateMark.php';

$fruit = ['Apple', 'Apricot', 'Banana', 'Cherry', 'Grape', 'Lemon', 'Mango', 'Melon', 'Orange', 'Peach', 'Pear', 'Plum'];

// Each crate takes 4 ticks to weigh, then the next one starts.
$rows = static function (int $count) use ($fruit): array {
  $current = intdiv($count, 4);
  $rows = [];

  foreach ($fruit as $index => $name) {
    $status = match (TRUE) {
      $index < $current => [CrateMark::Packed, 'packed'],
      $index === $current => [new Spinner(), Styled::strong('weighing', Tone::Accent)],
      default => [CrateMark::Queued, Styled::muted('queued')],
    };

    $weight = $index < $current ? sprintf('%d g', 3100 + $index * 350) : Styled::muted('-');
    $rows[strtolower($name)] = [$name, $status, $weight];
  }

  return $rows;
};

$room = new Markup('room', '');
$listing = (new Listing('crates', [Styled::strong('CRATE'), Styled::strong('STATUS'), Styled::strong('WEIGHT')]))->rows($rows(0))->select('apple');

$form = Form::create('Packing bench')
  ->panel('Crates', function (PanelBuilder $p) use ($room, $listing): void {
    $p->pin($room);
    $p->add($listing);
    $p->tail(new Markup('note', 'Crates leave at noon.'));
  });

$tui = (new Tui($form))
  ->keys('default', [
    new Command('down', function (Answers $answers) use ($listing): void {
      $listing->move(1);
    }, 'j'),
    new Command('up', function (Answers $answers) use ($listing): void {
      $listing->move(-1);
    }, 'k'),
  ])
  ->fit(function (Size $size) use ($room): void {
    $room->body(sprintf('%d rows of room, %d columns wide.', $size->rows, $size->columns));
  })
  ->live(function (int $count) use ($rows, $listing): void {
    $listing->rows($rows($count))->frame($count);
  }, 250);

try {
  // Interactive on a terminal; headless otherwise, where nothing ticks.
  echo $tui->run()->toJson() . PHP_EOL;
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
