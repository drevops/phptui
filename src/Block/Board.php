<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;

/**
 * Lines of plain text, styled text and marks, aligned with no borders.
 *
 * Rows line their cells up in columns with every other row and pair of the
 * board. A pair draws a row, then a divider and parts beside it, with every
 * pair's divider in one column. A spread puts parts at the left of the frame
 * and parts against its right edge, and a rule spans the frame. Every line is
 * cut to the content width.
 *
 * The block owns the order and the spacing. The theme draws each part, so
 * colour, weight and glyph follow the display mode.
 *
 * Text parts are sanitized and their line breaks folded to spaces, so text
 * read from outside cannot move the cursor, restyle the screen or break a
 * column.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Board extends AbstractBlock {

  /**
   * The spaces between two columns.
   */
  public const int GAP = 2;

  /**
   * The entries, in the order they are drawn.
   *
   * A row holds its cells, a pair its cells then the parts beside the
   * divider, a spread its left parts then its right parts, and a line its one
   * run of parts.
   *
   * @var list<array{0: \DrevOps\PhpTui\Block\BoardItem, 1: list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>}>
   */
  protected array $items = [];

  /**
   * The frame every spinner on the board is drawn at.
   */
  protected int $frame = 0;

  /**
   * Construct a board block.
   *
   * @param string $id
   *   The id it is addressed by.
   */
  public function __construct(protected string $id) {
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
   * Remove every entry.
   *
   * @return static
   *   The block.
   */
  public function clear(): static {
    $this->items = [];

    return $this;
  }

  /**
   * Add a rule across the frame.
   *
   * @return static
   *   The block.
   */
  public function rule(): static {
    $this->items[] = [BoardItem::Rule, []];

    return $this;
  }

  /**
   * Add a line of parts drawn one after another with nothing between them.
   *
   * @param string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner ...$parts
   *   The parts.
   *
   * @return static
   *   The block.
   */
  public function line(string|Styled|MarkInterface|Spinner ...$parts): static {
    $this->items[] = [BoardItem::Line, [array_values($parts)]];

    return $this;
  }

  /**
   * Add a row of cells aligned in columns with the other rows and pairs.
   *
   * @param array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner ...$cells
   *   The cells. A list draws its parts in one cell, a space apart.
   *
   * @return static
   *   The block.
   */
  public function row(array|string|Styled|MarkInterface|Spinner ...$cells): static {
    $this->items[] = [BoardItem::Row, self::cells(array_values($cells))];

    return $this;
  }

  /**
   * Add a row, then a divider and parts beside it.
   *
   * The left cells align in columns with every row and pair of the board,
   * and every pair's divider stands in the same column.
   *
   * @param array<int|string, array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $left
   *   The cells left of the divider; none leaves the space blank.
   * @param array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $right
   *   The parts right of the divider, a space apart.
   *
   * @return static
   *   The block.
   */
  public function pair(array $left, array $right): static {
    $this->items[] = [BoardItem::Pair, [...self::cells(array_values($left)), array_values($right)]];

    return $this;
  }

  /**
   * Add parts at the left of the frame and parts against its right edge.
   *
   * @param array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $left
   *   The parts at the left, cut to leave room for the right.
   * @param array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $right
   *   The parts at the right.
   *
   * @return static
   *   The block.
   */
  public function spread(array $left, array $right): static {
    $this->items[] = [BoardItem::Spread, [array_values($left), array_values($right)]];

    return $this;
  }

  /**
   * Set the frame every spinner on the board is drawn at.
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
   * The entries, in the order they are drawn.
   *
   * @return list<array{0: \DrevOps\PhpTui\Block\BoardItem, 1: list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>}>
   *   Each entry's kind and its runs of parts.
   */
  public function items(): array {
    return $this->items;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $elements = $this->elements($theme, BoardElementsInterface::class, 'a board');
    $width = max(1, $theme->contentWidth());

    // Each part is drawn once, so the columns are measured on the same text
    // that is laid out. The width ignores escapes, so styling cannot shift a
    // column.
    $drawn = [];

    foreach ($this->items as [$kind, $runs]) {
      $separator = $kind === BoardItem::Row || $kind === BoardItem::Pair ? ' ' : '';
      $drawn[] = [$kind, array_map(fn(array $parts): string => $this->draw($elements, $parts, $separator), $runs)];
    }

    $widths = self::widths($drawn);
    $pair_width = self::pairWidth($drawn, $widths);
    $lines = [];

    foreach ($drawn as [$kind, $cells]) {
      $line = match ($kind) {
        BoardItem::Rule => $elements->boardRule(),
        BoardItem::Line => $cells[0],
        BoardItem::Row => self::rowLine($cells, $widths),
        BoardItem::Pair => self::pairLine($cells, $widths, $pair_width, $elements->boardDivider()),
        BoardItem::Spread => self::spreadLine($cells[0], $cells[1], $width),
      };

      $lines[] = Ansi::slice($line, $width);
    }

    return implode("\n", $lines);
  }

  /**
   * Turn each cell into a list of parts.
   *
   * @param list<array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $cells
   *   The cells.
   *
   * @return list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>
   *   The cells as lists.
   */
  protected static function cells(array $cells): array {
    return array_map(static fn(array|string|Styled|MarkInterface|Spinner $cell): array => is_array($cell) ? array_values($cell) : [$cell], $cells);
  }

  /**
   * Draw a run of parts through the theme.
   *
   * @param \DrevOps\PhpTui\Block\Element\BoardElementsInterface $elements
   *   The theme.
   * @param list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $parts
   *   The parts.
   * @param string $separator
   *   What goes between two parts.
   *
   * @return string
   *   The drawn parts, joined.
   */
  protected function draw(BoardElementsInterface $elements, array $parts, string $separator): string {
    $texts = [];

    foreach ($parts as $part) {
      $text = match (TRUE) {
        is_string($part) => $elements->boardText(self::clean($part)),
        $part instanceof Styled => $elements->boardText(self::clean($part->text), $part->tone, $part->isStrong),
        $part instanceof Spinner => $elements->boardSpinner($this->frame),
        default => $elements->boardMark(self::clean($part->glyph()->glyph), self::clean($part->glyph()->ascii), $part->tone()),
      };

      // A mark with no stand-in in ASCII would otherwise leave a doubled
      // separator. A plain string is kept, so an empty one can still pad.
      if (!is_string($part) && Ansi::width($text) === 0) {
        continue;
      }

      $texts[] = $text;
    }

    return implode($separator, $texts);
  }

  /**
   * Sanitize text and fold its line breaks and tabs to spaces.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   Text that draws on one line at its counted width.
   */
  protected static function clean(string $text): string {
    return str_replace(["\n", "\t"], ' ', Ansi::sanitize($text));
  }

  /**
   * Measure the columns of the rows and of the left side of the pairs.
   *
   * @param list<array{0: \DrevOps\PhpTui\Block\BoardItem, 1: list<string>}> $drawn
   *   The entries, drawn.
   *
   * @return array<int,int>
   *   The width of each column, by position.
   */
  protected static function widths(array $drawn): array {
    $widths = [];

    foreach ($drawn as [$kind, $cells]) {
      if ($kind === BoardItem::Pair) {
        array_pop($cells);
      }
      elseif ($kind !== BoardItem::Row) {
        continue;
      }

      foreach ($cells as $column => $cell) {
        $widths[$column] = max($widths[$column] ?? 0, Ansi::width($cell));
      }
    }

    return $widths;
  }

  /**
   * Measure the left side of the pairs.
   *
   * @param list<array{0: \DrevOps\PhpTui\Block\BoardItem, 1: list<string>}> $drawn
   *   The entries, drawn.
   * @param array<int,int> $widths
   *   The width of each column.
   *
   * @return int
   *   The width of the columns the widest pair fills, with the gaps between
   *   them.
   */
  protected static function pairWidth(array $drawn, array $widths): int {
    $columns = 0;

    foreach ($drawn as [$kind, $cells]) {
      if ($kind === BoardItem::Pair) {
        $columns = max($columns, count($cells) - 1);
      }
    }

    $width = 0;

    for ($column = 0; $column < $columns; $column++) {
      $width += $widths[$column] ?? 0;
    }

    return $width + max(0, $columns - 1) * self::GAP;
  }

  /**
   * Draw a row: each cell padded to its column, trailing spaces trimmed.
   *
   * @param list<string> $cells
   *   The drawn cells.
   * @param array<int,int> $widths
   *   The width of each column.
   *
   * @return string
   *   The line.
   */
  protected static function rowLine(array $cells, array $widths): string {
    $line = '';
    $last = count($cells) - 1;

    foreach ($cells as $column => $cell) {
      $pad = $column < $last ? max(0, ($widths[$column] ?? 0) - Ansi::width($cell)) + self::GAP : 0;
      $line .= $cell . str_repeat(' ', $pad);
    }

    return rtrim($line, ' ');
  }

  /**
   * Draw a pair: its row padded to the widest pair, the divider, its parts.
   *
   * @param list<string> $cells
   *   The drawn cells of the row, then the drawn parts right of the divider.
   * @param array<int,int> $widths
   *   The width of each column.
   * @param int $pair_width
   *   The width of the left side of the widest pair.
   * @param string $divider
   *   The drawn divider.
   *
   * @return string
   *   The line, trailing spaces trimmed.
   */
  protected static function pairLine(array $cells, array $widths, int $pair_width, string $divider): string {
    $right = (string) array_pop($cells);
    $left = self::rowLine($cells, $widths);
    $pad = max(0, $pair_width - Ansi::width($left)) + self::GAP;

    return rtrim($left . str_repeat(' ', $pad) . $divider . ' ' . $right, ' ');
  }

  /**
   * Draw parts at the left of the frame and parts against its right edge.
   *
   * @param string $left
   *   The drawn left parts, cut to leave a gap before the right ones.
   * @param string $right
   *   The drawn right parts.
   * @param int $width
   *   The width of the frame.
   *
   * @return string
   *   The line.
   */
  protected static function spreadLine(string $left, string $right, int $width): string {
    $left = Ansi::slice($left, max(0, $width - Ansi::width($right) - self::GAP));

    // Ansi::alignRight() keeps 1 space even with nothing at the left, which
    // would push a right run that fills the frame past its edge.
    if (Ansi::width($left) === 0) {
      return str_repeat(' ', max(0, $width - Ansi::width($right))) . $right;
    }

    return Ansi::alignRight($left, $right, $width);
  }

}
