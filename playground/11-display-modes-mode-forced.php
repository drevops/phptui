<?php

/**
 * @file
 * Forcing the mode: pin the light or dark palette, detection off.
 *
 * An explicit 'mode' option overrides background detection - here the light
 * palette even on a dark terminal; Mode::Dark pins it the other way. The
 * closed set of modes is the Mode enum, so an invalid value cannot compile.
 *
 * Usage:
 *   php playground/11-display-modes-mode-forced.php
 */

declare(strict_types=1);

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

$form = Form::create('Display modes demo')
  ->panel('Appearance', function (PanelBuilder $p): void {
    $p->text('Order name')->default('Weekly');
    $p->select('Fruit')->default('apple')->options([
      'apple' => 'Apple',
      'cherry' => 'Cherry',
      'grape' => 'Grape',
    ]);
    $p->confirm('Organic only?')->default(TRUE);
  });

try {
  // Force the light palette on the default theme; swap in Mode::Dark to pin
  // the dark one.
  $answers = (new Tui($form))->theme(ThemeName::Default)->option(ThemeOption::Mode, Mode::Light)->run();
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
