<?php

/**
 * @file
 * Key bindings: a hint line chosen while the form runs.
 *
 * A hint provider receives the hints the footer would show and returns the
 * ones to show instead, on every frame. Here "w" switches the screen between
 * the basket and the scale, and the hint line follows: the basket offers
 * "weigh", the scale offers "go back to the basket". A hint that names a
 * command shows the command's own key, and drops out while a field is open.
 *
 * Usage:
 *   php playground/10-key-bindings-hints.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

$form = Form::create('Market order')
  ->panel('Order', function (PanelBuilder $p): void {
    $p->text('Order name')->default('Weekly');
    $p->select('Basket')->multiple()->options([
      'apple' => 'Apple',
      'carrot' => 'Carrot',
      'pear' => 'Pear',
    ]);
  });

$view = 'basket';
$weighings = 0;

// Flip between the basket and the scale.
$weigh = new Command('weigh', function () use (&$view, &$weighings): void {
  $view = $view === 'basket' ? 'scale' : 'basket';
  $weighings += $view === 'scale' ? 1 : 0;
}, 'w');

try {
  $answers = (new Tui($form))
    ->keys('default', [$weigh])
    ->hints(function (array $hints) use (&$view, $weigh): array {
      // Keep the panel's own keys while on the basket.
      if ($view === 'basket') {
        return [...$hints, new Hint('weigh', $weigh)];
      }

      return [new Hint('go back to the basket', $weigh), new Hint('quit', Action::Quit)];
    })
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

echo $answers->toSummary() . PHP_EOL;
echo sprintf('Weighings: %d', $weighings) . PHP_EOL;
