<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Input\ScopedKeyMap;

/**
 * Binding behaviour: the keys that apply while a block is in play.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
trait BindCapableTrait {

  /**
   * The bindings of the whole form, or NULL until some are given.
   */
  protected ?KeyMap $formKeys = NULL;

  /**
   * {@inheritdoc}
   */
  public function bind(KeyMap $keys): static {
    $this->formKeys = $keys;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function bindings(): ScopedKeyMap {
    return $this->keyMap()->scope($this->keyScope());
  }

  /**
   * {@inheritdoc}
   */
  public function binds(Key $key): bool {
    return $this->boundAction($key) instanceof Action || $this->bindings()->command($key) instanceof Command;
  }

  /**
   * The bindings this block resolves its scope against.
   *
   * @return \DrevOps\PhpTui\Input\KeyMap
   *   The bindings it was given, else the default preset.
   */
  protected function keyMap(): KeyMap {
    return $this->formKeys ??= KeyMapManager::create();
  }

  /**
   * The action a key triggers in this block's scope.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return \DrevOps\PhpTui\Input\Action|null
   *   The action it triggers, or NULL when it triggers none here.
   */
  protected function boundAction(Key $key): ?Action {
    $bindings = $this->bindings();

    foreach (Action::cases() as $action) {
      if ($bindings->matches($key, $action)) {
        return $action;
      }
    }

    return NULL;
  }

  /**
   * The scope this block's keys resolve in.
   *
   * @return \DrevOps\PhpTui\Input\Scope
   *   The scope.
   */
  abstract protected function keyScope(): Scope;

}
