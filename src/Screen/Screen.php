<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Screen\Capability\BorderCapableInterface;
use DrevOps\PhpTui\Screen\Capability\BorderCapableTrait;
use DrevOps\PhpTui\Screen\Layout\LayoutInterface;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;

/**
 * The root: one layout, and whether the frame takes the whole terminal.
 *
 * $isFullscreen is held here, not on a layout, because it describes the
 * terminal and not an arrangement inside it. A layout is therefore portable
 * between a frame that fills the terminal and one that fits its regions.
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
  public function regionLayout(): LayoutInterface {
    if (!$this->layout instanceof LayoutInterface) {
      throw new \LogicException('This screen has no layout, so it has no regions to place a block in.');
    }

    return $this->layout;
  }

  /**
   * Take the whole terminal rather than fitting the regions.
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
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $name
   *   The region name.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   */
  public function in(RegionNameInterface $name): Region {
    return $this->regionLayout()->in($name);
  }

  /**
   * The region of a given key, as the layout lists it.
   *
   * @param string $key
   *   The region key.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   *
   * @internal
   *   The drawing code walks regions by key; a consumer uses in().
   */
  public function named(string $key): Region {
    return $this->regionLayout()->named($key);
  }

}
