<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field\Capability;

use DrevOps\PhpTui\Block\Element\FieldElementsInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Scroller;
use DrevOps\PhpTui\Screen\Viewport;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Paging behaviour: window a long list to a page that follows the cursor.
 *
 * @package DrevOps\PhpTui\Field\Capability
 */
trait PagingCapableTrait {

  /**
   * The page size applied when a field declares none.
   */
  public const int DEFAULT_PAGE_SIZE = 10;

  /**
   * The number of rows shown at once before the list pages.
   */
  protected int $pageSize = self::DEFAULT_PAGE_SIZE;

  /**
   * The index of the first visible row under paging.
   */
  protected int $offset = 0;

  /**
   * The number of rows shown at once before the list pages.
   *
   * @return int
   *   The effective page size.
   */
  public function pageSize(): int {
    return $this->pageSize;
  }

  /**
   * Resolve the effective page size, rejecting a non-positive declared value.
   *
   * The builder rejects a non-positive page size, but a field may be
   * constructed directly, so the invariant is enforced here too.
   *
   * @param int|null $page_size
   *   The declared page size, or NULL to use the default.
   *
   * @return int
   *   The effective page size.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a declared page size is not positive.
   */
  protected function resolvePageSize(?int $page_size): int {
    if ($page_size !== NULL && $page_size < 1) {
      throw new FormException(Translator::t('Page size must be a positive integer, @size given.', [
        '@size' => $page_size,
      ]));
    }

    return $page_size ?? self::DEFAULT_PAGE_SIZE;
  }

  /**
   * Compute the cursor-visible paging window, storing its offset.
   *
   * @param int $total
   *   The total number of option rows.
   * @param int $cursor
   *   The cursor row index (a negative cursor pins the window to the top).
   *
   * @return \DrevOps\PhpTui\Screen\Viewport
   *   The window: its offset and whether rows are scrolled off above or below.
   */
  protected function pageViewport(int $total, int $cursor): Viewport {
    $viewport = (new Scroller())->follow($total, $this->pageSize, max(0, $cursor), $this->offset);
    $this->offset = $viewport->offset;

    return $viewport;
  }

  /**
   * Wrap rendered rows with the scroll indicators for a paging window.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param list<string> $rows
   *   The rendered visible rows.
   * @param \DrevOps\PhpTui\Screen\Viewport $viewport
   *   The paging window.
   *
   * @return list<string>
   *   The rows, with an indicator line for each scrolled-off side.
   */
  protected function wrapScrolled(ThemeInterface $theme, array $rows, Viewport $viewport): array {
    $lines = [];

    if ($viewport->isMoreAbove) {
      $lines[] = '  ' . $this->overflow($theme)->fieldOverflowMarker(TRUE);
    }

    $lines = array_merge($lines, $rows);

    if ($viewport->isMoreBelow) {
      $lines[] = '  ' . $this->overflow($theme)->fieldOverflowMarker(FALSE);
    }

    return $lines;
  }

  /**
   * The theme, narrowed to the elements that draw the overflow mark.
   *
   * The mark is the field's own element, not the chrome's, because a field
   * draws only what it owns. A theme that styles the 2 marks alike declares
   * the style in both elements.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   *
   * @return \DrevOps\PhpTui\Block\Element\FieldElementsInterface
   *   The theme, able to draw the mark.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the theme does not implement the elements.
   */
  protected function overflow(ThemeInterface $theme): FieldElementsInterface {
    if (!$theme instanceof FieldElementsInterface) {
      throw new FormException(Translator::t('@theme cannot draw an overflow mark: it does not implement @interface.', [
        '@theme' => $theme::class,
        '@interface' => FieldElementsInterface::class,
      ]));
    }

    return $theme;
  }

}
