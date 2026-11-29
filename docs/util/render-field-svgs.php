#!/usr/bin/env php
<?php

/**
 * @file
 * Render the per-field and per-block animated SVGs deterministically.
 *
 * The full-demo montages and panel walkthroughs are recorded from a live pty
 * (see update-assets.php), but these assets are one-block forms that the
 * library's own scripted-keystroke harness drives with no terminal at all. For
 * each of them, in all four glyph and colour display modes, this renders both
 * an animation (every rendered frame captured, laid out into an asciicast and
 * handed to the shared svg-term renderer; the unicode-colour one is the hero
 * README.md and the docs pages embed) and a static screenshot of the opened
 * editor (the four the docs grid shows). The result is reproducible on any
 * machine (and in CI), unlike a pty recording.
 *
 * Dependencies: node, npm (for the svg-term renderer shared with update-assets).
 *
 * Usage:
 * @code
 * php docs/util/render-field-svgs.php            # every spec
 * php docs/util/render-field-svgs.php confirm    # one or more by name
 * php docs/util/render-field-svgs.php markup     # a block, by its own name
 * @endcode
 */

declare(strict_types=1);

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Log;
use DrevOps\PhpTui\Block\MarkInterface;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\Block\Table;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Primitive\ProgressReporter;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\Tone;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once __DIR__ . '/svg-slowdown.php';
require_once __DIR__ . '/svg-light-twin.php';

// Seconds each captured frame is held: a longer beat on the opening frame, an
// even cadence through the interaction, and a rest on the last frame before the
// animation loops.
const HOLD_FIRST = 1.1;
const HOLD_STEP = 0.65;
const HOLD_LAST = 2.2;

// The four glyph and colour display modes, keyed by the filename suffix that
// distinguishes them. Both the animated cards and the static screenshots are
// rendered in every mode. Unicode and colour are the unmarked default.
const DISPLAY_MODES = [
  '' => ['color' => TRUE, 'unicode' => TRUE],
  '-ascii' => ['color' => TRUE, 'unicode' => FALSE],
  '-no-ansi' => ['color' => FALSE, 'unicode' => TRUE],
  '-ascii-no-ansi' => ['color' => FALSE, 'unicode' => FALSE],
];

/**
 * The per-subject forms and the keystrokes that drive them.
 *
 * Each single-block form mirrors its playground/02-* script - same ids,
 * labels, defaults and options - so the rendered cards match the code a
 * reader runs. The keystrokes follow the panel model: Enter drills the hub
 * into the panel, a second Enter opens the field editor, then the
 * field-specific keys exercise it and Enter (or Tab) accepts - the same path
 * a person walks.
 *
 * A spec hands back a factory rather than a form: a run that ends mid-edit
 * leaves its answers on the form it drove, so a form shared between the
 * display modes would open the next one on the last one's value.
 *
 * @param string $tree
 *   The fixture directory the file-picker fields browse.
 *
 * @return array<string, array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, static_keys?: list<string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, subject?: string, live?: \Closure(int, \DrevOps\PhpTui\Screen\Size): void}>
 *   The specs keyed by name. A spec may add "static_keys" when the opened
 *   editor needs a keystroke before its static frame is worth capturing,
 *   "subject" when what it draws is not a field, so its assets carry the name
 *   of what they show rather than a field prefix that would misname it, and
 *   "live" with the tick a scripted Tick runs.
 */
