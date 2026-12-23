<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Capability\RowSelectionCapableInterface;
use DrevOps\PhpTui\Block\Capability\RowSelectionCapableTrait;
use DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface;
use DrevOps\PhpTui\Theme\ThemeInterface;

/**
 * A grid whose rows are replaced between frames, with 1 selected row.
 *
 * Each row is addressed by a key, so the selection is a key rather than a
 * position: replacing the rows keeps it on the row with the same key wherever
 * that row now sits.
 *
 * The block takes no focus and binds no key. The selection is moved by the
 * code holding the block.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Table extends AbstractBlock implements RowSelectionCapableInterface {

  use RowSelectionCapableTrait;

  /**
   * The header cells and body rows, coerced to strings.
   */
  protected TableSpec $spec;

  /**
   * Construct a table block.
   *
   * @param string $id
   *   The id it is addressed by.
   * @param list<mixed> $headers
   *   The header cells; empty draws the grid with no header row.
   */
  public function __construct(
    protected string $id,
    array $headers = [],
  ) {
    $this->spec = new TableSpec($headers, []);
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
   * @param list<mixed> $headers
   *   The header cells; empty draws the grid with no header row.
   *
   * @return static
   *   The block.
   */
  public function headers(array $headers): static {
    $this->spec = new TableSpec($headers, $this->spec->rows);

    return $this;
  }

  /**
   * The header cells.
   *
   * @return list<string>
   *   The cells, empty when the grid has no header row.
   */
  public function headerCells(): array {
    return $this->spec->headers;
  }

  /**
   * Replace every body row.
   *
   * The selection stays on the row with the same key. When that key is gone,
   * it moves to the row now at the position the selected row held, or to the
   * last row when fewer remain; with no rows left nothing is selected.
   *
   * @param array<int|string,list<mixed>> $rows
   *   The rows keyed by row key, in the order they are drawn.
   *
   * @return static
   *   The block.
   */
  public function rows(array $rows): static {
    // Built before the keys are replaced, so a malformed row leaves the
    // selection on the row it is drawn on.
    $spec = new TableSpec($this->spec->headers, array_values($rows));
    $this->rekey(array_keys($rows));
    $this->spec = $spec;

    return $this;
  }

  /**
   * The body rows, keyed by row key.
   *
   * @return array<string,list<string>>
   *   The rows in the order they are drawn.
   */
  public function rowCells(): array {
    $rows = [];

    foreach ($this->keys as $index => $key) {
      $rows[$key] = $this->spec->rows[$index];
    }

    return $rows;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $pieces = $this->elements($theme, PrimitiveElementsInterface::class, 'a table');

    // An unselected grid still passes an index, so the selector gutter stays
    // in place and the grid does not shift when a row is selected.
    return implode("\n", $pieces->renderTable($this->spec->headers, $this->spec->rows, $this->position() ?? -1));
  }

}
