<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Capability\ScrollCapableTrait;
use DrevOps\PhpTui\Screen\Furniture;
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Screen\Sizing;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The sizing arithmetic every layout inherits, and the conventional names.
 *
 * A subclass declares an axis and its regions and inherits the arithmetic, so
 * it states where things go and computes no size.
 *
 * Sizing lives here and not on a region because a region cannot compute its
 * own size: its siblings' fixed cells are subtracted before the remainder is
 * divided, and only the layout has every region.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
abstract class AbstractLayout implements LayoutInterface {

  use ScrollCapableTrait;

  /**
   * The regions, keyed by name, in declaration order.
   *
   * @var array<string,\DrevOps\PhpTui\Screen\Region>
   */
  protected array $regions = [];

  /**
   * The names the named regions were declared under, keyed as $regions is.
   *
   * @var array<string,\DrevOps\PhpTui\Screen\Layout\RegionNameInterface>
   */
  protected array $declared = [];

  /**
   * Construct a layout.
   *
   * @param \DrevOps\PhpTui\Screen\Axis $axis
   *   The direction its regions run.
   */
  public function __construct(protected Axis $axis) {
  }

  /**
   * {@inheritdoc}
   */
  public function axis(): Axis {
    return $this->axis;
  }

  /**
   * {@inheritdoc}
   */
  public function names(): array {
    // An integer-backed name keys its region by an integer.
    return array_map(strval(...), array_keys($this->regions));
  }

  /**
   * {@inheritdoc}
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When this layout declares no region of that name.
   */
  public function in(RegionNameInterface $name): Region {
    return $this->named((string) $name->value);
  }

  /**
   * {@inheritdoc}
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the key is unknown.
   */
  public function named(string $key): Region {
    if (!isset($this->regions[$key])) {
      throw new FormException(Translator::t('Unknown region "@name". This layout declares: @names.', [
        '@name' => $key,
        '@names' => implode(', ', $this->names()),
      ]));
    }

    return $this->regions[$key];
  }

  /**
   * {@inheritdoc}
   *
   * Uses the conventional names: a layout declaring a header gets the trail in
   * it, and one declaring none shows no trail.
   *
   * The form is the exception: it must be drawn, so a layout with no content
   * region draws it in the first region declared. Override to send a piece
   * elsewhere, or to return NULL and keep it off the screen.
   */
  public function furnishes(Furniture $piece): ?RegionNameInterface {
    $conventional = match ($piece) {
      Furniture::Trail => RegionName::Header,
      Furniture::Body => RegionName::Content,
      Furniture::Keys => RegionName::Footer,
    };

    return $this->declared[$conventional->value] ?? ($piece === Furniture::Body ? (array_values($this->declared)[0] ?? NULL) : NULL);
  }

  /**
   * {@inheritdoc}
   *
   * Sized lines are subtracted first and the remainder is divided by the
   * declared shares. Any cell left over by the rounding goes to the last line
   * taking a share, so the sizes always add up to what was available.
   *
   * Regions sharing a line take the same cells of the axis, because they are
   * drawn side by side and not one after the other.
   */
  public function arrange(int $available, array $measured = []): array {
    if ($this->regions === []) {
      return [];
    }

    $lines = $this->lines();
    $sizes = [];
    $shares = [];
    $taken = 0;

    foreach ($lines as $index => $line) {
      $share = $this->shared($line);

      if ($share > 0) {
        $shares[$index] = $share;
        $sizes[$index] = 0;

        continue;
      }

      $sizes[$index] = $this->demanded($line, $measured);
      $taken += $sizes[$index];
    }

    // Separator cells belong to no region, so they are subtracted before
    // anything is apportioned. Only lines that draw something are separated.
    $room = max(0, $available - $this->separator() * max(0, count($shares) + count(array_filter($sizes)) - 1));

    // A terminal too small for the sized lines alone is a valid state: they
    // are trimmed in declaration order so the sizes still add up. trim() gets
    // the whole space, because the number of lines it grants sets the number
    // of separator cells.
    if ($taken > $room) {
      return $this->spread($lines, $this->trim($sizes, $available));
    }

    if ($shares === []) {
      return $this->spread($lines, $sizes);
    }

    $remainder = $room - $taken;
    $total = array_sum($shares);
    $spent = 0;

    foreach ($shares as $index => $share) {
      $sizes[$index] = intdiv($remainder * $share, $total);
      $spent += $sizes[$index];
    }

    $sizes[array_key_last($shares)] += $remainder - $spent;

    return $this->spread($lines, $sizes);
  }