function fieldSpecs(string $tree): array {
  $enter = Key::named(KeyName::Enter);
  $down = Key::named(KeyName::Down);
  $space = Key::named(KeyName::Space);
  $bs = Key::named(KeyName::Backspace);
  $tab = Key::named(KeyName::Tab);
  $left = Key::named(KeyName::Left);
  $right = Key::named(KeyName::Right);
  // Two Enters walk the hub into the panel and open the field editor; the
  // animation then ends inside the editor on the changed value, so the frame
  // stays as narrow as the field itself rather than the full-width panel row.
  $open = [$enter, $enter];
  // A short packing job whose every advance() repaints the row, so the capture
  // holds one frame per filled step as the bar grows.
  $pack = static function (ProgressReporter $reporter): void {
    for ($step = 0; $step < 6; $step++) {
      $reporter->advance();
    }
  };

  return [
    'text' => [
      'form' => static fn(): Form => Form::create('Text field')->panel('Text', 'main', function (PanelBuilder $p): void { $p->text('Item', 'item')->default('Pear')->complete(['Pear', 'Peach', 'Plum']); }),
      'keys' => [...$open, $bs, $bs, $bs, $bs, 'A', 'p', 'p', 'l', 'e'],
      'rows' => 6,
    ],
    'template' => [
      'form' => static fn(): Form => Form::create('Template field')->panel('Template', 'main', function (PanelBuilder $p): void { $p->template('Crate label', 'crate')->pattern('{{orchard}}-{{fruit}}-{{grade}}')->default('valley-pear-a')->slot('orchard', 'Orchard')->slot('fruit', 'Fruit')->slot('grade', 'Grade'); }),
      'keys' => [...$open, $bs, $bs, $bs, $bs, $bs, $bs, 'r', 'i', 'd', 'g', 'e', $tab, $tab, $bs, 'b'],
      'rows' => 7,
    ],
    'number' => [
      'form' => static fn(): Form => Form::create('Number field')->panel('Number', 'main', function (PanelBuilder $p): void { $p->number('Basket weight (g)', 'weight')->default(1200)->min(200)->max(9000)->step(100); }),
      'keys' => [...$open, $bs, $bs, $bs, $bs, '4', '2', '0', '0'],
      'rows' => 6,
    ],
    'rating' => [
      'form' => static fn(): Form => Form::create('Rating field')->panel('Rating', 'main', function (PanelBuilder $p): void { $p->rating('Freshness', 'freshness')->default(4)->captions([1 => 'Poor', 3 => 'Fair', 5 => 'Excellent']); }),
      // Walk down the scale and back, so the animation passes through a
      // captioned point; the static frame rests on that point, since a caption
      // is half of what the field shows.
      'keys' => [...$open, $left, $left, $right, $right],
      'static_keys' => [...$open, $left],
      'rows' => 6,
    ],
    'calendar' => [
      'form' => static fn(): Form => Form::create('Calendar field')->panel('Calendar', 'main', function (PanelBuilder $p): void { $p->calendar('Harvest date', 'harvest')->default('2026-07-15'); }),
      'keys' => [...$open, $down],
      'rows' => 14,
    ],
    'textarea' => [
      'form' => static fn(): Form => Form::create('Textarea field')->panel('Textarea', 'main', function (PanelBuilder $p): void { $p->textarea('Tasting notes', 'notes')->default('Crisp and sweet' . chr(10) . 'Hint of citrus'); }),
      'keys' => [...$open, $enter, 'S', 'l', 'i', 'g', 'h', 't', 'l', 'y', ' ', 't', 'a', 'r', 't'],
      'rows' => 8,
    ],
    'password' => [
      'form' => static fn(): Form => Form::create('Password field')->panel('Password', 'main', function (PanelBuilder $p): void { $p->password('Order code', 'code')->default('melon7'); }),
      'keys' => [...$open, $bs, $bs, $bs, $bs, $bs, $bs, 'g', 'r', 'a', 'p', 'e', '5'],
      'rows' => 6,
    ],
    'select' => [
      'form' => static fn(): Form => Form::create('Select field')->panel('Select', 'main', function (PanelBuilder $p): void { $p->select('Fruit', 'fruit')->default('apple')->options(['apple' => 'Apple', 'banana' => 'Banana', 'cherry' => 'Cherry']); }),
      'keys' => [...$open, $down],
      'rows' => 8,
    ],
    'select-descriptions' => [
      'form' => static fn(): Form => Form::create('Option descriptions')->panel('Select', 'main', function (PanelBuilder $p): void { $p->select('Fruit', 'fruit')->default('apple')->option('apple', 'Apple', description: 'Crisp and sweet, the everyday choice.')->option('banana', 'Banana', description: 'Rich in potassium; ripens off the tree.')->option('cherry', 'Cherry', description: 'Short season; best eaten fresh.'); }),
      'keys' => [...$open, $down],
      'rows' => 12,
    ],
    'select-multiple' => [
      'form' => static fn(): Form => Form::create('MultiSelect field')->panel('MultiSelect', 'main', function (PanelBuilder $p): void { $p->select('Basket', 'basket')->multiple()->default(['apple'])->options(['apple' => 'Apple', 'carrot' => 'Carrot', 'tomato' => 'Tomato']); }),
      'keys' => [...$open, $down, $space],
      'rows' => 8,
    ],
    'select-multiple-limited' => [
      'form' => static fn(): Form => Form::create('Bounded MultiSelect')->panel('MultiSelect', 'main', function (PanelBuilder $p): void { $p->select('Basket', 'basket')->multiple()->minSelections(2)->maxSelections(3)->options(['apple' => 'Apple', 'carrot' => 'Carrot', 'tomato' => 'Tomato']); }),
      'keys' => [...$open, $space, $down, $space],
      'rows' => 11,
    ],
    'reorder' => [
      'form' => static fn(): Form => Form::create('Reorder field')->panel('Reorder', 'main', function (PanelBuilder $p): void { $p->reorder('Basket', 'basket')->options(['apple' => 'Apple', 'carrot' => 'Carrot', 'tomato' => 'Tomato']); }),
      'keys' => [...$open, $space, $down, $space],
      'rows' => 12,
    ],
    'reorder-descriptions' => [
      'form' => static fn(): Form => Form::create('Option descriptions')->panel('Reorder', 'main', function (PanelBuilder $p): void { $p->reorder('Basket', 'basket')->option('apple', 'Apple', description: 'Crisp and sweet, the everyday choice.')->option('carrot', 'Carrot', description: 'Stays crisp for weeks when kept cold.')->option('tomato', 'Tomato', description: 'Best ripened on the vine, never chilled.'); }),
      'keys' => [...$open, $down],
      'rows' => 12,
    ],
    'suggest' => [
      'form' => static fn(): Form => Form::create('Suggest field')->panel('Suggest', 'main', function (PanelBuilder $p): void { $p->suggest('Fruit', 'fruit')->options(['Apple' => 'Apple', 'Apricot' => 'Apricot', 'Banana' => 'Banana', 'Cherry' => 'Cherry', 'Mango' => 'Mango']); }),
      'keys' => [...$open, 'C', 'h', $down],
      'rows' => 10,
    ],
    'suggest-ghost' => [
      'form' => static fn(): Form => Form::create('Ghost text')->panel('Suggest', 'main', function (PanelBuilder $p): void { $p->suggest('Fruit', 'fruit')->options(['Apple' => 'Apple', 'Apricot' => 'Apricot', 'Banana' => 'Banana', 'Cherry' => 'Cherry', 'Mango' => 'Mango'])->ghost(); }),
      // The preview only exists while the query is a prefix of a candidate and
      // nothing is highlighted, so the frames settle on typed text alone.
      'keys' => [...$open, 'A', 'p'],
      'static_keys' => [...$open, 'A', 'p'],
      'rows' => 10,
    ],
    'suggest-descriptions' => [
      'form' => static fn(): Form => Form::create('Option descriptions')->panel('Suggest', 'main', function (PanelBuilder $p): void { $p->suggest('Fruit', 'fruit')->option('Apple', 'Apple', description: 'Crisp and sweet, the everyday choice.')->option('Apricot', 'Apricot', description: 'Small and tart; best when soft.')->option('Banana', 'Banana', description: 'Rich in potassium; ripens off the tree.')->option('Cherry', 'Cherry', description: 'Short season; best eaten fresh.')->option('Mango', 'Mango', description: 'Fragrant and juicy when it yields to a squeeze.'); }),
      'keys' => [...$open, $down],
      'static_keys' => [...$open, $down],
      'rows' => 13,
    ],
    'search' => [
      'form' => static fn(): Form => Form::create('Search field')->panel('Search', 'main', function (PanelBuilder $p): void { $p->search('Vegetable', 'vegetable')->default('carrot')->options(['carrot' => 'Carrot', 'potato' => 'Potato', 'onion' => 'Onion', 'pepper' => 'Pepper']); }),
      'keys' => [...$open, 'o', 'n'],
      'rows' => 10,
    ],
    'search-descriptions' => [
      'form' => static fn(): Form => Form::create('Option descriptions')->panel('Search', 'main', function (PanelBuilder $p): void { $p->search('Vegetable', 'vegetable')->default('carrot')->option('carrot', 'Carrot', description: 'Stays crisp for weeks when kept cold.')->option('potato', 'Potato', description: 'Stores best somewhere cool and dark.')->option('onion', 'Onion', description: 'Sharp raw, sweet once cooked.')->option('pepper', 'Pepper', description: 'Crunchy and bright; sweetest when red.'); }),
      'keys' => [...$open, $down],
      'rows' => 12,
    ],
    'search-multiple' => [
      'form' => static fn(): Form => Form::create('MultiSearch field')->panel('MultiSearch', 'main', function (PanelBuilder $p): void { $p->search('Basket', 'basket')->multiple()->default(['apple'])->options(['apple' => 'Apple', 'banana' => 'Banana', 'carrot' => 'Carrot', 'tomato' => 'Tomato']); }),
      'keys' => [...$open, 't', 'o', $space],
      'rows' => 10,
    ],
    'search-multiple-limited' => [
      'form' => static fn(): Form => Form::create('Bounded MultiSearch')->panel('MultiSearch', 'main', function (PanelBuilder $p): void { $p->search('Basket', 'basket')->multiple()->minSelections(2)->maxSelections(3)->options(['apple' => 'Apple', 'banana' => 'Banana', 'carrot' => 'Carrot', 'tomato' => 'Tomato']); }),
      'keys' => [...$open, $space, $down, $space],
      'rows' => 13,
    ],
    'confirm' => [
      'form' => static fn(): Form => Form::create('Confirm field')->panel('Confirm', 'main', function (PanelBuilder $p): void { $p->confirm('Organic only?', 'organic')->default(TRUE); }),
      'keys' => [...$open, 'n'],
      'rows' => 6,
    ],
    'toggle' => [
      'form' => static fn(): Form => Form::create('Toggle field')->panel('Toggle', 'main', function (PanelBuilder $p): void { $p->toggle('Ripeness', 'ripeness')->default('ripe')->options(['ripe' => 'Ripe', 'unripe' => 'Unripe']); }),
      'keys' => [...$open, 'u'],
      'rows' => 6,
    ],
    'pause' => [
      'form' => static fn(): Form => Form::create('Pause field')->panel('Pause', 'main', function (PanelBuilder $p): void { $p->pause('Review your basket', 'review'); }),
      'keys' => [$enter],
      'rows' => 6,
    ],
    'markup' => [
      'form' => static fn(): Form => Form::create('Markup')->panel('Note', 'main', function (PanelBuilder $p): void {
        $p->note('Fresh produce order', 'intro')->body('A read-only card - the cursor skips it.');
        $p->note('Ready to pack', 'packing')->body('Framed with a border.')->border();
      }),
      'keys' => [$enter],
      'rows' => 14,
      'subject' => 'markup',
    ],
    'markup-markdown' => [
      'form' => static fn(): Form => Form::create('Markdown note')->panel('Note', 'main', function (PanelBuilder $p): void {
        $p->note('Fresh produce order', 'order')->body('Pick what is **ripe** today:' . chr(10) . '- crisp `apples`' . chr(10) . '- sweet *pears*' . chr(10) . 'See the [seasonal guide](https://example.com/guide).')->border();
      }),
      'keys' => [$enter],
      'rows' => 14,
      'options' => ThemeOptions::create()->with(ThemeOption::Markdown, TRUE),
      'subject' => 'markup-markdown',
    ],
    'markup-table' => [
      'form' => static fn(): Form => Form::create('Markup table')->panel('Stock', 'main', function (PanelBuilder $p): void {
        $p->note('Basket contents', 'stock')->body('Everything picked so far:')->table(['Fruit', 'Color', 'In stock'], [
          ['Apple', 'Red', '12'],
          ['Pear', 'Green', '5'],
          ['Plum', 'Purple', '120'],
        ]);
      }),
      'keys' => [$enter],
      'rows' => 16,
      'subject' => 'markup-table',
    ],
    'progress-row' => [
      'form' => static fn(): Form => Form::create('Progress row')->panel('Progress', 'main', function (PanelBuilder $p) use ($pack): void { $p->progress('Packing the box', 'pack')->steps(6)->work($pack); }),
      'keys' => [$enter, $enter],
      'rows' => 6,
      'subject' => 'progress-row',
    ],
    'live-table' => liveTableSpec(),
    'board' => boardSpec(),
    'live-log' => liveLogSpec(),
    'live-listing' => liveListingSpec(),
    'filepicker' => [
      'form' => static fn(): Form => Form::create('File picker field')->panel('File picker', 'main', function (PanelBuilder $p) use ($tree): void { $p->filePicker('Price list', 'price_list')->startIn($tree)->filesOnly()->extensions(['csv'])->maxSize(2097152); }),
      'keys' => [...$open, $down],
      'rows' => 12,
    ],
    'filepicker-multiple' => [
      'form' => static fn(): Form => Form::create('File picker field')->panel('File picker', 'main', function (PanelBuilder $p) use ($tree): void { $p->filePicker('Price lists', 'price_lists')->multiple()->startIn($tree); }),
      'keys' => [...$open, $space, $down, $space],
      'rows' => 10,
    ],
    'filepicker-multiple-limited' => [
      'form' => static fn(): Form => Form::create('File picker field')->panel('File picker', 'main', function (PanelBuilder $p) use ($tree): void { $p->filePicker('Price lists', 'price_lists')->multiple()->minSelections(2)->maxSelections(3)->startIn($tree); }),
      'keys' => [...$open, $space, $down, $space],
      'rows' => 14,
    ],
  ];
}

