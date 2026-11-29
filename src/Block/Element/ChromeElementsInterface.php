<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Element;

/**
 * The elements no single block owns.
 *
 * The 1 elements interface named for something other than a block, because
 * no block owns what it draws. The frame surrounds every region at once and
 * the overflow marker shows that a region's contents exceed it.
 *
 * A block only fills the space it is given and never learns where that space
 * ends, so the renderer draws both. The space between 2 things drawn side by
 * side is the same kind of piece, and so is the gutter of a conditional block.
 *
 * Every block that can come and go with the answers uses that same gutter, so
 * a chain of a row, a note and a row is indented together.
 *
 * The prefix follows the same rule the block interfaces do: every element is
 * named for its owner, so a theme implements all of them on one class without
 * collisions.
 *
 * @package DrevOps\PhpTui\Block\Element
 */
interface ChromeElementsInterface {

  /**
   * Style the frame drawn around everything.
   *
   * @param string $text
   *   The run of box-drawing characters.
   *
   * @return string
   *   The styled frame.
   */
  public function chromeBorder(string $text): string;

  /**
   * The mark saying a region's contents run past the space it was given.
   *
   * Used by the region only. A field that windows a long list to a page draws
   * its own, so a theme can style the 2 marks differently.
   *
   * @param bool $above
   *   Whether the content it points at is above rather than below.
   *
   * @return string
   *   The styled mark.
   */
  public function chromeOverflowMarker(bool $above): string;

  /**
   * The columns left clear between two things drawn side by side.
   *
   * Like the border and the overflow mark, it belongs to no block, because a
   * block only fills the space it is given and never learns what is drawn
   * beside it.
   *
   * An arrangement subtracts it from the width before dividing what is left,
   * and the renderer leaves it when joining what was drawn. Both read it here,
   * so the 2 values always match.
   *
   * @return int
   *   The columns; none draws the two against each other.
   */
  public function chromeGutter(): int;

  /**
   * The blank gutter a block behind a condition is laid out after.
   *
   * A block present only once an earlier question is answered is indented
   * from the questions that decide it, so a panel reads as a hierarchy and not
   * as a flat list. Every row of that block is laid out after this same
   * gutter, and a theme that draws a flat list returns none.
   *
   * @param int $depth
   *   How many answers had to be given before the block is there at all; zero
   *   for one that is always there.
   *
   * @return string
   *   The gutter, empty when nothing steps in.
   */
  public function chromeIndent(int $depth): string;

}
