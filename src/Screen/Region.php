<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Block\BlockInterface;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Capability\BorderCapableInterface;
use DrevOps\PhpTui\Screen\Capability\BorderCapableTrait;
use DrevOps\PhpTui\Screen\Capability\ScrollCapableInterface;
use DrevOps\PhpTui\Screen\Capability\ScrollCapableTrait;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Translation\Translator;

/**
 * A named container inside a layout.
 *
 * A block addresses a region by name, so nothing depends on the order things
 * were declared in.
 *
 * The blocks run along one axis and are packed from either end of it, which
 * is placement rather than sizing: a block takes the space it drew whichever
 * end it was packed from.
 *
 * A region declares a size without computing one: the layout is the only
 * thing that sees every sibling, so the arithmetic belongs to it. A
 * content-sized region's extent is counted where blocks are drawn, and the
 * layout is handed the number.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class Region implements BorderCapableInterface, ScrollCapableInterface {

  use BorderCapableTrait;
  use ScrollCapableTrait {
    scrollTo as protected moveTo;
    offset as protected heldOffset;
  }

  /**
   * Whether the window stays on the end of its contents.
   */
  protected bool $isFollowing = FALSE;

  /**
   * How this region's share of the axis is determined.
   */
  protected Sizing $sizing = Sizing::Flex;

  /**
   * The cell count or flex share; 0 when the region is content-sized.
   */
  protected int $size = 1;

  /**
   * The direction the blocks inside it run.
   */
  protected Axis $flow = Axis::Rows;

  /**
   * Whether a panel in it draws its preview rather than its row.
   */
  protected bool $isPreviewing = FALSE;

  /**
   * The blank cells between each edge and the contents, keyed by side.
   *
   * @var array<int,int>
   */
  protected array $padding = [
    BorderSide::TOP => 0,
    BorderSide::RIGHT => 0,
    BorderSide::BOTTOM => 0,
    BorderSide::LEFT => 0,
  ];

  /**
   * The blocks held at the start of its flow, in the order they were pinned.
   *
   * @var list<\DrevOps\PhpTui\Block\BlockInterface>
   */
  protected array $pinned = [];

  /**
   * The blocks packed from the start of its flow, in the order they were added.
   *
   * @var list<\DrevOps\PhpTui\Block\BlockInterface>
   */
  protected array $head = [];

  /**
   * The blocks packed from the end of its flow, in the order they were added.
   *
   * @var list<\DrevOps\PhpTui\Block\BlockInterface>
   */
  protected array $tail = [];

  /**
   * Construct a region.
   *
   * @param string $name
   *   The name a block addresses it by.
   */
  public function __construct(
    protected string $name,
  ) {
  }

  /**
   * The name a block addresses this region by.
   *
   * @return string
   *   The name.
   */
  public function name(): string {
    return $this->name;
  }

  /**
   * Take a fixed number of cells of the axis.
   *
   * @param int $cells
   *   The cells to take.
   *
   * @return $this
   *   The region.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the cell count is 0 or negative.
   */
  public function fixed(int $cells): static {
    if ($cells < 1) {
      throw new FormException(Translator::t('A fixed size is a count of cells, so it cannot be 0.'));
    }

    $this->sizing = Sizing::Fixed;
    $this->size = $cells;

    return $this;
  }

  /**
   * Take a share of the cells the fixed regions leave.
   *
   * Shares do not sum to anything in particular, so 30, 40, 30 and 3, 4, 3
   * mean the same thing.
   *
   * @param int $share
   *   The share to take.
   *
   * @return $this
   *   The region.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the share is 0 or negative.
   */
  public function flex(int $share): static {
    if ($share < 1) {
      throw new FormException(Translator::t('A flex share divides the remainder, so it cannot be 0.'));
    }

    $this->sizing = Sizing::Flex;
    $this->size = $share;

    return $this;
  }

  /**
   * Take as much of the axis as this region's contents come to.
   *
   * The extent is counted where blocks are drawn and handed to the layout, so
   * this stays a declaration, like the other 2, rather than a measurement.
   *
   * @return $this
   *   The region.
   */
  public function content(): static {
    $this->sizing = Sizing::Content;
    $this->size = 0;

    return $this;
  }

  /**
   * How this region's share of the axis is determined.
   *
   * @return \DrevOps\PhpTui\Screen\Sizing
   *   The kind.
   */
  public function sizing(): Sizing {
    return $this->sizing;
  }

  /**
   * The cells this region declared, or the share it takes.
   *
   * @return int
   *   The number, or 0 when the region is content-sized.
   */
  public function size(): int {
    return $this->size;
  }

  /**
   * Leave blank cells between the contents and the given sides.
   *
   * The cells sit inside the edges and count in the region's size like an
   * edge, so a content-sized region still fits its contents exactly. A side
   * keeps its cells until it is padded again; 0 clears it.
   *
   * @param int $sides
   *   The sides, combined from {@see \DrevOps\PhpTui\Theme\BorderSide}.
   * @param int $cells
   *   The blank cells on each of them: columns at the left and right, rows at
   *   the top and bottom.
   *
   * @return $this
   *   The region.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the cell count is negative.
   */
  public function pad(int $sides, int $cells = 1): static {
    if ($cells < 0) {
      throw new FormException(Translator::t('Padding is a count of blank cells, so it cannot be negative.'));
    }

    foreach (array_keys($this->padding) as $side) {
      if (BorderSide::draws($sides, $side)) {
        $this->padding[$side] = $cells;
      }
    }

    return $this;
  }

  /**
   * The blank cells between the contents and one side.
   *
   * @param int $side
   *   The side: 1 of the {@see \DrevOps\PhpTui\Theme\BorderSide} constants.
   *
   * @return int
   *   The cells; 0 for a side never padded or for a value that names no
   *   single side.
   */
  public function paddingOf(int $side): int {
    return $this->padding[$side] ?? 0;
  }

  /**
   * Run the blocks inside this region along an axis.
   *
   * @param \DrevOps\PhpTui\Screen\Axis $axis
   *   The direction they run.
   *
   * @return $this
   *   The region.
   */
  public function flow(Axis $axis): static {
    $this->flow = $axis;

    return $this;
  }

  /**
   * The direction the blocks inside this region run.
   *
   * @return \DrevOps\PhpTui\Screen\Axis
   *   The direction.
   */
  public function flowAxis(): Axis {
    return $this->flow;
  }

  /**
   * Show a panel in this region as a window onto it rather than as a row.
   *
   * A row is one line and a window has depth, so which of the two a panel
   * draws is a question about the space rather than about the panel. The
   * space is known only to the arrangement, so the choice is declared here
   * and not on the block.
   *
   * @return $this
   *   The region.
   */
  public function previews(): static {
    $this->isPreviewing = TRUE;

    return $this;
  }

  /**
   * Whether a panel in this region draws its preview rather than its row.
   *
   * @return bool
   *   TRUE when it does.
   */
  public function isPreviewing(): bool {
    return $this->isPreviewing;
  }

  /**
   * Keep the window on the end of this region's contents as they grow.
   *
   * A following region scrolls, so the rows above the window are marked. A
   * {@see self::scrollTo()} moves the window off the end and leaves it where
   * it was moved; calling this again pins it back.
   *
   * @return $this
   *   The region.
   */
  public function follows(): static {
    $this->isScrolling = TRUE;
    $this->isFollowing = TRUE;

    return $this;
  }

  /**
   * Whether the window stays on the end of this region's contents.
   *
   * @return bool
   *   TRUE from {@see self::follows()} until the next {@see self::scrollTo()}.
   */
  public function isFollowing(): bool {
    return $this->isFollowing;
  }

  /**
   * {@inheritdoc}
   */
  public function scrollTo(int $row): static {
    $this->moveTo($row);
    $this->isFollowing = FALSE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function offset(int $content, int $visible): int {
    return $this->isFollowing ? max(0, $content - $visible) : $this->heldOffset($content, $visible);
  }

  /**
   * Draw a block in this region.
   *
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   *
   * @return $this
   *   The region.
   */
  public function add(BlockInterface $block): static {
    $this->head[] = $block;

    return $this;
  }

  /**
   * Draw a block before everything added to this region, after any pinned.
   *
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   *
   * @return $this
   *   The region.
   */
  public function prepend(BlockInterface $block): static {
    array_unshift($this->head, $block);

    return $this;
  }

  /**
   * Draw a block at the start of this region, held in place as it scrolls.
   *
   * Pinned blocks are drawn before every added block, in the order they were
   * pinned. A scrolling region moves only the blocks between its pinned ones
   * and its tail; a region that does not scroll draws them as the first
   * blocks of its flow.
   *
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   *
   * @return $this
   *   The region.
   */
  public function pin(BlockInterface $block): static {
    $this->pinned[] = $block;

    return $this;
  }

  /**
   * Draw a block at the far end of this region's flow.
   *
   * Where {@see self::add()} packs from the start of the axis the blocks run
   * along, this packs from the end of it. A scrolling region whose blocks run
   * down holds its tail in place and scrolls the blocks above it.
   *
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   *
   * @return $this
   *   The region.
   */
  public function tail(BlockInterface $block): static {
    $this->tail[] = $block;

    return $this;
  }

  /**
   * The blocks drawn in this region, in the order they are drawn.
   *
   * @return list<\DrevOps\PhpTui\Block\BlockInterface>
   *   The blocks packed from the start, then the ones packed from the end.
   */
  public function blocks(): array {
    return [...$this->headBlocks(), ...$this->tail];
  }

  /**
   * The blocks packed from the start of this region's flow.
   *
   * @return list<\DrevOps\PhpTui\Block\BlockInterface>
   *   The pinned blocks, then the added ones.
   */
  public function headBlocks(): array {
    return [...$this->pinned, ...$this->head];
  }

  /**
   * The blocks held in place at the start of this region's flow.
   *
   * @return list<\DrevOps\PhpTui\Block\BlockInterface>
   *   The blocks; empty when none were pinned.
   */
  public function pinnedBlocks(): array {
    return $this->pinned;
  }

  /**
   * The blocks packed from the end of this region's flow.
   *
   * @return list<\DrevOps\PhpTui\Block\BlockInterface>
   *   The blocks; empty when none were packed from the end.
   */
  public function tailBlocks(): array {
    return $this->tail;
  }

  /**
   * The inline panel this region draws in place, if it holds one.
   *
   * Only the first inline panel packed from the start draws its layout. Any
   * other panel draws as a row to enter.
   *
   * @return \DrevOps\PhpTui\Block\Panel|null
   *   The first inline panel packed from its start that the answers did not
   *   hide, or NULL when there is none.
   */
  public function inlinePanel(): ?Panel {
    foreach ($this->headBlocks() as $block) {
      if ($block instanceof Panel && $block->isInline() && !$block->isHidden()) {
        return $block;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function surface(): string {
    return sprintf('Region "%s"', $this->name);
  }

}