/**
 * The region the bench layout declares of its own.
 */
enum BenchRegion: string implements RegionNameInterface {

  case Log = 'log';

}

/**
 * A board sized to its rows above a 4-row log that follows its tail.
 */
final class BenchLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Content)->content();
    $this->region(BenchRegion::Log)->fixed(4)->follows();
  }

}

/**
 * The rows of the crates table after a number of weighings, heaviest first.
 *
 * @param int $count
 *   The weighings so far.
 *
 * @return array<string,list<string|int>>
 *   The rows keyed by fruit.
 */
function benchRows(int $count): array {
  $fruit = ['apple' => 'Apple', 'pear' => 'Pear', 'plum' => 'Plum'];
  $weights = ['apple' => 4200, 'pear' => 3100, 'plum' => 2400];
  $crates = ['apple' => 3, 'pear' => 2, 'plum' => 2];
  $keys = array_keys($fruit);

  for ($weighing = 1; $weighing <= $count; $weighing++) {
    $key = $keys[($weighing + 1) % count($keys)];
    $weights[$key] += 1400;
    $crates[$key]++;
  }

  arsort($weights);
  $rows = [];

  foreach ($weights as $key => $grams) {
    $rows[$key] = [$fruit[$key], $crates[$key], $grams];
  }

  return $rows;
}

