<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Capability\RowSelectionCapableInterface;
use DrevOps\PhpTui\Block\Capability\RowSelectionCapableTrait;
use DrevOps\PhpTui\Block\Capability\TrackCapableInterface;
use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Rows of plain text, styled text and marks, with 1 selected row.
 *
 * The rows line their cells up in columns with no borders, under an optional
 * header row aligned to the same columns. A gutter before each row carries
 * the selection mark, and the header's gutter is blank.
 *
 * Each row is addressed by a key, so replacing the rows keeps the selection on
 * the row with the same key wherever that row now sits. A row can name a
 * parent row, and is drawn under it behind a guide the theme draws.
 *
 * The block takes no focus and binds no key: the code holding it moves the
 * selection. In a region that scrolls, the selected row is kept in sight, and
 * the header row stays in place when the listing is the first block scrolled.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Listing extends AbstractBlock implements RowSelectionCapableInterface, TrackCapableInterface {

  use RowSelectionCapableTrait;

  /**
   * The cells before the guide of a first-level child row.
   */
  protected const string INDENT = '  ';

  /**
   * The most ancestors a row may have.
   *
   * Every row holds 1 guide piece per ancestor, so an unlimited chain costs the
   * square of its length.
   */
  protected const int MAX_DEPTH = 100;

  /**
   * The header cells, each a list of parts; empty draws no header row.
   *
   * @var list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>
   */
  protected array $headers = [];

  /**
   * The cells of each row, each a list of parts, in the order they are drawn.
   *
   * @var list<list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>>
   */
  protected array $rows = [];

  /**
   * The key of each child row's parent, keyed by the child's key.
   *
   * @var array<string,string>
   */
  protected array $parents = [];

  /**
   * The guide pieces drawn before each row, in the order the rows are drawn.
   *
   * A root row has none. A child row has 1 piece per ancestor below the root,
   * NULL where that ancestor has no later sibling, then its own piece.
   *
   * @var list<list<\DrevOps\PhpTui\Block\Guide|null>>
   */
  protected array $guides = [];

  /**
   * The frame every spinner in the listing is drawn at.
   */
  protected int $frame = 0;

  /**
   * Construct a listing block.
   *
   * @param string $id
   *   The id it is addressed by.
   * @param array<int|string, array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $headers
   *   The header cells; empty draws no header row.
   */
  public function __construct(
    protected string $id,
    array $headers = [],
  ) {
    $this->headers($headers);
  }

  /**
   * The id this block is addressed by.
   *
   * @return string
   *   The id.
   */
  public function id(): string {
    return $this->id;
  }

  /**
   * Set the header cells.
   *
   * @param array<int|string, array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $headers
   *   The header cells: a part, or a list of parts drawn a space apart. Empty
   *   draws no header row.
   *
   * @return static
   *   The block.
   */
  public function headers(array $headers): static {
    $this->headers = Cells::parts(array_values($headers));

    return $this;
  }

  /**
   * The header cells.
   *
   * @return list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>
   *   Each cell's parts, empty when there is no header row.
   */
  public function headerCells(): array {
    return $this->headers;
  }

  /**
   * Replace every row.
   *
   * A child row is drawn straight after its parent, and after the parent's
   * earlier children and their own, so a parent and its children keep the
   * order given among themselves. The theme draws a guide before each child,
   * and the selection moves through the rows in the order they are drawn.
   *
   * The selection stays on the row with the same key. When that key is gone,
   * it moves to the row now at the position the selected row held, or to the
   * last row when fewer remain; with no rows left nothing is selected.
   *
   * @param array<int|string, array<int|string, array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>> $rows
   *   The cells of each row keyed by row key. A cell is a part, or a list of
   *   parts drawn a space apart.
   * @param array<int|string, int|string> $parents
   *   The key of each child row's parent, keyed by the child's key. An entry
   *   for a key that is not among the rows is ignored, so a screen leaving
   *   children out can pass the same map.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a row names a parent that is not among the rows, names itself,
   *   descends from itself, or is nested too deeply.
   */
  public function rows(array $rows, array $parents = []): static {
    // PHP turns a numeric-string key into an integer, so the keys are carried
    // as a list of strings and the rows are only ever looked up by them.
    $keys = array_map(strval(...), array_keys($rows));
    // Built before any state is replaced, so a malformed row leaves the
    // listing as it was.
    $cells = array_map(static fn(array $row): array => Cells::parts(array_values($row)), $rows);
    $this->parents = $this->parentage($keys, $parents);
    $order = $this->order($keys);
    $children = $this->children($order);

    $this->rekey($order);
    $this->rows = array_map(static fn(string $key): array => $cells[$key], $order);
    $this->guides = array_map(fn(string $key): array => $this->guide($key, $children), $order);

    return $this;
  }

  /**
   * The key of a row's parent.
   *
   * @param int|string $key
   *   The row key.
   *
   * @return string|null
   *   The parent's key, or NULL when the row is not a child.
   */
  public function parentOf(int|string $key): ?string {
    return $this->parents[(string) $key] ?? NULL;
  }

  /**
   * The rows, keyed by row key.
   *
   * @return array<string, list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>>
   *   Each row's cells as lists of parts, in the order they are drawn.
   */
  public function rowCells(): array {
    $rows = [];

    foreach ($this->keys as $index => $key) {
      $rows[$key] = $this->rows[$index];
    }

    return $rows;
  }

  /**
   * Set the frame every spinner in the listing is drawn at.
   *
   * @param int $frame
   *   The frame number, which may run past the theme's last frame and wrap.
   *
   * @return static
   *   The block.
   */
  public function frame(int $frame): static {
    $this->frame = $frame;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function trackedLine(): ?int {
    $position = $this->position();

    if ($position === NULL) {
      return NULL;
    }

    return $this->headers === [] ? $position : $position + 1;
  }

  /**
   * {@inheritdoc}
   */
  public function heldLines(): int {
    return $this->headers === [] ? 0 : 1;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $elements = $this->elements($theme, BoardElementsInterface::class, 'a listing');
    $width = max(1, $theme->contentWidth());
    $drawn = $this->headers === [] ? [] : [array_map(fn(array $parts): string => Cells::draw($elements, $parts, ' ', $this->frame), $this->headers)];

    // The guide is part of a child's first cell, so the columns are measured
    // with it and the header is measured with the rows.
    foreach ($this->rows as $index => $cells) {
      $cells = array_map(fn(array $parts): string => Cells::draw($elements, $parts, ' ', $this->frame), $cells === [] ? [[]] : $cells);
      $cells[0] = $this->guidance($elements, $this->guides[$index]) . $cells[0];
      $drawn[] = $cells;
    }

    $widths = Cells::widths($drawn, $width);
    $position = $this->position();
    $ellipsis = $elements->boardEllipsis();
    $lines = [];

    foreach ($drawn as $index => $cells) {
      $row = $this->headers === [] ? $index : $index - 1;
      $gutter = $row < 0 ? str_repeat(' ', Ansi::width($elements->boardSelector(FALSE))) : $elements->boardSelector($row === $position);
      $lines[] = Cells::cut(rtrim($gutter . ' ' . Cells::line($cells, $widths), ' '), $width, $ellipsis);
    }

    return implode("\n", $lines);
  }

  /**
   * Check the parent each row names and keep the ones that apply.
   *
   * @param list<string> $keys
   *   The row keys.
   * @param array<int|string, int|string> $parents
   *   The key of each child row's parent, keyed by the child's key.
   *
   * @return array<string,string>
   *   The parent of each row that has one.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a row names a parent that is not among the rows, descends from
   *   itself, or is nested too deeply.
   */
  protected function parentage(array $keys, array $parents): array {
    $rows = array_fill_keys($keys, TRUE);
    $known = [];

    foreach ($parents as $child => $parent) {
      $child = (string) $child;
      $parent = (string) $parent;

      if (!isset($rows[$child])) {
        continue;
      }

      if (!isset($rows[$parent])) {
        throw new FormException(Translator::t('@subject row "@key" names parent "@parent", which is not among its rows.', [
          '@subject' => $this->selectionSubject(),
          '@key' => $child,
          '@parent' => $parent,
        ]));
      }

      $known[$child] = $parent;
    }

    foreach (array_keys($known) as $child) {
      $seen = [$child => TRUE];
      $at = $child;

      while (isset($known[$at])) {
        $at = $known[$at];

        if (isset($seen[$at])) {
          throw new FormException(Translator::t('@subject row "@key" descends from itself.', [
            '@subject' => $this->selectionSubject(),
            '@key' => $child,
          ]));
        }

        $seen[$at] = TRUE;

        if (count($seen) > self::MAX_DEPTH + 1) {
          throw new FormException(Translator::t('@subject row "@key" is nested more than @max levels deep.', [
            '@subject' => $this->selectionSubject(),
            '@key' => $child,
            '@max' => self::MAX_DEPTH,
          ]));
        }
      }
    }

    return $known;
  }

  /**
   * The children of each parent row, in the order they were given.
   *
   * @param list<string> $keys
   *   The row keys, in the order they were given.
   *
   * @return array<string,list<string>>
   *   The child keys, keyed by the parent's key.
   */
  protected function children(array $keys): array {
    $children = [];

    foreach ($keys as $key) {
      if (isset($this->parents[$key])) {
        $children[$this->parents[$key]][] = $key;
      }
    }

    return $children;
  }

  /**
   * The row keys in the order they are drawn: each parent before its children.
   *
   * @param list<string> $keys
   *   The row keys, in the order they were given.
   *
   * @return list<string>
   *   The keys.
   */
  protected function order(array $keys): array {
    $children = $this->children($keys);
    $order = [];

    foreach ($keys as $key) {
      if (!isset($this->parents[$key])) {
        $this->descend($key, $children, $order);
      }
    }

    return $order;
  }

  /**
   * Add a row and every row under it, depth first.
   *
   * @param string $key
   *   The row key.
   * @param array<string,list<string>> $children
   *   The child keys, keyed by the parent's key.
   * @param list<string> $order
   *   The keys added so far.
   */
  protected function descend(string $key, array $children, array &$order): void {
    $order[] = $key;

    foreach ($children[$key] ?? [] as $child) {
      $this->descend($child, $children, $order);
    }
  }

  /**
   * The guide pieces drawn before a row.
   *
   * @param string $key
   *   The row key.
   * @param array<string,list<string>> $children
   *   The child keys, keyed by the parent's key.
   *
   * @return list<\DrevOps\PhpTui\Block\Guide|null>
   *   1 piece per ancestor below the root, NULL where that ancestor has no
   *   later sibling, then the row's own piece; empty for a root row.
   */
  protected function guide(string $key, array $children): array {
    if (!isset($this->parents[$key])) {
      return [];
    }

    $pieces = [self::endsSiblings($key, $children[$this->parents[$key]]) ? Guide::Last : Guide::Branch];
    $at = $this->parents[$key];

    while (isset($this->parents[$at])) {
      array_unshift($pieces, self::endsSiblings($at, $children[$this->parents[$at]]) ? NULL : Guide::Through);
      $at = $this->parents[$at];
    }

    return $pieces;
  }

  /**
   * Whether a key is the last of its siblings.
   *
   * @param string $key
   *   The key.
   * @param list<string> $siblings
   *   The keys of it and its siblings, in order.
   *
   * @return bool
   *   TRUE when no sibling follows it.
   */
  protected static function endsSiblings(string $key, array $siblings): bool {
    return $siblings[count($siblings) - 1] === $key;
  }

  /**
   * Draw the guide before a row, indented for its depth.
   *
   * @param \DrevOps\PhpTui\Block\Element\BoardElementsInterface $elements
   *   The theme.
   * @param list<\DrevOps\PhpTui\Block\Guide|null> $pieces
   *   The row's guide pieces.
   *
   * @return string
   *   The guide and the space after it; empty for a root row.
   */
  protected function guidance(BoardElementsInterface $elements, array $pieces): string {
    if ($pieces === []) {
      return '';
    }

    // Each level takes 1 cell past the widest piece, so every piece fits its
    // level and the levels stay aligned.
    $step = max(array_map(static fn(Guide $piece): int => Ansi::width($elements->boardGuide($piece)), Guide::cases())) + 1;
    $guide = self::INDENT;

    foreach ($pieces as $piece) {
      $drawn = $piece instanceof Guide ? $elements->boardGuide($piece) : '';
      $guide .= $drawn . str_repeat(' ', max(0, $step - Ansi::width($drawn)));
    }

    return $guide;
  }

}
