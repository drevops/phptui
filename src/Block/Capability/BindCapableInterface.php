<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\ScopedKeyMap;

/**
 * A block that says which keys apply while it is in play.
 *
 * A key goes to the innermost block that binds it and only outward from
 * there. The same key can therefore be bound by a block in 1 state and not in
 * another, with no special case.
 *
 * A block lists no keys of its own. It binds the bindings resolved for its
 * scope, so rebinding a key is 1 declaration for the whole form and not 1 per
 * block that draws it.
 *
 * {@see BindCapableTrait} carries the default implementation.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface BindCapableInterface {

  /**
   * Set the bindings this block uses in place of the default ones.
   *
   * @param \DrevOps\PhpTui\Input\KeyMap $keys
   *   The resolved bindings for the whole form.
   *
   * @return static
   *   The block.
   */
  public function bind(KeyMap $keys): static;

  /**
   * The keys that apply while this block is in play.
   *
   * @return \DrevOps\PhpTui\Input\ScopedKeyMap
   *   The bindings resolved for this block's scope.
   */
  public function bindings(): ScopedKeyMap;

  /**
   * Whether a key stops at this block rather than travelling outward.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when it does.
   */
  public function binds(Key $key): bool;

  /**
   * What the keys that stop here do, as labelled fragments.
   *
   * A legend is written from the same fragments, so the advertised keys and
   * the bound keys always match.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The fragments, in the order they are advertised.
   */
  public function hints(): array;

}