/**
 * The live table spec: ticks reorder the rows and the selection stays on Pear.
 *
 * @return array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, static_keys: list<\DrevOps\PhpTui\Input\Key>, subject: string, live: \Closure(int, \DrevOps\PhpTui\Screen\Size): void}
 *   The spec.
 */
function liveTableSpec(): array {
  $enter = Key::named(KeyName::Enter);
  // Each display mode builds a fresh form, so the tick reads the table the
  // latest form holds.
  $bench = new \ArrayObject();

  return [
    'form' => static function () use ($bench): Form {
      $table = (new Table('crates', ['Fruit', 'Crates', 'Weight (g)']))->rows(benchRows(0))->select('pear');
      $bench['table'] = $table;

      return Form::create('Live table')->panel('Bench', 'main', static function (PanelBuilder $p) use ($table): void { $p->add($table); });
    },
    'live' => static function (int $count) use ($bench): void { $bench['table']->rows(benchRows($count)); },
    'keys' => [$enter, new Tick(), new Tick(), new Tick()],
    'static_keys' => [$enter],
    'rows' => 10,
    'subject' => 'live-table',
  ];
}

/**
 * The live log spec: every tick writes a weighing and the log follows its end.
 *
 * @return array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, static_keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, subject: string, live: \Closure(int, \DrevOps\PhpTui\Screen\Size): void}
 *   The spec.
 */
