<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Windows dealt into visual rows, each row sharing the width between them.
 *
 * A window is a region, so a grid declares 1 region per window. Windows are
 * numbered rather than named, so {@see window()} reaches one by its place in
 * reading order.
 *
 * The regions run RegionName::Above, then the windows in reading order, then
 * RegionName::Below. Reading order runs across each visual row in turn, top to
 * bottom.
 *
 * RegionName::Above holds the rows written before the first window and
 * RegionName::Below the rows written after the last. A row's position is its
 * region, and not a count of the windows written before it.
 *
 * A window's depth is the extent of its contents, a size a region can state
 * and the grid apportions. A window's width depends on the neighbours sharing
 * its visual row, so only the grid, which has every window, can divide it.
 *
 * The grid scrolls as one surface for the same reason: a grid too tall for its
 * space moves every line together, and no window can move its siblings.
 *
 * This is the one shipped layout a form cannot pick by name: 2 grids of
 * different shapes are different arrangements, and a name carries no shape.
 * It is built where the shape is written.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class GridLayout extends AbstractLayout {

  /**
   * The key each window region carries, before its place in reading order.
   */
  protected const string WINDOW = 'window-';

  /**
   * How many windows share each visual row, top to bottom.
   *
   * @var list<int>
   */
  protected array $shape;

  /**
   * The keys of the regions its windows are drawn in, in reading order.
   *
   * @var list<string>
   */
  protected array $windows = [];

  /**
   * Construct the layout.
   *
   * @param int ...$rows
   *   One entry per visual row, naming how many windows share it, top to
   *   bottom.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When no visual row is declared, or one of them holds fewer than 1
   *   window, since nothing could be dealt into such a row.
   */
  public function __construct(int ...$rows) {
    parent::__construct(Axis::Rows);

    if ($rows === []) {
      throw new FormException(Translator::t('A grid is a shape, so it is declared with the windows of at least one visual row.'));
    }

    foreach ($rows as $count) {
      if ($count < 1) {
        throw new FormException(Translator::t('Every visual row of a grid holds at least one window.'));
      }
    }

    $this->shape = array_values($rows);
    $this->scrolls();
    $this->region(RegionName::Above)->content();

    for ($number = 1; $number <= array_sum($this->shape); $number++) {
      $this->windows[] = self::WINDOW . $number;
      $this->keyed(self::WINDOW . $number)->content()->previews();
    }

    $this->region(RegionName::Below)->content();
  }

  /**
   * {@inheritdoc}
   *
   * The rows written either side of the grid take a line of their own, so
   * they stay outside the grid. Each visual row of windows takes 1 line
   * between them.
   */
  #[\Override]
  public function lines(): array {
    $lines = [[RegionName::Above->value]];
    $taken = 0;

    foreach ($this->shape as $count) {
      $lines[] = array_slice($this->windows, $taken, $count);
      $taken += $count;
    }

    $lines[] = [RegionName::Below->value];

    return $lines;
  }

  /**
   * The region holding the rows written before the first window.
   *
   * @return \DrevOps\PhpTui\Screen\Layout\RegionName
   *   The name.
   */
  public function leading(): RegionName {
    return RegionName::Above;
  }

  /**
   * The region holding the rows written after the last window.
   *
   * @return \DrevOps\PhpTui\Screen\Layout\RegionName
   *   The name.
   */
  public function trailing(): RegionName {
    return RegionName::Below;
  }

  /**
   * The window at a place in reading order.
   *
   * @param int $number
   *   The window's place, from 1.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The window's region.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the grid has no window at that place.
   */
  public function window(int $number): Region {
    return $this->named(self::WINDOW . $number);
  }

  /**
   * {@inheritdoc}
   *
   * The gutters are subtracted from the width before it is divided, so the
   * windows of a row are the same width whatever the terminal. Each window
   * gets at least 1 column to draw in.
   */
  #[\Override]
  public function share(int $available, int $count, ChromeElementsInterface $chrome): int {
    return max(1, intdiv($available - ($count - 1) * $chrome->chromeGutter(), max(1, $count)));
  }

  /**
   * The keys of the regions this grid draws its windows in, in reading order.
   *
   * @return list<string>
   *   The keys.
   */
  public function windows(): array {
    return $this->windows;
  }

  /**
   * Assert this grid's slots cover exactly the windows dealt into it.
   *
   * @param int $panels
   *   How many panels there are to deal.
   * @param string $owner
   *   What declared the grid, as the name it goes by.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the windows do not cover the panels, which would leave one of them
   *   undrawn or a row of the grid empty.
   */
  public function assertDeals(int $panels, string $owner): void {
    if (count($this->windows) === $panels) {
      return;
    }

    throw new FormException(Translator::t('The grid of "@id" declares @windows window(s) for @panels panel(s).', [
      '@id' => $owner,
      '@windows' => count($this->windows),
      '@panels' => $panels,
    ]));
  }

  /**
   * {@inheritdoc}
   *
   * Visual rows drawn without a gap read as 1 row, so a grid keeps a row
   * between 2 of them whatever spacing the theme sets between blocks.
   */
  #[\Override]
  protected function separator(): int {
    return 1;
  }

}
