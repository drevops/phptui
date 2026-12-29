<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Block\BlockInterface;
use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Block\Capability\TrackCapableInterface;
use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\Block\Element\BorderElementsInterface;
use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\Block\Element\FieldElementsInterface;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Capability\BorderCapableInterface;
use DrevOps\PhpTui\Screen\Layout\LayoutInterface;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Box;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Draws a screen, outward from the root.
 *
 * Each step passes 1 thing down: the screen gives the layout its space, the
 * layout sizes each region, the region flows its blocks into that size, and a
 * block reaches the theme for elements. No step calls back up.
 *
 * A region's content extent is known only where its blocks are drawn, so it is
 * measured here and passed to the layout. The layout apportions the axis by
 * that count without referencing blocks.
 *
 * The renderer, not a block, draws everything around the rows of a block. That
 * includes the frame around every region at once, the declared edges, the
 * overflow mark of a region, the spacing between blocks and the gutter between
 * 2 regions drawn side by side. A block has no access to the bounds of its
 * space or to what is drawn beside it.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class ScreenRenderer {

  /**
   * The columns a frame spends on its own border and gutter, both sides.
   */
  public const int CHROME = 4;

  /**
   * The lines each of the screen's own regions drew in the last render.
   *
   * @var array<string,list<string>>
   */
  protected array $regions = [];

  /**
   * Construct a renderer.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme every block draws through.
   * @param \DrevOps\PhpTui\Theme\Border $border
   *   The frame drawn around every region at once; none by default, which
   *   leaves the rows exactly as the layout arranged them. A screen that
   *   declares its own edges, or declares that it has none, replaces it.
   * @param \DrevOps\PhpTui\Screen\Scroller $scroller
   *   Resolves the window over content that outran the space it was given.
   */
  public function __construct(
    protected ThemeInterface $theme,
    protected Border $border = Border::None,
    protected Scroller $scroller = new Scroller(),
  ) {
  }

  /**
   * The cells of a region's grant that its contents can use.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $cells
   *   The cells the layout granted it.
   *
   * @return int
   *   The cells left once its box has taken its own.
   */
  public function inside(Region $region, int $cells): int {
    $room = max(0, $cells - $this->spent($region, TRUE));
    $padding = $this->padding($region, TRUE);

    // Padding that leaves no row for the contents is not drawn, so it takes
    // none of the grant.
    return $room > $padding ? $room - $padding : $room;
  }

  /**
   * The cells a region's edges and padding take of one axis.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param bool $down
   *   Whether the axis runs down rather than across.
   *
   * @return int
   *   The cells.
   */
  protected function reserved(Region $region, bool $down): int {
    return $this->spent($region, $down) + $this->padding($region, $down);
  }

  /**
   * The blank cells a region's padding takes of the axis it is measured along.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param bool $down
   *   Whether the axis runs down rather than across.
   *
   * @return int
   *   The cells at both ends of that axis.
   */
  protected function padding(Region $region, bool $down): int {
    return $down
      ? $region->paddingOf(BorderSide::TOP) + $region->paddingOf(BorderSide::BOTTOM)
      : $region->paddingOf(BorderSide::LEFT) + $region->paddingOf(BorderSide::RIGHT);
  }

  /**
   * The cells a border takes of the axis it is measured along.
   *
   * @param \DrevOps\PhpTui\Screen\Capability\BorderCapableInterface $of
   *   What declared it.
   * @param bool $down
   *   Whether the axis runs down rather than across.
   *
   * @return int
   *   The cells: 1 for each edge drawn at either end of that axis.
   */
  protected function spent(BorderCapableInterface $of, bool $down): int {
    if (!$this->styleOf($of) instanceof Border) {
      return 0;
    }

    $sides = $of->borderSides();
    $near = $down ? BorderSide::TOP : BorderSide::LEFT;
    $far = $down ? BorderSide::BOTTOM : BorderSide::RIGHT;

    return (BorderSide::draws($sides, $near) ? 1 : 0) + (BorderSide::draws($sides, $far) ? 1 : 0);
  }

  /**
   * Draw a screen.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen.
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   *
   * @return string
   *   The frame; newlines separate rows.
   */
  public function render(Screen $screen, int $columns, int $rows): string {
    $this->regions = [];

    $style = $this->styleOf($screen);
    $down = $this->spent($screen, TRUE);
    $across = $this->spent($screen, FALSE);

    // A space too small for both the edges and the contents draws only the
    // contents, as a region does.
    if ($style instanceof Border && $rows > $down && $columns > $across) {
      return implode("\n", $this->edged($this->filled($screen, $columns - $across, $rows - $down), $screen, $style, $columns));
    }

    if ($this->border === Border::None || $this->declares($screen)) {
      return implode("\n", $this->filled($screen, $columns, $rows));
    }

    // A frame spends a rule top and bottom, and a border column plus a gutter
    // each side, so what the layout is given is the terminal less its chrome.
    $inside = $this->filled($screen, max(1, $columns - self::CHROME), max(0, $rows - 2));

    return implode("\n", $this->framed($inside, $columns));
  }

  /**
   * Whether something states its own edges, or states that it has none.
   *
   * @param \DrevOps\PhpTui\Screen\Capability\BorderCapableInterface $of
   *   What may have declared them.
   *
   * @return bool
   *   TRUE when it does; FALSE when it made no declaration.
   */
  protected function declares(BorderCapableInterface $of): bool {
    return $of->isBordered() || $of->borderStyle() === Border::None || $of->borderSides() === BorderSide::NONE;
  }

  /**
   * Draw a screen's layout into the space inside its edges.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen.
   * @param int $columns
   *   The columns inside the edges.
   * @param int $rows
   *   The rows inside the edges.
   *
   * @return list<string>
   *   The rows the layout drew. A fullscreen screen adds blank cells until
   *   they fill the space.
   */
  protected function filled(Screen $screen, int $columns, int $rows): array {
    $lines = $this->lay($screen->regionLayout(), $columns, $rows, TRUE);

    if (!$screen->isFullscreen()) {
      return $lines;
    }

    while (count($lines) < $rows) {
      $lines[] = '';
    }

    return array_map(static fn(string $line): string => Box::fit($line, $columns), $lines);
  }

  /**
   * The lines each of the screen's own regions drew in the last render.
   *
   * A region's lines are the ones inside its own edges and padding, before the
   * frame and the gutter are drawn around them. A region the render did not
   * draw, and a region of a panel's own layout, has no entry.
   *
   * @return array<string,list<string>>
   *   The lines, keyed by region name.
   */
  public function regions(): array {
    return $this->regions;
  }

  /**
   * The style a border is drawn in, or NULL when none is drawn at all.
   *
   * @param \DrevOps\PhpTui\Screen\Capability\BorderCapableInterface $of
   *   What declared it.
   *
   * @return \DrevOps\PhpTui\Theme\Border|null
   *   The style: the one stated, else the theme's own; NULL when nothing
   *   declared edges, or when the style resolves to none.
   */
  protected function styleOf(BorderCapableInterface $of): ?Border {
    if (!$of->isBordered()) {
      return NULL;
    }

    $style = $of->borderStyle() ?? ($this->theme instanceof OccupyCapableInterface ? $this->theme->borderStyle() : Border::Line);

    return $style === Border::None ? NULL : $style;
  }

  /**
   * Draw the edges something declared around the rows it drew.
   *
   * @param list<string> $lines
   *   The rows drawn inside the edges.
   * @param \DrevOps\PhpTui\Screen\Capability\BorderCapableInterface $of
   *   What declared them.
   * @param \DrevOps\PhpTui\Theme\Border $style
   *   The style to draw them in.
   * @param int $columns
   *   The columns the edges span, their own included.
   *
   * @return list<string>
   *   The rows.
   */
  protected function edged(array $lines, BorderCapableInterface $of, Border $style, int $columns): array {
    $pieces = $this->borders();
    $sides = $of->borderSides();
    $left = BorderSide::draws($sides, BorderSide::LEFT) ? $pieces->borderPaint($pieces->borderVertical($style)) : '';
    $right = BorderSide::draws($sides, BorderSide::RIGHT) ? $pieces->borderPaint($pieces->borderVertical($style)) : '';
    $inner = max(1, $columns - Ansi::width($left) - Ansi::width($right));
    $out = [];

    if (BorderSide::draws($sides, BorderSide::TOP)) {
      $out[] = $pieces->borderPaint($this->edge($pieces, $style, $of->borderTitle(), $columns, TRUE, $sides));
    }

    foreach ($lines as $line) {
      $out[] = $left . $this->clip($line, $inner) . $right;
    }

    if (BorderSide::draws($sides, BorderSide::BOTTOM)) {
      $out[] = $pieces->borderPaint($this->edge($pieces, $style, '', $columns, FALSE, $sides));
    }

    return $out;
  }

  /**
   * One horizontal edge, with a title written into it when it carries one.
   *
   * @param \DrevOps\PhpTui\Block\Element\BorderElementsInterface $pieces
   *   The theme, narrowed to the glyphs a border is drawn with.
   * @param \DrevOps\PhpTui\Theme\Border $style
   *   The style.
   * @param string $title
   *   The text written into it; empty writes none.
   * @param int $columns
   *   The columns it spans, corners included.
   * @param bool $top
   *   Whether it is the top edge rather than the bottom.
   * @param int $sides
   *   The edges the border draws, which decide whether each end of this edge
   *   is a corner.
   *
   * @return string
   *   The edge, unstyled.
   */
  protected function edge(BorderElementsInterface $pieces, Border $style, string $title, int $columns, bool $top, int $sides = BorderSide::ALL): string {
    $fill = $pieces->borderHorizontal($style);

    // An end is a corner only where the adjoining side is drawn. Otherwise the
    // edge is a plain run, as a rule above or below something is.
    $start = BorderSide::draws($sides, BorderSide::LEFT) ? ($top ? $pieces->borderTopLeft($style) : $pieces->borderBottomLeft($style)) : $fill;
    $end = BorderSide::draws($sides, BorderSide::RIGHT) ? ($top ? $pieces->borderTopRight($style) : $pieces->borderBottomRight($style)) : $fill;
    $head = $title === '' ? $start : $start . $fill . ' ' . $title . ' ';

    // Cut a title wider than the edge, so the corner stays on the edge and the
    // box keeps the width it was granted.
    if (Ansi::width($head) > $columns - 1) {
      $head = Ansi::slice($head, $columns - 1);
    }

    return $head . str_repeat($fill, max(0, $columns - 1 - Ansi::width($head))) . $end;
  }

  /**
   * The theme, narrowed to the glyphs a border is drawn with.
   *
   * @return \DrevOps\PhpTui\Block\Element\BorderElementsInterface
   *   The theme.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the theme does not implement the elements.
   */
  protected function borders(): BorderElementsInterface {
    if (!$this->theme instanceof BorderElementsInterface) {
      $elements = BorderElementsInterface::class;

      throw new FormException(Translator::t('@theme cannot draw a border: it does not implement @elements.', [
        '@theme' => $this->theme::class,
        '@elements' => $elements,
      ]));
    }

    return $this->theme;
  }

  /**
   * Fit a line to a width, ending it in the theme's ellipsis when text is cut.
   *
   * A line whose text fits and only its trailing blanks or an option divider
   * run past the width is cut without the mark. A block's own ellipsis either
   * fits or is cut away with the text before it, so a line never ends in 2
   * marks.
   *
   * @param string $line
   *   The line as a block drew it.
   * @param int $columns
   *   The columns it may fill.
   *
   * @return string
   *   The line, exactly $columns wide.
   */
  protected function clip(string $line, int $columns): string {
    return Box::fit($line, $columns, self::visible($line) > $columns && !$this->cutsDivider($line, $columns) ? $this->ellipsis() : '');
  }

  /**
   * Whether a cut at a width removes nothing but the end of an option divider.
   *
   * A theme draws the divider as wide as the content, and a field draws it
   * after its label, so it can run past the width with no text lost.
   *
   * @param string $line
   *   The line as a block drew it.
   * @param int $columns
   *   The columns it may fill.
   *
   * @return bool
   *   TRUE when the cut falls inside the divider that ends the line.
   */
  protected function cutsDivider(string $line, int $columns): bool {
    if (!$this->theme instanceof FieldElementsInterface) {
      return FALSE;
    }

    $text = rtrim(Ansi::strip($line), ' ');
    $divider = rtrim(Ansi::strip($this->theme->fieldOptionSeparator()), ' ');

    return str_ends_with($text, $divider) && Ansi::width($text) - Ansi::width($divider) < $columns;
  }

  /**
   * The mark a cut line ends in.
   *
   * @return string
   *   The theme's board ellipsis; empty when the theme draws no board, so the
   *   line is cut plain.
   */
  protected function ellipsis(): string {
    return $this->theme instanceof BoardElementsInterface ? $this->theme->boardEllipsis() : '';
  }

  /**
   * The columns a line's text takes, trailing blanks left out.
   *
   * @param string $line
   *   The line.
   *
   * @return int
   *   The columns.
   */
  protected static function visible(string $line): int {
    return Ansi::width(rtrim(Ansi::strip($line), ' '));
  }

  /**
   * The rows the panel a region was entered through takes of it.
   *
   * Like any block, the entered panel takes the rows its own layout comes to,
   * capped at the rows the blocks drawn beside it leave. A panel holding more
   * than that scrolls inside those rows.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region the panel is drawn in.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel placed in it.
   * @param int $rows
   *   The rows the region was given.
   *
   * @return int
   *   The rows.
   */
  public function room(Region $region, Panel $panel, int $rows): int {
    $space = $this->space($region, $panel, $rows);

    return $this->deeper($panel) ? $space : min($space, $this->rows($panel->regionLayout()));
  }

  /**
   * The rows the panel a region was entered through may fill.
   *
   * The value of {@see self::room()} before the panel's own layout caps it.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region the panel is drawn in.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel placed in it.
   * @param int $rows
   *   The rows the region was given.
   *
   * @return int
   *   The rows.
   */
  public function space(Region $region, Panel $panel, int $rows): int {
    $rows = $this->inside($region, $rows);

    // A deeper entered panel is drawn without the furniture, so it takes the
    // whole region whatever rows the furniture would have taken.
    if ($this->deeper($panel)) {
      return $rows;
    }

    [$above, $below] = $this->beside($region, $panel, $this->measureWidth());

    return max(0, $rows - $this->taken([...$above, ...$below]));
  }

  /**
   * The columns a block is boxed to when only its rows are being counted.
   *
   * @return int
   *   The content width; the rows a box adds do not depend on it.
   */
  protected function measureWidth(): int {
    return max(1, $this->theme->contentWidth());
  }

  /**
   * Work out how much of the axis each region of a layout gets.
   *
   * A region's content extent is counted here, where blocks are drawn. The
   * layout receives the counts and divides the axis by them: rows on a layout
   * running down, columns on one running across.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param int $available
   *   The cells to divide.
   *
   * @return array<string,int>
   *   The cells each region gets, keyed by name.
   */
  public function sizes(LayoutInterface $layout, int $available): array {
    return $layout->arrange($available, $layout->axis() === Axis::Columns ? $this->spans($layout) : $this->measured($layout));
  }

  /**
   * The rows an arrangement comes to, and which one a block starts on.
   *
   * The measure of {@see self::extent()}, taken over every line of an
   * arrangement at once. An arrangement that scrolls as one surface is
   * measured against it.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param \DrevOps\PhpTui\Block\BlockInterface|null $of
   *   The block to locate, if one is being looked for.
   *
   * @return array{int,int}
   *   The rows its lines come to, and the first row of the given block - or -1
   *   when no region of it holds any such block.
   */
  public function reach(LayoutInterface $layout, ?BlockInterface $of = NULL): array {
    $measured = [];
    $rows = [];

    // Measuring a region draws its blocks, so each region is measured once.
    // Both results are kept: the extent the arrangement divides the axis by,
    // and the row of the block.
    foreach ($layout->names() as $name) {
      [$content, $rows[$name]] = $this->extent($layout, $name, $of);
      $measured[$name] = $this->demand($layout->named($name), $content);
    }

    $row = -1;

    // Regions running across share the rows, so a block's row is its row in
    // its own region.
    if ($layout->axis() === Axis::Columns) {
      $natural = $layout->natural($measured);

      foreach ($layout->names() as $name) {
        $row = ($rows[$name] ?? -1) >= 0 ? $rows[$name] + $this->headroom($layout->named($name), $natural) : $row;
      }

      return [$natural, $row];
    }

    $sizes = $layout->arrange($layout->natural($measured), $measured);
    $total = 0;

    foreach ($layout->lines() as $line) {
      $held = 0;

      foreach ($line as $name) {
        if (($rows[$name] ?? -1) >= 0) {
          $row = $total + $rows[$name] + $this->headroom($layout->named($name), $sizes[$name] ?? 0);
        }

        $held = max($held, $sizes[$name] ?? 0);
      }

      $total += $held;
    }

    return [$total, $row];
  }

  /**
   * The rows a region's top edge and top padding take above its contents.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $rows
   *   The rows the layout grants it.
   *
   * @return int
   *   The rows: 1 when a boxed region draws its top edge, plus its top
   *   padding when the grant leaves the padding a row of contents.
   */
  protected function headroom(Region $region, int $rows): int {
    $edge = BorderSide::draws($region->borderSides(), BorderSide::TOP) && $this->styleOf($region) instanceof Border ? 1 : 0;
    $room = max(0, $rows - $this->spent($region, TRUE));

    return $edge + ($room > $this->padding($region, TRUE) ? $region->paddingOf(BorderSide::TOP) : 0);
  }

  /**
   * The rows a region asks the layout for, once its box is counted in.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $content
   *   The rows its contents come to.
   *
   * @return int
   *   The rows.
   */
  protected function demand(Region $region, int $content): int {
    return $content + $this->reserved($region, TRUE);
  }

  /**
   * The rows a region's blocks come to, and which one a block starts on.
   *
   * Counts the same pieces a frame draws. A scrolling region is moved against
   * these numbers, so the measured extent and the drawn extent follow one rule.
   *
   * It measures a region's own blocks, which are the blocks the entered panel
   * holds. Entering a panel starts a layout and does not count as a row.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout the region belongs to.
   * @param string $name
   *   The region name.
   * @param \DrevOps\PhpTui\Block\BlockInterface|null $of
   *   The block to locate, if one is being looked for.
   *
   * @return array{int,int}
   *   The rows its blocks come to, and the first row of the given block - or
   *   -1 when it holds no such block.
   */
  public function extent(LayoutInterface $layout, string $name, ?BlockInterface $of = NULL): array {
    $total = 0;
    $row = -1;
    $spaced = $this->isSpaced();
    $inline = $layout->named($name)->inlinePanel();

    foreach ($this->pieces($layout->named($name)) as $piece) {
      // Every drawn piece has at least 1 row, so a total above 0 means a blank
      // row precedes this piece.
      if ($spaced && $total > 0) {
        $total++;
      }

      $at = array_search($of, $piece['blocks'], TRUE);

      if ($of instanceof BlockInterface && is_int($at)) {
        $row = $total + $piece['offsets'][$at];
      }
      // A block inside the inline panel sits at its row in the panel's own
      // layout.
      elseif ($of instanceof BlockInterface && $inline instanceof Panel && $piece['blocks'] === [$inline]) {
        $inner = $this->reach($inline->regionLayout(), $of)[1];
        $row = $inner >= 0 ? $total + $inner : $row;
      }

      $total += $piece['rows'];
    }

    return [$total, $row];
  }

  /**
   * What a region stacks, piece by piece.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   *
   * @return list<array{rows:int,blocks:list<\DrevOps\PhpTui\Block\BlockInterface>,offsets:list<int>}>
   *   Each piece: the rows it comes to, the blocks drawn in it, and the row
   *   each of those starts on within it.
   */
  protected function pieces(Region $region): array {
    return [
      ...$this->stacked($region->headBlocks(), $region->isPreviewing(), $region->inlinePanel()),
      ...$this->stacked($region->tailBlocks(), $region->isPreviewing()),
    ];
  }

  /**
   * One piece per block, in the order they are drawn.
   *
   * @param list<\DrevOps\PhpTui\Block\BlockInterface> $blocks
   *   The blocks.
   * @param bool $previews
   *   Whether a panel among them draws its preview rather than its row.
   * @param \DrevOps\PhpTui\Block\Panel|null $inline
   *   The inline panel among them that draws its layout in place, if any.
   *
   * @return list<array{rows:int,blocks:list<\DrevOps\PhpTui\Block\BlockInterface>,offsets:list<int>}>
   *   The pieces.
   */
  protected function stacked(array $blocks, bool $previews = FALSE, ?Panel $inline = NULL): array {
    $pieces = [];

    foreach ($blocks as $block) {
      // The entered panel and an inline one draw their own layout in place of
      // their row, so their rows are the rows of that layout.
      if ($block instanceof Panel && ($block->isEntered() || $block === $inline)) {
        $pieces[] = ['rows' => $this->rows($block->regionLayout()), 'blocks' => [$block], 'offsets' => [0]];

        continue;
      }

      // Boxed at the content width, so a block's drawn edges count among its
      // rows exactly as they do when it is drawn.
      $rendered = $this->rendered([$block], $previews, $this->measureWidth())[0] ?? NULL;

      if ($rendered === NULL) {
        continue;
      }

      $pieces[] = [
        'rows' => substr_count($rendered, "\n") + 1,
        'blocks' => [$block],
        'offsets' => [0],
      ];
    }

    return $pieces;
  }

  /**
   * The rows a layout comes to when nothing has sized it.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   *
   * @return int
   *   The rows.
   */
  protected function rows(LayoutInterface $layout): int {
    return $layout->natural($this->measured($layout));
  }

  /**
   * The rows each of a layout's regions comes to, keyed by name.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   *
   * @return array<string,int>
   *   The rows.
   */
  protected function measured(LayoutInterface $layout): array {
    $measured = [];

    foreach ($layout->names() as $name) {
      $measured[$name] = $this->demand($layout->named($name), $this->extent($layout, $name)[0]);
    }

    return $measured;
  }

  /**
   * The columns each of a layout's regions comes to, keyed by name.
   *
   * The measure a layout running across divides its columns by. A
   * content-sized region is as wide as the widest line it draws, plus its
   * edges, its padding and, when it scrolls, the overflow mark at its far
   * edge.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param bool $furnished
   *   Whether its regions hold the furniture a session puts around a form.
   *
   * @return array<string,int>
   *   The columns; 0 for a region sized fixed or by a share, since the layout
   *   reads no measure for it.
   */
  protected function spans(LayoutInterface $layout, bool $furnished = FALSE): array {
    $spans = [];

    foreach ($layout->names() as $name) {
      $region = $layout->named($name);

      // Measuring draws the region's blocks, nested panels included, so only
      // a region whose size depends on the measure is drawn for it.
      if ($region->sizing() !== Sizing::Content) {
        $spans[$name] = 0;

        continue;
      }

      $mark = $region->isScrolling() ? max(Ansi::width($this->chrome()->chromeOverflowMarker(TRUE)), Ansi::width($this->chrome()->chromeOverflowMarker(FALSE))) : 0;
      $spans[$name] = $this->breadth($layout, $name, $furnished) + $mark + $this->reserved($region, FALSE);
    }

    return $spans;
  }

  /**
   * The columns the widest line a region draws takes.
   *
   * Every line is measured, not only the ones a scrolling region shows, so the
   * width does not change as the region scrolls. The blocks are drawn at the
   * content width, as they are when only their rows are counted.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout the region belongs to.
   * @param string $name
   *   The region name.
   * @param bool $furnished
   *   Whether it holds the furniture a session puts around a form, which is
   *   drawn beside an entered panel and measured with it.
   *
   * @return int
   *   The columns, trailing blanks left out.
   */
  protected function breadth(LayoutInterface $layout, string $name, bool $furnished): int {
    $region = $layout->named($name);
    $columns = $this->measureWidth();
    $nested = $this->entered($region) instanceof Panel || $region->inlinePanel() instanceof Panel;

    if ($region->flowAxis() === Axis::Columns && !$nested) {
      $head = $this->widest($this->run(array_values($this->rendered($region->headBlocks(), $region->isPreviewing(), $columns))));
      $tail = $this->widest($this->run(array_values($this->rendered($region->tailBlocks(), $region->isPreviewing()))));

      // The tail sits a column clear of the head, as the 2 runs are drawn.
      return $head + ($tail > 0 ? $tail + 1 : 0);
    }

    $head = $this->arrange($region, $columns, $this->extent($layout, $name)[0], $furnished);

    return $this->widest([...$head, ...$this->tailed($region)]);
  }

  /**
   * The columns the widest of some lines takes.
   *
   * @param list<string> $lines
   *   The lines.
   *
   * @return int
   *   The columns, trailing blanks left out; 0 for no lines.
   */
  protected function widest(array $lines): int {
    return max([0, ...array_map(self::visible(...), $lines)]);
  }

  /**
   * Wrap laid-out rows in the frame that surrounds every region at once.
   *
   * @param list<string> $lines
   *   The rows as the layout arranged them.
   * @param int $columns
   *   The columns the frame spans, including its own.
   *
   * @return list<string>
   *   The framed rows.
   */
  protected function framed(array $lines, int $columns): array {
    $pieces = $this->borders();
    $inner = max(1, $columns - self::CHROME);
    $bar = $pieces->borderPaint($pieces->borderVertical($this->border));

    $out = [$pieces->borderPaint($this->edge($pieces, $this->border, '', $columns, TRUE))];

    foreach ($lines as $line) {
      $out[] = $bar . ' ' . Box::fit($line, $inner) . ' ' . $bar;
    }

    $out[] = $pieces->borderPaint($this->edge($pieces, $this->border, '', $columns, FALSE));

    return $out;
  }

  /**
   * The theme, narrowed to the elements the window chrome composes.
   *
   * @return \DrevOps\PhpTui\Block\Element\ChromeElementsInterface
   *   The theme, able to draw the chrome.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the theme does not implement the elements.
   */
  protected function chrome(): ChromeElementsInterface {
    if (!$this->theme instanceof ChromeElementsInterface) {
      $elements = ChromeElementsInterface::class;

      throw new FormException(Translator::t('@theme cannot draw the window chrome: it does not implement @elements.', [
        '@theme' => $this->theme::class,
        '@elements' => $elements,
      ]));
    }

    return $this->theme;
  }

  /**
   * Draw a layout into a space.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param int $columns
   *   The columns it may fill.
   * @param int $rows
   *   The rows it may fill.
   * @param bool $furnished
   *   Whether its regions hold the furniture a session puts around a form.
   *   Furniture is drawn beside the entered panel rather than replaced by it.
   *   TRUE for a screen's own regions only.
   *
   * @return list<string>
   *   The rows.
   */
  protected function lay(LayoutInterface $layout, int $columns, int $rows, bool $furnished = FALSE): array {
    $lines = $layout->lines();

    if ($lines === []) {
      return [];
    }

    $window = $furnished ? NULL : $this->windowed($layout);

    // A panel entered through a window takes the whole arrangement, not the
    // cell it was previewed in.
    if ($window instanceof Panel) {
      return $this->lay($window->regionLayout(), $columns, $rows);
    }

    $down = $layout->axis() === Axis::Rows;
    $measured = $down ? $this->measured($layout) : $this->spans($layout, $furnished);
    $moves = $down && $layout->isScrolling();

    // An arrangement that scrolls as one surface is drawn whole, as a scrolling
    // region is. Every line takes the cells it comes to, and the visible part
    // is cut afterwards.
    $sizes = $layout->arrange($moves ? max($rows, $layout->natural($measured)) : ($down ? $rows : $columns), $measured);

    if ($down) {
      $out = [];

      foreach ($lines as $line) {
        foreach ($this->abreast($layout, $this->present($line, $measured), $sizes, $columns, $furnished) as $drawn) {
          $out[] = $drawn;
        }
      }

      return $moves ? $this->moved($layout, $out, $columns, $rows) : $out;
    }

    $columns_out = [];

    foreach ($sizes as $name => $size) {
      $columns_out[] = $this->fill($layout->named($name), $size, $rows, $furnished);
    }

    return $this->paste($columns_out, $sizes, $rows);
  }

  /**
   * The regions of a line that draw anything.
   *
   * A window hidden by the answers draws nothing, so the remaining windows on
   * its line share the width between them and no slot is left empty.
   *
   * @param list<string> $line
   *   The regions drawn on the line.
   * @param array<string,int> $measured
   *   The rows each region's contents come to, keyed by name.
   *
   * @return list<string>
   *   The regions that draw anything. A line of 1 region is returned as is,
   *   whether or not that region draws anything.
   */
  protected function present(array $line, array $measured): array {
    if (count($line) < 2) {
      return $line;
    }

    return array_values(array_filter($line, static fn(string $name): bool => ($measured[$name] ?? 0) > 0));
  }

  /**
   * Show the part of an arrangement its space has room for.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The arrangement, which holds the offset.
   * @param list<string> $lines
   *   Every row it drew.
   * @param int $columns
   *   The columns it was given.
   * @param int $rows
   *   The rows it was given.
   *
   * @return list<string>
   *   The visible rows, marked at each edge the contents overflow.
   */
  protected function moved(LayoutInterface $layout, array $lines, int $columns, int $rows): array {
    $content = count($lines);
    $window = $this->scroller->viewport($layout->offset($content, $rows), $content, $rows);
    $shown = $this->scroller->slice($lines, $window->offset, $rows);

    return $this->marked($shown, $columns, $window->isMoreAbove, $window->isMoreBelow);
  }

  /**
   * Draw the regions sharing one line of the axis, side by side.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout, which sets how much of the line each region takes.
   * @param list<string> $names
   *   The regions drawn on it.
   * @param array<string,int> $sizes
   *   The cells of the axis each region was given, keyed by name.
   * @param int $columns
   *   The columns across the line.
   * @param bool $furnished
   *   Whether the regions hold the furniture a session puts around a form.
   *
   * @return list<string>
   *   The rows.
   */
  protected function abreast(LayoutInterface $layout, array $names, array $sizes, int $columns, bool $furnished): array {
    if ($names === []) {
      return [];
    }

    // A line is as deep as the deepest region on it, so its depth does not
    // depend on the order of the regions or on which of them the answers left.
    $rows = max(0, ...array_map(static fn(string $name): int => $sizes[$name] ?? 0, $names));

    if (count($names) === 1) {
      return $this->fill($layout->named($names[0]), $columns, $rows, $furnished);
    }

    $width = $layout->share($columns, count($names), $this->chrome());
    $cells = [];

    foreach ($names as $name) {
      $cells[] = $this->fill($layout->named($name), $width, $rows, $furnished);
    }

    $gutter = str_repeat(' ', max(0, $this->chrome()->chromeGutter()));
    $lines = [];

    for ($row = 0; $row < $rows; $row++) {
      $parts = array_map(static fn(array $cell): string => $cell[$row] ?? '', $cells);

      // The gutters can exceed a narrow frame even at 1-column cells, so the
      // assembled row is clamped to the line as a whole.
      $lines[] = Box::fit(implode($gutter, $parts), $columns);
    }

    return $lines;
  }

  /**
   * The panel entered through a window of an arrangement, if any.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   *
   * @return \DrevOps\PhpTui\Block\Panel|null
   *   The panel, or NULL when no window of it has been entered.
   */
  protected function windowed(LayoutInterface $layout): ?Panel {
    foreach ($layout->names() as $name) {
      $region = $layout->named($name);

      if (!$region->isPreviewing()) {
        continue;
      }

      $entered = $this->entered($region);

      if ($entered instanceof Panel) {
        return $entered;
      }
    }

    return NULL;
  }

  /**
   * Draw a region's blocks into the space it was given.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $columns
   *   The columns it was given.
   * @param int $rows
   *   The rows it was given.
   * @param bool $furnished
   *   Whether it holds the furniture a session puts around a form.
   *
   * @return list<string>
   *   Exactly $rows rows, padded or clipped to fit.
   */
  protected function fill(Region $region, int $columns, int $rows, bool $furnished = FALSE): array {
    $style = $this->styleOf($region);
    $down = $this->spent($region, TRUE);
    $across = $this->spent($region, FALSE);

    // A region too small for both its edges and its contents draws only the
    // contents.
    if (!$style instanceof Border || $rows <= $down || $columns <= $across) {
      return $this->padded($region, $columns, $rows, $furnished);
    }

    return $this->edged($this->padded($region, $columns - $across, $rows - $down, $furnished), $region, $style, $columns);
  }

  /**
   * Draw a region's blocks inside the blank cells it is padded with.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $columns
   *   The columns inside its edges.
   * @param int $rows
   *   The rows inside its edges.
   * @param bool $furnished
   *   Whether it holds the furniture a session puts around a form.
   *
   * @return list<string>
   *   Exactly $rows rows of $columns columns.
   */
  protected function padded(Region $region, int $columns, int $rows, bool $furnished): array {
    $across = $this->padding($region, FALSE);
    $down = $this->padding($region, TRUE);

    // An axis too small for both its padding and the contents draws the
    // contents without that padding, as a region does for its edges.
    $left = $columns > $across ? $region->paddingOf(BorderSide::LEFT) : 0;
    $right = $columns > $across ? $region->paddingOf(BorderSide::RIGHT) : 0;
    $top = $rows > $down ? $region->paddingOf(BorderSide::TOP) : 0;
    $bottom = $rows > $down ? $region->paddingOf(BorderSide::BOTTOM) : 0;

    if ($top + $right + $bottom + $left === 0) {
      return $this->kept($region, $this->packed($region, $columns, $rows, $furnished), $furnished);
    }

    $lines = $this->kept($region, $this->packed($region, $columns - $left - $right, $rows - $top - $bottom, $furnished), $furnished);
    $blank = str_repeat(' ', $columns);

    return [
      ...array_fill(0, $top, $blank),
      ...array_map(static fn(string $line): string => str_repeat(' ', $left) . $line . str_repeat(' ', $right), $lines),
      ...array_fill(0, $bottom, $blank),
    ];
  }

  /**
   * Keep the lines a screen's own region drew, for {@see self::regions()}.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param list<string> $lines
   *   The lines it drew inside its own edges.
   * @param bool $furnished
   *   Whether it is one of the screen's own regions; only those are kept.
   *
   * @return list<string>
   *   The lines, unchanged.
   */
  protected function kept(Region $region, array $lines, bool $furnished): array {
    if ($furnished) {
      $this->regions[$region->name()] = $lines;
    }

    return $lines;
  }

  /**
   * Draw a region's blocks into the space its box left it.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $columns
   *   The columns it may fill.
   * @param int $rows
   *   The rows it may fill.
   * @param bool $furnished
   *   Whether it holds the furniture a session puts around a form.
   *
   * @return list<string>
   *   Exactly $rows rows, padded or clipped to fit.
   */
  protected function packed(Region $region, int $columns, int $rows, bool $furnished = FALSE): array {
    $lines = $this->arrange($region, $columns, $rows, $furnished);
    $tail = $this->tailed($region);
    $held = $this->held($region);

    if ($held !== NULL) {
      return $this->holding($region, $lines, $tail, $held[0], $columns, $rows);
    }

    // A sized region scrolls its contents if it was declared to and clips them
    // otherwise. Both return exactly $rows rows, so the frame keeps the shape
    // the layout computed.
    $content = count($lines);
    $window = $this->scroller->viewport($region->isScrolling() ? $region->offset($content, $rows) : 0, $content, $rows);
    $lines = $this->scroller->slice($lines, $window->offset, $rows);

    // The tail takes the rows the head left, so where the 2 overlap the head
    // keeps its rows and the tail is cut.
    $tail = array_slice($tail, 0, max(0, $rows - count($lines)));

    while (count($lines) < $rows - count($tail)) {
      $lines[] = '';
    }

    foreach ($tail as $line) {
      $lines[] = $line;
    }

    $lines = array_map(fn(string $line): string => $this->clip($line, $columns), $lines);

    // Only a scrolling region is marked. A clipping region is not, because the
    // rows it dropped cannot be reached.
    if (!$region->isScrolling()) {
      return $lines;
    }

    return $this->marked($lines, $columns, $window->isMoreAbove, $window->isMoreBelow);
  }

  /**
   * The rows a scrolling region holds in place at each end of its flow.
   *
   * The start holds the pinned blocks, then the held lines of the first
   * block drawn after them. The end holds the tail, and the blank row before
   * it when the theme spaces blocks, as the region is measured.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   *
   * @return array{int,int}|null
   *   The rows held at the start and at the end, or NULL when the region moves
   *   every row it draws: it does not scroll, its blocks run across, or a
   *   panel in it is entered.
   */
  public function held(Region $region): ?array {
    if (!$region->isScrolling() || $region->flowAxis() === Axis::Columns || $this->entered($region) instanceof Panel || $region->inlinePanel() instanceof Panel) {
      return NULL;
    }

    $previews = $region->isPreviewing();
    $spaced = $this->isSpaced();
    $pinned = $this->down(array_values($this->rendered($region->pinnedBlocks(), $previews, $this->measureWidth())));
    $scrolled = array_slice($region->headBlocks(), count($region->pinnedBlocks()));
    $drawn = $this->rendered($scrolled, $previews, $this->measureWidth());
    $first = array_key_first($drawn);
    // The blank row between the pinned blocks and the first scrolled one is
    // held too, so the window never opens on it.
    $start = count($pinned) + ($spaced && $pinned !== [] && $first !== NULL ? 1 : 0);

    if ($first !== NULL && $scrolled[$first] instanceof TrackCapableInterface) {
      $start += min(max(0, $scrolled[$first]->heldLines()), substr_count($drawn[$first], "\n") + 1);
    }

    $tail = $this->tailed($region);
    $end = count($tail) + ($spaced && $tail !== [] && ($pinned !== [] || $drawn !== []) ? 1 : 0);

    return [$start, $end];
  }

  /**
   * Draw a scrolling region that holds rows in place at each end of its flow.
   *
   * The held rows take the space first, the start before the end, so a
   * region too short for every row cuts the window, then the end.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param list<string> $lines
   *   The rows the blocks packed from its start draw, pinned blocks first.
   * @param list<string> $tail
   *   The rows its tail draws.
   * @param int $start
   *   The rows held at the start.
   * @param int $columns
   *   The columns it may fill.
   * @param int $rows
   *   The rows it may fill.
   *
   * @return list<string>
   *   Exactly $rows rows.
   */
  protected function holding(Region $region, array $lines, array $tail, int $start, int $columns, int $rows): array {
    $gap = $this->isSpaced() && $lines !== [] && $tail !== [];
    $fixed = array_slice($lines, 0, min($start, $rows));
    $run = array_slice($lines, $start);
    $tail = array_slice($tail, 0, max(0, $rows - count($fixed)));
    $gap = $gap && count($fixed) + count($tail) < $rows ? [''] : [];
    $room = max(0, $rows - count($fixed) - count($tail) - count($gap));

    $content = count($run);
    $window = $this->scroller->viewport($region->offset($content, $room), $content, $room);
    $visible = $this->scroller->slice($run, $window->offset, $room);

    while (count($visible) < $room) {
      $visible[] = '';
    }

    $fit = fn(string $line): string => $this->clip($line, $columns);

    // The marks go on the window's edges, since the held rows never move.
    $visible = $this->marked(array_map($fit, $visible), $columns, $window->isMoreAbove, $window->isMoreBelow);

    return [...array_map($fit, $fixed), ...$visible, ...array_map($fit, [...$gap, ...$tail])];
  }

  /**
   * Run a region's blocks the way it was declared they run.
   *
   * An entered panel starts the next layout, so depth comes from nesting and
   * not from a fifth level. Only the renderer has the box the layout must fit,
   * so the recursion happens here.
   *
   * Entering a panel replaces what its region held with the panel's own
   * contents, so the panel's sibling rows are not drawn. Leaving the panel
   * draws every one of them again.
   *
   * A screen's regions are the exception. The blocks beside the panel there
   * are the furniture the session drew around the form, not blocks the form
   * declared.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param int $columns
   *   The columns it was given.
   * @param int $rows
   *   The rows it was given.
   * @param bool $furnished
   *   Whether it holds the furniture a session puts around a form.
   *
   * @return list<string>
   *   The rows, before the region is sized to the space it has.
   */
  protected function arrange(Region $region, int $columns, int $rows, bool $furnished = FALSE): array {
    $entered = $this->entered($region);

    if ($entered instanceof Panel) {
      return $furnished ? $this->within($region, $entered, $columns, $rows) : $this->lay($entered->regionLayout(), $columns, $rows);
    }

    $inline = $region->inlinePanel();

    if ($inline instanceof Panel) {
      [$above, $below] = $this->around($region, $inline, $columns);

      return $this->surround($above, $below, $inline, $columns, $this->spared($region, [...$above, ...$below], $rows));
    }

    $drawn = array_values($this->rendered($region->headBlocks(), $region->isPreviewing(), $columns));

    if ($region->flowAxis() !== Axis::Columns) {
      return $this->down($drawn);
    }

    return $this->across($drawn, array_values($this->rendered($region->tailBlocks(), $region->isPreviewing())), $columns);
  }

  /**
   * The panel a region was entered through, if it holds one.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   *
   * @return \DrevOps\PhpTui\Block\Panel|null
   *   The panel, or NULL when no panel in it is entered.
   */
  protected function entered(Region $region): ?Panel {
    foreach ($region->blocks() as $block) {
      if ($block instanceof Panel && $block->isEntered()) {
        return $block;
      }
    }

    return NULL;
  }

  /**
   * Whether the entered panel is deeper than a given one.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel.
   *
   * @return bool
   *   TRUE when a panel it holds is entered as well.
   */
  protected function deeper(Panel $panel): bool {
    foreach ($panel->blocks() as $block) {
      if ($block instanceof Panel && $block->isEntered()) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Draw the panel a furnished region holds, and the blocks beside it.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel it was entered through.
   * @param int $columns
   *   The columns it was given.
   * @param int $rows
   *   The rows it was given.
   *
   * @return list<string>
   *   The rows.
   */
  protected function within(Region $region, Panel $panel, int $columns, int $rows): array {
    // A deeper entered panel replaces the view, so only that panel is drawn
    // and the furniture is not.
    if ($this->deeper($panel)) {
      return $this->lay($panel->regionLayout(), $columns, $rows);
    }

    [$above, $below] = $this->beside($region, $panel, $columns);

    return $this->surround($above, $below, $panel, $columns, $this->fit($panel, [...$above, ...$below], $rows));
  }

  /**
   * Draw a panel's layout between what was drawn above and below it.
   *
   * @param list<string> $above
   *   What the blocks before the panel drew.
   * @param list<string> $below
   *   What the blocks after the panel drew.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel.
   * @param int $columns
   *   The columns its layout may fill.
   * @param int $rows
   *   The rows its layout may fill.
   *
   * @return list<string>
   *   The rows.
   */
  protected function surround(array $above, array $below, Panel $panel, int $columns, int $rows): array {
    $drawn = $this->lay($panel->regionLayout(), $columns, $rows);

    // The panel stacks as one more block, so it gets the same spacing as any
    // 2 adjacent blocks.
    return $this->down([...$above, ...($drawn === [] ? [] : [implode("\n", $drawn)]), ...$below]);
  }

  /**
   * The rows an inline panel is drawn into.
   *
   * The panel takes every row its region has left once the blocks beside it
   * and the region's tail have theirs.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region the panel is drawn in.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The inline panel placed in it.
   * @param int $rows
   *   The rows inside the region's own edges.
   *
   * @return int
   *   The rows.
   */
  public function spare(Region $region, Panel $panel, int $rows): int {
    [$above, $below] = $this->around($region, $panel, $this->measureWidth());

    return $this->spared($region, [...$above, ...$below], $rows);
  }

  /**
   * The rows left of a region once the blocks beside a panel and its tail draw.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param list<string> $beside
   *   What the blocks drawn beside the panel drew.
   * @param int $rows
   *   The rows inside the region's own edges.
   *
   * @return int
   *   The rows.
   */
  protected function spared(Region $region, array $beside, int $rows): int {
    $tail = $this->tailed($region);
    // The tail is packed against the far end, after a blank row when the
    // theme spaces blocks.
    $gap = $tail !== [] && $this->isSpaced() ? 1 : 0;

    return max(0, $rows - $this->taken($beside) - count($tail) - $gap);
  }

  /**
   * The rows each region of a layout is drawn into.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param int $rows
   *   The rows the layout is given.
   *
   * @return array<string,int>
   *   The rows, keyed by region name. A layout running across gives every
   *   region every row, since its regions share the columns instead.
   */
  public function depths(LayoutInterface $layout, int $rows): array {
    if ($layout->axis() === Axis::Columns) {
      return array_fill_keys($layout->names(), $rows);
    }

    return $this->sizes($layout, $rows);
  }

  /**
   * What a region draws above and below the inline panel it holds.
   *
   * A region whose blocks run across draws no tail of its own after an inline
   * panel takes its head, so its tail draws below the panel instead.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The inline panel placed in it.
   * @param int $columns
   *   The columns the region was given.
   *
   * @return array{list<string>,list<string>}
   *   What the blocks above and below the panel drew.
   */
  protected function around(Region $region, Panel $panel, int $columns): array {
    [$above, $below] = $this->beside($region, $panel, $columns);

    if ($region->flowAxis() === Axis::Columns) {
      $below = [...$below, ...array_values($this->rendered($region->tailBlocks(), FALSE, $columns))];
    }

    return [$above, $below];
  }

  /**
   * What a region draws before the panel it holds, and what it draws after it.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel.
   * @param int $columns
   *   The columns the region was given. A block declaring edges is boxed to
   *   them; 0 leaves every block unboxed.
   *
   * @return array{list<string>,list<string>}
   *   What each of them drew, in the order they were placed.
   */
  protected function beside(Region $region, Panel $panel, int $columns = 0): array {
    $above = [];
    $below = [];
    $seen = FALSE;

    foreach ($region->headBlocks() as $block) {
      if ($block === $panel) {
        $seen = TRUE;

        continue;
      }

      if ($seen) {
        $below[] = $block;

        continue;
      }

      $above[] = $block;
    }

    return [
      array_values($this->rendered($above, FALSE, $columns)),
      array_values($this->rendered($below, FALSE, $columns)),
    ];
  }

  /**
   * The rows a panel takes of a region, once its neighbours have theirs.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel.
   * @param list<string> $beside
   *   What the blocks drawn beside it drew.
   * @param int $rows
   *   The rows the region was given.
   *
   * @return int
   *   The rows.
   */
  protected function fit(Panel $panel, array $beside, int $rows): int {
    return max(0, min($rows - $this->taken($beside), $this->rows($panel->regionLayout())));
  }

  /**
   * The rows the blocks drawn beside a panel take of its region.
   *
   * @param list<string> $beside
   *   What the blocks drawn beside it drew.
   *
   * @return int
   *   The rows, with the spacing between each of them and the panel.
   */
  protected function taken(array $beside): int {
    $spent = 0;

    foreach ($beside as $drawn) {
      $spent += substr_count($drawn, "\n") + 1;
    }

    // Every piece after the first has a blank row above it, and the panel is
    // one of the pieces.
    return $spent + ($this->isSpaced() ? count($beside) : 0);
  }

  /**
   * The rows a region draws at the far end of a flow that runs down.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   *
   * @return list<string>
   *   The rows; empty when no block is packed from the end, or when the flow
   *   runs across and the tail shares the rows rather than following them.
   */
  protected function tailed(Region $region): array {
    if ($region->tailBlocks() === [] || $region->flowAxis() === Axis::Columns) {
      return [];
    }

    return $this->down(array_values($this->rendered($region->tailBlocks(), $region->isPreviewing())));
  }

  /**
   * Mark a region's edges where its contents run past them.
   *
   * @param list<string> $lines
   *   The rows the region returns.
   * @param int $columns
   *   The columns it was given.
   * @param bool $above
   *   Whether there is content above the first row.
   * @param bool $below
   *   Whether there is content below the last row.
   *
   * @return list<string>
   *   The rows, marked at each edge the contents overflow.
   */
  protected function marked(array $lines, int $columns, bool $above, bool $below): array {
    if ($lines === []) {
      return $lines;
    }

    if ($above) {
      $lines[0] = $this->mark($lines[0], $columns, TRUE);
    }

    if ($below) {
      $last = count($lines) - 1;
      $lines[$last] = $this->mark($lines[$last], $columns, FALSE);
    }

    return $lines;
  }

  /**
   * Put an overflow mark at the far edge of one row.
   *
   * @param string $line
   *   The row, already fitted to the columns it was given.
   * @param int $columns
   *   The columns it was given.
   * @param bool $above
   *   Whether the content it points at is above rather than below.
   *
   * @return string
   *   The row, ending in the mark.
   */
  protected function mark(string $line, int $columns, bool $above): string {
    $marker = $this->chrome()->chromeOverflowMarker($above);
    $width = Ansi::width($marker);

    // The mark is drawn at the region's own edge instead of on a separate row,
    // so it takes no row from the contents.
    return $width >= $columns ? $line : $this->clip($line, $columns - $width) . $marker;
  }

  /**
   * Stack rendered blocks down a region, spaced as the theme asks.
   *
   * The theme sets the spacing between blocks and the flow inserts it. A block
   * has no access to its neighbours, so the blank row between 2 blocks is
   * added here.
   *
   * @param list<string> $drawn
   *   The rendered blocks.
   *
   * @return list<string>
   *   The rows.
   */
  protected function down(array $drawn): array {
    $lines = [];
    $spaced = $this->isSpaced();

    foreach ($drawn as $block) {
      if ($spaced && $lines !== []) {
        $lines[] = '';
      }

      foreach (explode("\n", $block) as $line) {
        $lines[] = $line;
      }
    }

    return $lines;
  }

  /**
   * Whether a blank row shows between one block in a region and the next.
   *
   * @return bool
   *   TRUE when the theme asks for the blank row; FALSE when the rows stack
   *   without a gap, and when the theme declares no spacing at all.
   */
  protected function isSpaced(): bool {
    return $this->theme instanceof OccupyCapableInterface && $this->theme->spacing() === Spacing::Padded;
  }

  /**
   * What each block in a region drew, keyed by where it sits in it.
   *
   * @param list<\DrevOps\PhpTui\Block\BlockInterface> $blocks
   *   The blocks.
   * @param bool $previews
   *   Whether a panel among them draws its preview rather than its row.
   * @param int $columns
   *   The columns the region was given. A block declaring edges is boxed to
   *   them; 0 leaves every block unboxed.
   *
   * @return array<int,string>
   *   What each block that drew anything drew.
   */
  protected function rendered(array $blocks, bool $previews = FALSE, int $columns = 0): array {
    $drawn = [];

    foreach ($blocks as $index => $block) {
      // A block hidden by the answers takes no row, not a blank one.
      if ($block instanceof DependCapableInterface && $block->isHidden()) {
        continue;
      }

      $rendered = $previews && $block instanceof Panel ? $block->preview($this->theme) : $block->render($this->theme);

      // A block that drew nothing is skipped too, so the flow adds no spacing
      // around a blank row.
      if ($rendered === '') {
        continue;
      }

      // A block has no access to the space it was given and a box needs that
      // size, so the edges a block declares are drawn here.
      $style = $block instanceof BorderCapableInterface ? $this->styleOf($block) : NULL;
      $drawn[$index] = $style instanceof Border && $columns > 0 ? implode("\n", $this->edged(explode("\n", $rendered), $block, $style, $columns)) : $rendered;
    }

    return $drawn;
  }

  /**
   * Run rendered blocks across a region, from each end of it.
   *
   * @param list<string> $head
   *   The blocks packed from the start of the axis.
   * @param list<string> $tail
   *   The blocks packed from the end of it.
   * @param int $columns
   *   The columns the region was given, which locate the far end.
   *
   * @return list<string>
   *   The rows.
   */
  protected function across(array $head, array $tail, int $columns): array {
    $start = $this->run($head);

    if ($tail === []) {
      return $start;
    }

    $end = $this->run($tail);
    $height = max(count($start), count($end));
    $lines = [];

    for ($row = 0; $row < $height; $row++) {
      $lines[] = $this->met($start[$row] ?? '', $end[$row] ?? '', $columns);
    }

    return $lines;
  }

  /**
   * The 2 runs of 1 row, the second placed against the far edge.
   *
   * @param string $start
   *   What packs from the start of the axis.
   * @param string $end
   *   What packs from the end of it.
   * @param int $columns
   *   The columns the region was given.
   *
   * @return string
   *   The row: the 2 runs, with the second against the far edge and cut
   *   where it would overlap the first.
   */
  protected function met(string $start, string $end, int $columns): string {
    // The start keeps every column it drew, so where the 2 runs overlap the
    // end is cut.
    $room = max(0, $columns - Ansi::width($start) - 1);
    $end = Box::fit($end, min($room, Ansi::width($end)));

    if ($end === '') {
      return rtrim($start);
    }

    return Box::fit($start, $columns - Ansi::width($end)) . $end;
  }

  /**
   * Run rendered blocks along one axis, each at the width it drew.
   *
   * @param list<string> $drawn
   *   The rendered blocks.
   *
   * @return list<string>
   *   The rows.
   */
  protected function run(array $drawn): array {
    $blocks = array_map(static fn(string $block): array => explode("\n", $block), $drawn);
    $widths = array_map(static fn(array $lines): int => max(array_map(Ansi::width(...), $lines)), $blocks);
    $height = $blocks === [] ? 0 : max(array_map(count(...), $blocks));
    $lines = [];

    for ($row = 0; $row < $height; $row++) {
      $parts = [];

      foreach ($blocks as $index => $block) {
        $parts[] = Box::fit($block[$row] ?? '', $widths[$index]);
      }

      $lines[] = rtrim(implode(' ', $parts));
    }

    return $lines;
  }

  /**
   * Paste columns side by side onto shared rows.
   *
   * @param list<list<string>> $columns
   *   Each column's rows.
   * @param array<string,int> $widths
   *   Each column's width, in declaration order.
   * @param int $rows
   *   The rows to produce.
   *
   * @return list<string>
   *   The rows.
   */
  protected function paste(array $columns, array $widths, int $rows): array {
    $widths = array_values($widths);
    $out = [];

    for ($row = 0; $row < $rows; $row++) {
      $parts = [];

      foreach ($columns as $index => $column) {
        $parts[] = Box::fit($column[$row] ?? '', $widths[$index]);
      }

      $out[] = implode('', $parts);
    }

    return $out;
  }

}