function liveLogSpec(): array {
  $enter = Key::named(KeyName::Enter);
  $bench = new \ArrayObject();
  $weighings = ['Apple, 1420 g', 'Pear, 1310 g', 'Plum, 1250 g', 'Cherry, 980 g', 'Peach, 1530 g', 'Apple, 1390 g'];

  return [
    'form' => static function () use ($bench): Form {
      $log = (new Log('weighings', 20))->write('Waiting for the first crate...');
      $bench['log'] = $log;

      return Form::create('Live log')->panel('Bench', 'main', static function (PanelBuilder $p) use ($log): void {
        $p->layout(BenchLayout::class);
        $p->confirm('Organic only?', 'organic')->default(TRUE);
        $p->in(BenchRegion::Log)->add($log);
      });
    },
    'live' => static function (int $count) use ($bench, $weighings): void { $bench['log']->write(sprintf('Crate %d: %s', $count, $weighings[($count - 1) % count($weighings)])); },
    'keys' => [$enter, new Tick(), new Tick(), new Tick(), new Tick(), new Tick(), new Tick()],
    'static_keys' => [$enter, new Tick(), new Tick(), new Tick(), new Tick(), new Tick()],
    'rows' => 8,
    'subject' => 'live-log',
  ];
}

/**
 * The marks the packing board draws beside its crates.
 */
enum CrateMark: string implements MarkInterface {

  case Packed = 'packed';

  case Bruised = 'bruised';

  case Queued = 'queued';

