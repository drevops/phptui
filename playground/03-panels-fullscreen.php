<?php

/**
 * @file
 * Fullscreen: the panel browser stretched to the whole terminal screen.
 *
 * Fullscreen is a facade switch (->fullscreen()), and the frame fills the
 * terminal unless a cap keeps it smaller. A pair of theme options places a
 * capped frame: 'halign' (an HAlign case) for one that 'max_width' keeps
 * narrower, and 'valign' (a VAlign case) for one that 'max_height' keeps
 * shorter. The --max-width, --halign and --valign flags set these options. The
 * height has no cap here, so --valign does not move the frame.
 *
 * Below 'min_width' / 'min_height' (the width is measured from the form's own
 * content unless set) the TUI shows a resize notice instead of a broken
 * layout. The form arranges its panels with ->layout(1, 2), so the stretched
 * screen shows the grid the layout example walks through.
 *
 * Usage:
 *   php playground/03-panels-fullscreen.php                 # uncapped
 *   php playground/03-panels-fullscreen.php --max-width=60  # centered
 *   php playground/03-panels-fullscreen.php --max-width=60 --halign=left
 *   php playground/03-panels-fullscreen.php --max-width=60 --halign=right
 */

declare(strict_types=1);

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\HAlign;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\VAlign;
use DrevOps\PhpTui\Tui;

require __DIR__ . '/../vendor/autoload.php';

$options = getopt('', ['halign::', 'valign::', 'max-width::']);
$max_width = array_key_exists('max-width', $options) && is_numeric($options['max-width']) ? (int) $options['max-width'] : 0;
$across = is_string($options['halign'] ?? NULL) ? $options['halign'] : '';
$down = is_string($options['valign'] ?? NULL) ? $options['valign'] : '';

// An alignment is one of a fixed set, so a flag is read straight into the case
// that names it, and one nobody offers is refused by name here rather than
// reaching the theme as a string it would have to vet.
$halign = $across === '' ? HAlign::Center : HAlign::tryFrom($across) ?? throw new InvalidArgumentException('Unknown --halign: use left, center or right.');
$valign = $down === '' ? VAlign::Middle : VAlign::tryFrom($down) ?? throw new InvalidArgumentException('Unknown --valign: use top, middle or bottom.');

$form = Form::create('Market stall')
  ->layout(1, 2)
  ->buttons(TRUE, 'Place order', 'Cancel')
  ->panel('Summary', function (PanelBuilder $p): void {
    $p->description('The order at a glance.');
    $p->text('Order name')->default('Weekly Box')->required();
  })
  ->panel('Produce', function (PanelBuilder $p): void {
    $p->layout(2);
    $p->panel('Fruit', function (PanelBuilder $sp): void {
      $sp->select('Fruit')->default('apple')->options([
        'apple' => 'Apple',
        'banana' => 'Banana',
        'cherry' => 'Cherry',
      ]);
    });
    $p->panel('Vegetables', function (PanelBuilder $sp): void {
      $sp->select('Vegetables')->multiple()->default(['carrot'])->options([
        'carrot' => 'Carrot',
        'tomato' => 'Tomato',
        'spinach' => 'Spinach',
      ]);
    });
  })
  ->panel('Delivery', function (PanelBuilder $p): void {
    $p->confirm('Gift wrap?')->default(FALSE);
  });

try {
  // A bad option value throws at startup, not mid-session.
  $answers = (new Tui($form))
    ->theme(ThemeName::Default)->option(ThemeOption::Border, Border::Rounded)->option(ThemeOption::HAlign, $halign)->option(ThemeOption::VAlign, $valign)->option(ThemeOption::MaxWidth, $max_width)
    ->fullscreen()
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

// The summary groups the answers by panel with provenance badges.
echo $answers->toSummary() . PHP_EOL;
