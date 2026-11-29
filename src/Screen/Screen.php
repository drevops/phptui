<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Screen\Capability\BorderCapableInterface;
use DrevOps\PhpTui\Screen\Capability\BorderCapableTrait;
use DrevOps\PhpTui\Screen\Layout\LayoutInterface;

/**
 * The root: one layout, and whether the frame takes the whole terminal.
 *
 * $fullscreen is held here, not on a layout, because it describes the terminal
 * and not an arrangement inside it. A layout is therefore portable between a
 * frame that stretches and one that shrinks.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class Screen implements BorderCapableInterface {

  use BorderCapableTrait;

  /**
   * The layout arranging this screen, once one is given.
   */
  protected ?LayoutInterface $layout = NULL;

  /**
   * Whether the frame takes the whole terminal.
   */
  protected bool $isFullscreen = FALSE;

  /**
   * Arrange this screen with a layout.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   *
   * @return $this
   *   The screen.
   */
  public function layout(LayoutInterface $layout): static {
    $this->layout = $layout;

    return $this;
  }

  /**
   * The layout arranging this screen.
   *
   * @return \DrevOps\PhpTui\Screen\Layout\LayoutInterface
   *   The layout.
   *
   * @throws \LogicException
   *   When no layout was set on the screen.
   */
  public function currentLayout(): LayoutInterface {
    if (!$this->layout instanceof LayoutInterface) {
      throw new \LogicException('This screen has no layout, so it has no regions to place a block in.');
    }

    return $this->layout;
  }

  /**
   * Take the whole terminal rather than fitting the contents.
   *
   * @return $this
   *   The screen.
   */
  public function fullscreen(): static {
    $this->isFullscreen = TRUE;

    return $this;
  }

  /**
   * Whether the frame takes the whole terminal.
   *
   * @return bool
   *   TRUE when it does.
   */
  public function isFullscreen(): bool {
    return $this->isFullscreen;
  }

  /**
   * The region of a given name, to place blocks in.
   *
   * @param string $name
   *   The region name.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   */
  public function in(string $name): Region {
    return $this->currentLayout()->in($name);
  }

}
