<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

/**
 * A block that can be entered: the screen shows its contents until it is left.
 *
 * Entering replaces the screen and extends the trail; leaving restores both.
 * No other capability does this: a container holds things and an arrangement
 * places them, but neither can be entered.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface DescendCapableInterface {

  /**
   * Mark this as the block currently entered.
   *
   * @return static
   *   The block.
   */
  public function enter(): static;

  /**
   * Leave this block, so it draws as a row again.
   *
   * @return static
   *   The block.
   */
  public function leave(): static;

  /**
   * Whether this is the block currently entered.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isEntered(): bool;

}