  /**
   * {@inheritdoc}
   */
  public function glyph(): Glyph {
    return match ($this) {
      self::Packed => new Glyph('✓', '+'),
      self::Bruised => new Glyph('✗', 'x'),
      self::Queued => new Glyph('·', '.'),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function tone(): ?Tone {
    return match ($this) {
      self::Packed => Tone::Success,
      self::Bruised => Tone::Error,
      self::Queued => Tone::Muted,
    };
  }

}

/**
 * Fill the packing board as it stands after a number of ticks.
 *
 * Pear finishes weighing on the third tick, and every spinner turns each tick.
 *
 * @param \DrevOps\PhpTui\Block\Board $board
 *   The board.
 * @param int $count
 *   The ticks so far.
 */
function fillBoard(Board $board, int $count): void {
  $is_packed = $count >= 3;
  $pear = $is_packed ? [CrateMark::Packed, 'packed'] : [new Spinner(), 'weighing'];

  $board->clear()->frame($count)
    ->spread(['  ', Styled::strong('PACKING BENCH')], [Styled::muted(sprintf('round %d', $count + 1))])
    ->rule()
    ->pair([Styled::strong('  CRATE'), Styled::strong('STATUS')], [Styled::strong('LAST STEP')])
    ->pair(['  Apple', [CrateMark::Packed, 'packed']], ['Sealed, 4200 g'])
    ->pair(['  Pear', $pear], [$is_packed ? 'Sealed, 3100 g' : Styled::strong('Weighing', Tone::Accent)])
    ->pair(['  Plum', [CrateMark::Bruised, 'bruised']], [new Styled('Sorted out', Tone::Error)])
    ->pair(['  Cherry', [CrateMark::Queued, 'queued']], [Styled::muted('Not started')])
    ->rule()
    ->line('  ', CrateMark::Packed, ' ', $is_packed ? '2 packed' : '1 packed', '   ', CrateMark::Bruised, ' 1 bruised   ', CrateMark::Queued, ' 1 queued');
}

/**
 * The board spec: ticks turn the spinner until Pear is packed.
 *
 * @return array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, static_keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, subject: string, live: \Closure(int, \DrevOps\PhpTui\Screen\Size): void}
 *   The spec.
 */
function boardSpec(): array {
  $enter = Key::named(KeyName::Enter);
  $bench = new \ArrayObject();

  return [
    'form' => static function () use ($bench): Form {
      $board = new Board('bench');
      fillBoard($board, 0);
      $bench['board'] = $board;

      return Form::create('Board')->panel('Bench', 'main', static function (PanelBuilder $p) use ($board): void { $p->add($board); });
    },
    'live' => static function (int $count) use ($bench): void { fillBoard($bench['board'], $count); },
    'keys' => [$enter, new Tick(), new Tick(), new Tick(), new Tick()],
    'static_keys' => [$enter, new Tick()],
    'rows' => 12,
    'subject' => 'board',
  ];
}

/**
 * The rows of the packing listing, 1 crate each.
 *
 * @return array<string, list<string|list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|\DrevOps\PhpTui\Block\Styled>>
 *   The rows keyed by fruit.
 */
function listingRows(): array {
  $rows = [];
  $fruit = ['Apple', 'Apricot', 'Banana', 'Cherry', 'Grape', 'Lemon', 'Mango', 'Melon', 'Orange', 'Peach', 'Pear', 'Plum'];

  foreach ($fruit as $index => $name) {
    $status = match (TRUE) {
      $index < 4 => [CrateMark::Packed, 'packed'],
      $index === 4 => [new Spinner(), Styled::strong('weighing', Tone::Accent)],
      $index === 7 => [CrateMark::Bruised, new Styled('bruised', Tone::Error)],
      default => [CrateMark::Queued, Styled::muted('queued')],
    };

    $rows[strtolower($name)] = [$name, $status, $index < 4 ? sprintf('%d g', 3100 + $index * 350) : Styled::muted('-')];
  }

  return $rows;
}

/**
 * The live listing spec: each tick moves the selection and the region follows.
 *
 * @return array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, static_keys: list<\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, subject: string, live: \Closure(int, \DrevOps\PhpTui\Screen\Size): void}
 *   The spec.
 */
function liveListingSpec(): array {
  $enter = Key::named(KeyName::Enter);
  $bench = new \ArrayObject();

  return [
    'form' => static function () use ($bench): Form {
      $listing = (new Listing('crates', [Styled::strong('CRATE'), Styled::strong('STATUS'), Styled::strong('WEIGHT')]))->rows(listingRows())->select('apple');
      $bench['listing'] = $listing;

      return Form::create('Live listing')->panel('Bench', 'main', static function (PanelBuilder $p) use ($listing): void { $p->add($listing); });
    },
    'live' => static function (int $count) use ($bench): void { $bench['listing']->frame($count)->move(1); },
    'keys' => [$enter, ...array_fill(0, 10, new Tick())],
    'static_keys' => [$enter, ...array_fill(0, 8, new Tick())],
    'rows' => 9,
    'subject' => 'live-listing',
  ];
}

/**
 * Drive one field and write its animated SVG.
 *
 * @param string $name
 *   The spec name.
 * @param array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, live?: \Closure(int, \DrevOps\PhpTui\Screen\Size): void} $spec
 *   The spec.
 * @param string $assets_dir
 *   The output directory.
 * @param string $util_dir
 *   The tooling directory holding the svg-term renderer.
 * @param string $tmp_dir
 *   A scratch directory for the intermediate cast.
 */
function renderField(string $name, array $spec, string $assets_dir, string $util_dir, string $tmp_dir): void {
  $subject = assetSubject($name, $spec);

  foreach (DISPLAY_MODES as $suffix => $mode) {
    // The animated hero cards render at the default look - the padded
    // rounded border every panel demo shares. The border adds a row above
    // and below the content and the padding another one each side.
    $tester = (new TuiTester(($spec['form'])()))
      ->option(ThemeOption::Color, $mode['color'])->option(ThemeOption::Unicode, $mode['unicode'])->option(ThemeOption::Mode, Mode::Dark)
      ->rows($spec['rows'] + 4);

    // A spec's own options join the display mode's, which win where both set one.
    foreach (($spec['options'] ?? ThemeOptions::create())->entries() as [$option, $value]) {
      if (!in_array($option, [ThemeOption::Color, ThemeOption::Unicode, ThemeOption::Mode], TRUE)) {
        $tester->option($option, $value);
      }
    }

    if (isset($spec['live'])) {
      $tester->live($spec['live']);
    }

    $tester->run(...$spec['keys']);

    $frames = splitFrames($tester->output());

    if (count($frames) < 2) {
      throw new \RuntimeException(sprintf('Spec "%s" (%s) produced %d frame(s); an animation needs at least two.', $name, $suffix === '' ? 'default' : $suffix, count($frames)));
    }

    $cast_file = $tmp_dir . '/' . $subject . '-animated' . $suffix . '.cast';
    file_put_contents($cast_file, buildCast($frames, $spec['rows'] + 4));

    // The unmarked mode is the unicode, colour hero README.md embeds; the
    // light twin derives in the same pass.
    $svg_file = $assets_dir . '/' . $subject . '-dark-animated' . $suffix . '.svg';
    renderCast($cast_file, $svg_file, $util_dir);
    file_put_contents($svg_file, slowAnimation((string) file_get_contents($svg_file), ANIMATION_SLOWDOWN));
    deriveLightTwin($svg_file);
  }

  printf("  %s-dark-animated*.svg (4 display modes)\n", $subject);
}

/**
 * The subject a spec's assets are named for.
 *
 * @param string $name
 *   The spec name.
 * @param array{subject?: string} $spec
 *   The spec.
 *
 * @return string
 *   The filename stem the display-mode and motion segments follow.
 */
function assetSubject(string $name, array $spec): string {
  return $spec['subject'] ?? 'field-' . $name;
}

/**
 * Render a spec's static display-mode screenshots.
 *
 * The documentation page shows each field's editor, opened on its default, in
 * all four glyph and colour combinations. Every frame comes from the same
 * scripted open, so the grid stays consistent with itself and with the animated
 * hero above it.
 *
 * @param string $name
 *   The spec name.
 * @param array{form: callable(): \DrevOps\PhpTui\Builder\Form, keys: list<string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick>, rows: int, live?: \Closure(int, \DrevOps\PhpTui\Screen\Size): void} $spec
 *   The spec.
 * @param string $assets_dir
 *   The output directory.
 * @param string $util_dir
 *   The tooling directory holding the svg-term renderer.
 * @param string $tmp_dir
 *   A scratch directory for the intermediate cast.
 */
function renderStaticVariants(string $name, array $spec, string $assets_dir, string $util_dir, string $tmp_dir): void {
  // A gate settles one Enter in and markup is non-interactive, so both open
  // with a single drill into the panel; every other field opens its editor
  // with the hub-into-panel-into-field drill.
  $enter = Key::named(KeyName::Enter);
  $subject = assetSubject($name, $spec);
  $open = in_array($name, ['pause', 'markup', 'markup-markdown', 'markup-table'], TRUE) ? [$enter] : [$enter, $enter];
  // A field whose opened editor shows nothing worth a screenshot until a key
  // is pressed (suggest highlights no row until you arrow into the list)
  // declares the keystrokes its static frame settles on.
  $keys = $spec['static_keys'] ?? $open;
  $clear = Ansi::ESC . '[2J' . Ansi::ESC . '[H';

  foreach (DISPLAY_MODES as $suffix => $mode) {
    // The static screenshots share the default padded rounded border, so
    // the four extra chrome rows join the content budget here too.
    $tester = (new TuiTester(($spec['form'])()))
      ->option(ThemeOption::Color, $mode['color'])->option(ThemeOption::Unicode, $mode['unicode'])->option(ThemeOption::Mode, Mode::Dark)
      ->rows($spec['rows'] + 4);

    // A spec's own options join the display mode's, which win where both set one.
    foreach (($spec['options'] ?? ThemeOptions::create())->entries() as [$option, $value]) {
      if (!in_array($option, [ThemeOption::Color, ThemeOption::Unicode, ThemeOption::Mode], TRUE)) {
        $tester->option($option, $value);
      }
    }

    if (isset($spec['live'])) {
      $tester->live($spec['live']);
    }

    $tester->run(...$keys);

    $frames = splitFrames($tester->output());
    if ($frames === []) {
      throw new \RuntimeException(sprintf('Spec "%s" static "%s" produced no frame.', $name, $suffix === '' ? 'default' : $suffix));
    }

    $frame = $frames[count($frames) - 1];
    $cast = json_encode(['version' => 2, 'width' => castWidth([$frame]), 'height' => $spec['rows'] + 4]) . "\n"
      . json_encode([0.0, 'o', $clear . $frame]) . "\n";
    $cast_file = $tmp_dir . '/' . $subject . '-static' . $suffix . '.cast';
    file_put_contents($cast_file, $cast);

    $svg_file = $assets_dir . '/' . $subject . '-dark-static' . $suffix . '.svg';
    renderCast($cast_file, $svg_file, $util_dir, 0);
    deriveLightTwin($svg_file);
  }
}

/**
 * Split captured output into whole rendered frames.
 *
 * Every frame the panel loop draws is prefixed by the clear-screen sequence, so
 * splitting on it yields one entry per repaint; the leading setup chunk and any
 * blank tail are dropped.
 *
 * @param string $output
 *   The captured terminal output.
 *
 * @return list<string>
 *   The frame byte strings, in order.
 */
function splitFrames(string $output): array {
  $clear = Ansi::ESC . '[2J' . Ansi::ESC . '[H';
  $parts = explode($clear, $output);
  $frames = array_values(array_filter($parts, static fn(string $s): bool => trim(Ansi::strip($s)) !== ''));

  // The in-memory capture stream applies no ONLCR translation, so the frames
  // carry bare line feeds; the emulator needs a carriage return to return to
  // column 0, or every row starts where the last one ended.
  return array_map(static fn(string $frame): string => str_replace("\n", "\r\n", str_replace("\r", '', $frame)), $frames);
}

/**
 * The width in columns the frames need, from the widest visible line.
 *
 * @param list<string> $frames
 *   The frames.
 *
 * @return int
 *   The column count.
 */
function castWidth(array $frames): int {
  $width = 0;

  foreach ($frames as $frame) {
    foreach (explode("\n", str_replace("\r", '', $frame)) as $line) {
      $width = max($width, Ansi::width($line));
    }
  }

  return $width;
}

/**
 * Assemble an asciicast v2 that plays the frames as an animation.
 *
 * @param list<string> $frames
 *   The captured frames.
 * @param int $rows
 *   The terminal height.
 *
 * @return string
 *   The cast file contents.
 */
function buildCast(array $frames, int $rows): string {
  $clear = Ansi::ESC . '[2J' . Ansi::ESC . '[H';
  $lines = [json_encode(['version' => 2, 'width' => castWidth($frames), 'height' => $rows])];

  $last = count($frames) - 1;
  $time = 0.0;
  foreach ($frames as $index => $frame) {
    $lines[] = json_encode([round($time, 3), 'o', $clear . $frame]);
    // The final frame's hold is HOLD_LAST alone, so it does not advance here.
    if ($index < $last) {
      $time += $index === 0 ? HOLD_FIRST : HOLD_STEP;
    }
  }
  // Hold the final frame before the animation loops back to the first.
  $lines[] = json_encode([round($time + HOLD_LAST, 3), 'o', ' ']);

  return implode("\n", $lines) . "\n";
}

/**
 * Render a cast to an SVG with the shared svg-term renderer.
 *
 * @param string $cast_file
 *   The input cast path.
 * @param string $svg_file
 *   The output SVG path.
 * @param string $util_dir
 *   The directory holding svg-term-render.js.
 * @param int|null $at
 *   A timestamp in milliseconds to capture a single static frame, or NULL to
 *   render the whole cast as an animation.
 */
function renderCast(string $cast_file, string $svg_file, string $util_dir, ?int $at = NULL): void {
  // Clear any prior output first, so a failed render leaves no stale file for
  // the caller to mistake for (and re-slow) a fresh one.
  if (is_file($svg_file)) {
    unlink($svg_file);
  }

  $cmd = sprintf(
    'node %s %s %s --line-height 1.1%s 2>&1',
    escapeshellarg($util_dir . '/svg-term-render.js'),
    escapeshellarg($cast_file),
    escapeshellarg($svg_file),
    $at !== NULL ? sprintf(' --at %d', $at) : ''
  );
  $output = shell_exec($cmd);

  if (!file_exists($svg_file) || filesize($svg_file) === 0) {
    throw new \RuntimeException('Failed to render SVG: ' . $svg_file . "\n" . ($output ?? ''));
  }
}

/**
 * Print an informational message unless quietened.
 *
 * @param string $message
 *   The message.
 */
function info(string $message): void {
  if (getenv('SCRIPT_QUIET') !== '1') {
    print $message . PHP_EOL;
  }
}

// Entrypoint.
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
  die('This script can be only ran from the command line.');
}

$util_dir = __DIR__;
$assets_dir = __DIR__ . '/../assets';
$tmp_dir = dirname(__DIR__, 2) . '/.artifacts/tmp/field-svgs';
$tree = dirname(__DIR__, 2) . '/playground/sample-project';

if (!is_dir($tmp_dir)) {
  mkdir($tmp_dir, 0755, TRUE);
}

$specs = fieldSpecs($tree);
$only = array_slice($argv, 1);
$names = $only === [] ? array_keys($specs) : $only;

info('Rendering ' . count($names) . ' animation(s)...');

foreach ($names as $name) {
  if (!isset($specs[$name])) {
    throw new \RuntimeException('Unknown spec: ' . $name);
  }

  renderField($name, $specs[$name], $assets_dir, $util_dir, $tmp_dir);
  renderStaticVariants($name, $specs[$name], $assets_dir, $util_dir, $tmp_dir);
}

info('Done.');
