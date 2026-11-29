<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Capability\ScrollCapableInterface;
use DrevOps\PhpTui\Screen\Furniture;
use DrevOps\PhpTui\Screen\Region;

/**
 * An arrangement of named regions along one axis.
 *
 * A layout runs its regions in one direction, as a region runs its blocks, and
 * it alone apportions the axis between them. Only the layout has every region,
 * so only it can subtract the fixed ones before the remainder is divided.
 *
 * It draws nothing and names no block, so one definition serves a screen and a
 * panel that do not reference each other. It does name the region each piece
 * of the standard furniture belongs in; a piece is a role, not a block.
 *
 * An arrangement can be a scrolling surface as well. Moving every line
 * together requires every line, as sizing them does, so a region cannot do it.
 *
 * {@see AbstractLayout} carries the sizing arithmetic every layout inherits.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
interface LayoutInterface extends ScrollCapableInterface {

  /**
   * The direction this layout's regions run.
   *
   * @return \DrevOps\PhpTui\Screen\Axis
   *   The axis.
   */
  public function axis(): Axis;

  /**
   * The keys of the regions this layout declares, in declaration order.
   *
   * A named region is keyed by its name's backing value.
   *
   * @return list<string>
   *   The keys.
   */
  public function names(): array;

  /**
   * The region of a given name.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $name
   *   The region name.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   */
  public function in(RegionNameInterface $name): Region;

  /**
   * The region of a given key, as names() lists it.
   *
   * @param string $key
   *   The region key.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   *
   * @internal
   *   The drawing code walks every region by key, a grid's numbered windows
   *   included; a consumer addresses a region through in().
   */
  public function named(string $key): Region;

  /**
   * The region a piece of the standard furniture goes in.
   *
   * @param \DrevOps\PhpTui\Screen\Furniture $piece
   *   The piece.
   *
   * @return \DrevOps\PhpTui\Screen\Layout\RegionNameInterface|null
   *   The region name, or NULL when this layout declines to place the piece.
   *   Such a piece is never drawn.
   */
  public function furnishes(Furniture $piece): ?RegionNameInterface;

  /**
   * Work out how much of the axis each region gets.
   *
   * @param int $available
   *   The cells to divide.
   * @param array<string,int> $measured
   *   The cells each region's contents come to, keyed by name, for the ones
   *   that take as much of the axis as what they hold. The layout receives
   *   counts and cannot measure: a region's contents are drawn elsewhere, and
   *   measuring them would require the layout to reference blocks.
   *
   * @return array<string,int>
   *   The cells each region gets, keyed by name.
   */
  public function arrange(int $available, array $measured = []): array;

  /**
   * The cells this arrangement comes to when nothing has sized it.
   *
   * @param array<string,int> $measured
   *   The cells each region's contents come to, keyed by name.
   *
   * @return int
   *   The cells: the sum of its lines when the axis runs down, and the deepest
   *   line when it runs across, where the lines share the cells instead.
   */
  public function natural(array $measured = []): int;

  /**
   * The regions drawn on each line of the axis, in declaration order.
   *
   * @return list<list<string>>
   *   One entry per line, naming the regions drawn on it. Most arrangements
   *   put 1 region on a line; a grid puts a visual row's windows on 1 line.
   */
  public function lines(): array;

  /**
   * Work out how much of the cross-axis each region sharing a line gets.
   *
   * @param int $available
   *   The cells across the line.
   * @param int $count
   *   How many regions share it.
   * @param \DrevOps\PhpTui\Block\Element\ChromeElementsInterface $chrome
   *   The theme, for the gutter left between 2 things drawn side by side.
   *   The theme sets the gutter width, and an arrangement cannot divide a
   *   width without it.
   *
   * @return int
   *   The cells each of them gets.
   */
  public function share(int $available, int $count, ChromeElementsInterface $chrome): int;

}
