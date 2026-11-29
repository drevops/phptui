<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Element\LegendElementsInterface;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\ScopedKeyMap;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The keys that apply to the current focus.
 *
 * The legend changes as focus moves, so an open field lists different keys
 * from the panel around it.
 *
 * A key written both where it is bound and where it is advertised can
 * diverge, so a legend is built from the bindings and never by hand. It takes
 * the map a key press resolves against and the fragments naming what those
 * keys do, and reads the glyphs from the map.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Legend extends AbstractBlock {

  /**
   * The bindings the keys are read out of, once it has some.
   */
  protected ?ScopedKeyMap $keyMap = NULL;

  /**
   * What the bound keys do, in the order they are advertised.
   *
   * @var list<\DrevOps\PhpTui\Input\Hint>
   */
  protected array $hints = [];

  /**
   * Advertise whatever a set of bindings makes live.
   *
   * @param \DrevOps\PhpTui\Input\ScopedKeyMap $keys
   *   The bindings a key press resolves against.
   * @param \DrevOps\PhpTui\Input\Hint ...$hints
   *   What those keys do, each naming the actions whose keys illustrate it.
   *
   * @return static
   *   The block.
   */
  public function advertise(ScopedKeyMap $keys, Hint ...$hints): static {
    $this->clear();
    $this->keyMap = $keys;
    $this->hints = array_values($hints);

    return $this;
  }

  /**
   * Clear every key advertised so far.
   *
   * @return static
   *   The block.
   */
  public function clear(): static {
    $this->keyMap = NULL;
    $this->hints = [];

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $elements = $this->elements($theme, LegendElementsInterface::class, 'a legend');
    $separator = ' ' . $elements->legendSeparator() . ' ';
    $joint = Ansi::width($separator);
    $parts = [];

    foreach ($this->written($theme) as $entry) {
      $does = Translator::t('to @action', ['@action' => Translator::t($entry['does'])]);
      $part = $elements->legendKey($entry['key']) . ' ' . $elements->legendDescription($does);
      $parts[] = ['part' => $part, 'width' => Ansi::width($part), 'kept' => $entry['kept']];
    }

    // A hint cut mid-word reads as a different word, so whole hints are
    // dropped. At least 1 hint is drawn at any frame width.
    while (count($parts) > 1 && self::width($parts, $joint) > $theme->contentWidth()) {
      array_splice($parts, self::dropped($parts), 1);
    }

    return implode($separator, array_column($parts, 'part'));
  }

  /**
   * The width of the entries joined into 1 line.
   *
   * @param list<array{part:string,width:int,kept:bool}> $parts
   *   The entries.
   * @param int $joint
   *   The width of the separator between 2 entries.
   *
   * @return int
   *   The width.
   */
  protected static function width(array $parts, int $joint): int {
    return array_sum(array_column($parts, 'width')) + $joint * (count($parts) - 1);
  }

  /**
   * The position of the entry to drop when the line is too wide.
   *
   * @param non-empty-list<array{part:string,width:int,kept:bool}> $parts
   *   The entries.
   *
   * @return int
   *   The last entry that is not kept, or the last entry when every one is.
   */
  protected static function dropped(array $parts): int {
    for ($i = count($parts) - 1; $i >= 0; $i--) {
      if (!$parts[$i]['kept']) {
        return $i;
      }
    }

    return count($parts) - 1;
  }

  /**
   * The entries to draw, 1 per fragment the bindings can illustrate.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme, which defines how a key is written.
   *
   * @return list<array{key:string,does:string,kept:bool}>
   *   The entries.
   */
  protected function written(ThemeInterface $theme): array {
    $out = [];

    foreach ($this->hints as $hint) {
      $glyphs = $this->glyphs($theme, $hint);

      // A fragment with no bound key is dropped, so no label is drawn without
      // a key in front of it.
      if ($glyphs === '') {
        continue;
      }

      $out[] = ['key' => $glyphs, 'does' => $hint->label, 'kept' => $hint->isKept()];
    }

    return $out;
  }

  /**
   * The keys illustrating 1 fragment, as the theme writes them.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Input\Hint $hint
   *   The fragment.
   *
   * @return string
   *   The keys, empty when none of its actions or commands is bound here and
   *   it names no key of its own.
   */
  protected function glyphs(ThemeInterface $theme, Hint $hint): string {
    $glyphs = [];

    foreach ($hint->actions as $action) {
      $key = $this->keyMap?->primary($action);

      if ($key instanceof Key) {
        // A named key is passed as its name and a typed key as what it
        // writes, so the theme receives no input-layer key object.
        $glyphs[] = $theme->keyGlyph($key->name ?? $key->labelText());
      }
    }

    foreach ($hint->keys as $key) {
      $glyphs[] = $theme->keyGlyph($key->name ?? $key->labelText());
    }

    foreach ($hint->commands as $command) {
      $key = $this->keyMap?->commandKey($command);

      if ($key instanceof Key) {
        $glyphs[] = $theme->keyGlyph($key->name ?? $key->labelText());
      }
    }

    return implode('/', $glyphs);
  }

}
