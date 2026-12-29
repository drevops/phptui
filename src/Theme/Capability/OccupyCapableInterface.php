<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\HAlign;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\VAlign;

/**
 * A theme that says how much of the terminal it takes, and where.
 *
 * 1 interface, not several, because a driver needs the answers together: the
 * anchor, the minimum and maximum size, the border and the spacing.
 *
 * A driver with these values places a frame. A driver without them draws from
 * the top-left corner of the cleared screen, unframed and unspaced.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface OccupyCapableInterface {

  /**
   * Whether the frame takes the whole terminal rather than its own content.
   *
   * @return bool
   *   TRUE when it does.
   */
  public function isFullscreen(): bool;

  /**
   * Where a frame narrower than the terminal sits across it.
   *
   * @return \DrevOps\PhpTui\Theme\HAlign
   *   The anchor.
   */
  public function halign(): HAlign;

  /**
   * Where a frame shorter than the terminal sits down it.
   *
   * @return \DrevOps\PhpTui\Theme\VAlign
   *   The anchor.
   */
  public function valign(): VAlign;

  /**
   * The narrowest terminal the frame can still be read in.
   *
   * @return int
   *   The columns, or 0 to measure the frame's own content instead.
   */
  public function minWidth(): int;

  /**
   * The shortest terminal the frame can still be read in.
   *
   * @return int
   *   The rows.
   */
  public function minHeight(): int;

  /**
   * The widest the frame grows.
   *
   * @return int
   *   The columns, or 0 for as wide as the terminal is.
   */
  public function maxWidth(): int;

  /**
   * The tallest the frame grows.
   *
   * @return int
   *   The rows, or 0 for as tall as the terminal is.
   */
  public function maxHeight(): int;

  /**
   * The frame drawn around every region at once.
   *
   * A border column and a gutter column each side, and a rule top and bottom,
   * come off the terminal before layout. The border is therefore part of the
   * space the theme takes.
   *
   * @return \DrevOps\PhpTui\Theme\Border
   *   The border style.
   */
  public function borderStyle(): Border;

  /**
   * What shows between the rows a region holds.
   *
   * @return \DrevOps\PhpTui\Theme\Spacing
   *   The spacing.
   */
  public function spacing(): Spacing;

  /**
   * The wash the whole terminal is filled with, behind everything drawn.
   *
   * @return string|null
   *   The background SGR parameters, or NULL to keep the terminal's own.
   */
  public function background(): ?string;

}