  /**
   * {@inheritdoc}
   */
  public function natural(array $measured = []): int {
    $sizes = array_map(fn(array $line): int => $this->demanded($line, $measured), $this->lines());
    $total = $this->axis === Axis::Rows ? $this->separator() * max(0, count(array_filter($sizes)) - 1) : 0;

    foreach ($sizes as $held) {
      $total = $this->axis === Axis::Rows ? $total + $held : max($total, $held);
    }

    return $total;
  }

  /**
   * {@inheritdoc}
   *
   * Each line holds 1 region, which stacks the regions. An arrangement that
   * draws several of them side by side overrides this.
   */
  public function lines(): array {
    return array_map(static fn(string $name): array => [$name], $this->names());
  }

  /**
   * {@inheritdoc}
   *
   * A line holding 1 region gives it every cell across the line.
   */
  public function share(int $available, int $count, ChromeElementsInterface $chrome): int {
    return $available;
  }

  /**
   * Declare a region.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $name
   *   The name a block addresses it by.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region, for declaring its size, flow and scrolling.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the region name is already declared.
   */
  protected function region(RegionNameInterface $name): Region {
    $region = $this->keyed((string) $name->value);
    $this->declared[(string) $name->value] = $name;

    return $region;
  }

  /**
   * Declare a region that no name addresses, under a key of its own.
   *
   * @param string $key
   *   The key the drawing code walks it by.
   *
   * @return \DrevOps\PhpTui\Screen\Region
   *   The region.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the key is already declared.
   */
  protected function keyed(string $key): Region {
    if (isset($this->regions[$key])) {
      throw new FormException(Translator::t('Region "@name" is already declared on this layout.', [
        '@name' => $key,
      ]));
    }

    return $this->regions[$key] = new Region($key);
  }

  /**
   * The cells separating one line of the axis from the next.
   *
   * @return int
   *   The cells; 0 stacks the lines without a gap, as a stack of regions does.
   */
  protected function separator(): int {
    return 0;
  }

  /**
   * The share a line takes of the cells the sized lines leave.
   *
   * @param list<string> $line
   *   The regions drawn on it.
   *
   * @return int
   *   The share, or 0 when every region on the line states a size instead.
   */
  protected function shared(array $line): int {
    $share = 0;

    foreach ($line as $name) {
      $region = $this->regions[$name];
      $share = $region->sizing() === Sizing::Flex ? max($share, $region->size()) : $share;
    }

    return $share;
  }

  /**
   * The cells a line asks for outright.
   *
   * @param list<string> $line
   *   The regions drawn on it.
   * @param array<string,int> $measured
   *   The cells each region's contents come to, keyed by name.
   *
   * @return int
   *   The cells: the largest demand of any region on the line, since they are
   *   drawn side by side and the line is as deep as the deepest of them.
   */
  protected function demanded(array $line, array $measured): int {
    $held = 0;

    foreach ($line as $name) {
      $held = max($held, $this->regions[$name]->sizing() === Sizing::Fixed ? $this->regions[$name]->size() : ($measured[$name] ?? 0));
    }

    return $held;
  }

  /**
   * Give every region on a line the cells its line was granted.
   *
   * @param list<list<string>> $lines
   *   The regions drawn on each line.
   * @param array<int,int> $sizes
   *   The cells each line was granted, keyed by its place in them.
   *
   * @return array<string,int>
   *   The cells each region gets, keyed by name, in declaration order. Every
   *   line that draws something, except the last, includes its separator
   *   cell, so the gap between 2 lines is a region's own last cell and not a
   *   row outside every region.
   */
  protected function spread(array $lines, array $sizes): array {
    $drawn = array_filter($sizes, static fn(int $size): bool => $size > 0);
    $last = array_key_last($drawn);
    $spread = [];

    foreach ($lines as $index => $line) {
      $size = $sizes[$index] ?? 0;
      $separated = $size > 0 && $index !== $last;

      foreach ($line as $name) {
        $spread[$name] = $size + ($separated ? $this->separator() : 0);
      }
    }

    return $spread;
  }

  /**
   * Cut sizes back to what is actually available, in declaration order.
   *
   * @param array<int,int> $sizes
   *   The sizes asked for.
   * @param int $available
   *   The cells available, before any separator is subtracted.
   *
   * @return array<int,int>
   *   The sizes granted.
   */
  protected function trim(array $sizes, int $available): array {
    $left = max(0, $available);
    $drawn = FALSE;

    foreach ($sizes as $index => $size) {
      // A separator is owed only once a line has been granted cells, so the
      // last cells go to a line and not to a separator above a line with no
      // room to draw.
      $room = max(0, $drawn ? $left - $this->separator() : $left);
      $sizes[$index] = min($size, $room);

      if ($sizes[$index] > 0) {
        $left = $room - $sizes[$index];
        $drawn = TRUE;
      }
    }

    return $sizes;
  }

}
