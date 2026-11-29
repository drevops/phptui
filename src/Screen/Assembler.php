<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Buttons;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Theme\BorderSide;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Puts the standard furniture into a screen.
 *
 * A layout declares regions and names no block, so one layout serves any form.
 * The assembler places each piece in the region the layout states for it. No
 * region is assumed by name: a two-column layout has no header.
 *
 * Every piece goes into the screen's own regions. A form declaration outlives
 * the session driving it, so furniture written into the panel tree would reach
 * the next session.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class Assembler {

  /**
   * Build a screen around a panel.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel filling the body region.
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface|string $layout
   *   The layout name or class the screen is arranged by.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the layout keeps no place for the form itself.
   */
  public function assemble(Panel $panel, LayoutNameInterface|string $layout = LayoutName::Default): Screen {
    $arranged = LayoutManager::create($layout);
    $screen = (new Screen())->layout($arranged);

    $trail = $arranged->furnishes(Furniture::Trail);

    // A layout that keeps no place for a piece draws none of it and is still
    // accepted.
    if ($trail instanceof RegionNameInterface) {
      $screen->in($trail)->add(new Breadcrumb($panel->titleText()));
    }

    $body = $arranged->furnishes(Furniture::Body);

    if (!$body instanceof RegionNameInterface) {
      throw new FormException(Translator::t('Layout "@layout" keeps no place for the form itself, so there is nowhere to draw it.', [
        '@layout' => $arranged::class,
      ]));
    }

    $region = $screen->in($body)->add($panel->enter());
    $declared = $panel->buttonPair();

    // The buttons end the form, not the panel holding the cursor, so they are
    // added beside the panel. Entering a nested panel leaves them behind, the
    // same as that panel's siblings.
    if ($declared->isShown) {
      $region->add($this->actions($declared));
    }

    $keys = $arranged->furnishes(Furniture::Keys);

    if ($keys instanceof RegionNameInterface) {
      $screen->in($keys)->add($this->legend($panel));
    }

    return $screen;
  }

  /**
   * The buttons that end a form, or close a panel drawn over it.
   *
   * @param \DrevOps\PhpTui\Block\Buttons $declared
   *   The pair as the panel they close declares it.
   *
   * @return \DrevOps\PhpTui\Block\Actions
   *   The actions.
   */
  public function actions(Buttons $declared = new Buttons()): Actions {
    // A rule above and below, not a box: the buttons are a compartment of the
    // frame.
    return (new Actions())
      ->border(BorderSide::TOP | BorderSide::BOTTOM)
      ->action(Ending::Submit->value, Translator::t($declared->submitLabel))
      ->action(Ending::Cancel->value, Translator::t($declared->cancelLabel));
  }

  /**
   * The keys a panel offers before anything in it is open.
   *
   * The legend reads the panel's own bindings, so a rebound key changes the
   * advertised line too.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel filling the body region.
   *
   * @return \DrevOps\PhpTui\Block\Legend
   *   The legend.
   */
  protected function legend(Panel $panel): Legend {
    return (new Legend())->advertise($panel->bindings(), ...$panel->hints());
  }

}
