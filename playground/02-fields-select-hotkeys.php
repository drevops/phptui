<?php

/**
 * @file
 * Select field with hotkeys: a bracketed letter selects its option.
 *
 * With ->hotkeys() on, the first bracketed letter or digit in a label is that
 * option's key: press "c" to take Cherry without arrowing to it. A multiple
 * select toggles the option instead. The labels are drawn as written, so the
 * brackets show which key is which.
 *
 * Usage:
 *   php playground/02-fields-select-hotkeys.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

$form = Form::create('Select hotkeys')
  ->panel('Select', function (PanelBuilder $p): void {
    $p->select('Fruit')->hotkeys()->default('apple')->options([
      'apple' => '[A]pple',
      'banana' => '[B]anana',
      'cherry' => '[C]herry',
      'fig' => 'Fi[g]',
    ]);

    $p->select('Basket')->multiple()->hotkeys()->options([
      'carrot' => '[C]arrot',
      'potato' => '[P]otato',
      'tomato' => '[T]omato',
    ]);
  });

try {
  // Interactive on a terminal; resolved from the defaults when piped.
  echo (new Tui($form))->run()->toJson() . PHP_EOL;
}
catch (InterruptException) {
  // Leave quietly on Ctrl-C.
  exit(130);
}
