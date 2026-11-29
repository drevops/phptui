<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Capability\RowSelectionCapableInterface;
use DrevOps\PhpTui\Block\Capability\RowSelectionCapableTrait;
use DrevOps\PhpTui\Block\Capability\TrackCapableInterface;
use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;

/**
 * Rows of plain text, styled text and marks, with 1 selected row.
 *
 * The rows line their cells up in columns with no borders, under an optional
 * header row aligned to the same columns. A gutter before each row carries
 * the selection mark, and the header's gutter is blank.
 *
 * Each row is addressed by a key, so replacing the rows keeps the selection on
 * the row with the same key wherever that row now sits.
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
   * The selection stays on the row with the same key. When that key is gone,
   * it moves to the row now at the position the selected row held, or to the
   * last row when fewer remain; with no rows left nothing is selected.
   *
   * @param array<int|string, array<int|string, array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>> $rows
   *   The cells of each row keyed by row key, in the order they are drawn. A
   *   cell is a part, or a list of parts drawn a space apart.
   *
   * @return static
   *   The block.
   */
  public function rows(array $rows): static {
    $this->rekey(array_keys($rows));
    $this->rows = array_map(static fn(array $cells): array => Cells::parts(array_values($cells)), array_values($rows));

    return $this;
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
    $drawn = [];

    // The header is measured with the rows, so its cells sit over their
    // columns.
    foreach ($this->headers === [] ? $this->rows : [$this->headers, ...$this->rows] as $cells) {
      $drawn[] = array_map(fn(array $parts): string => Cells::draw($elements, $parts, ' ', $this->frame), $cells);
    }

    $widths = Cells::widths($drawn);
    $position = $this->position();
    $lines = [];

    foreach ($drawn as $index => $cells) {
      $row = $this->headers === [] ? $index : $index - 1;
      $gutter = $row < 0 ? str_repeat(' ', Ansi::width($elements->boardSelector(FALSE))) : $elements->boardSelector($row === $position);
      $lines[] = Ansi::slice(rtrim($gutter . ' ' . Cells::line($cells, $widths), ' '), $width);
    }

    return implode("\n", $lines);
  }

}
