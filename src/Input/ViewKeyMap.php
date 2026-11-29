<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Input;

/**
 * A display-only preset: no keyboard bindings, for a screen with no fields.
 *
 * A screen that only shows something, such as a live dashboard, has nothing to
 * navigate, so every keyboard key is left free for caller {@see Command}s. The
 * mouse wheel still scrolls a scrolling region, since it claims no keyboard
 * key. The interrupt and suspend keys need no binding: the session answers
 * them before routing.
 *
 * @package DrevOps\PhpTui\Input
 */
class ViewKeyMap extends DefaultKeyMap {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function bindings(): array {
    return [
      new Binding(Scope::navigation(), Action::ScrollUp, KeyName::MouseWheelUp),
      new Binding(Scope::navigation(), Action::ScrollDown, KeyName::MouseWheelDown),
    ];
  }

}
