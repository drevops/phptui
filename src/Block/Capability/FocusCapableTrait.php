<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

/**
 * Focus behaviour: whether the cursor is on a block.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
trait FocusCapableTrait {

  /**
   * Whether the cursor is on this block.
   */
  protected bool $isFocused = FALSE;

  /**
   * {@inheritdoc}
   */
  public function focus(): static {
    $this->isFocused = TRUE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function blur(): static {
    $this->isFocused = FALSE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isFocused(): bool {
    return $this->isFocused;
  }

}
