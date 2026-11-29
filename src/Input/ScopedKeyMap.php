<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Input;

/**
 * The resolved bindings for one scope, narrowed for a single field.
 *
 * A field (or the panel controller) holds one of these and asks it whether a
 * key press means an action - {@see matches()} - instead of testing raw key
 * names. It also answers the reverse question - {@see keysFor()} and
 * {@see primary()} - so key hints are rendered from the same source and
 * always match the active bindings. Instances are produced by
 * {@see KeyMap}; a scope resolves every key to at most 1 action or 1
 * caller {@see Command}, so matching is a direct lookup.
 *
 * @package DrevOps\PhpTui\Input
 */
final readonly class ScopedKeyMap {

  /**
   * Construct a scoped map.
   *
   * @param array<string,\DrevOps\PhpTui\Input\Action> $byKey
   *   The action each key triggers, keyed by the key's token.
   * @param array<string,list<\DrevOps\PhpTui\Input\Key>> $byAction
   *   The keys bound to each action, keyed by the action's name.
   * @param list<array{command:\DrevOps\PhpTui\Input\Command,keys:list<\DrevOps\PhpTui\Input\Key>}> $commands
   *   The caller commands and their normalized keys, in declaration order.
   */
  public function __construct(
    protected array $byKey = [],
    protected array $byAction = [],
    protected array $commands = [],
  ) {
  }

  /**
   * Whether a key press triggers an action in this scope.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key pressed.
   * @param \DrevOps\PhpTui\Input\Action $action
   *   The action to test for.
   *
   * @return bool
   *   TRUE when the key is bound to the action.
   */
  public function matches(Key $key, Action $action): bool {
    return $this->action($key) === $action;
  }

  /**
   * The action a key press triggers in this scope.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key pressed.
   *
   * @return \DrevOps\PhpTui\Input\Action|null
   *   The action, or NULL when the key triggers none here.
   */
  public function action(Key $key): ?Action {
    return $this->byKey[$key->token()] ?? NULL;
  }

  /**
   * The keys bound to an action in this scope, in declaration order.
   *
   * @param \DrevOps\PhpTui\Input\Action $action
   *   The action.
   *
   * @return list<\DrevOps\PhpTui\Input\Key>
   *   The keys, empty when the action is unbound here.
   */
  public function keysFor(Action $action): array {
    return $this->byAction[$action->name] ?? [];
  }

  /**
   * The primary (first-declared) key bound to an action, for hint display.
   *
   * @param \DrevOps\PhpTui\Input\Action $action
   *   The action.
   *
   * @return \DrevOps\PhpTui\Input\Key|null
   *   The primary key, or NULL when the action is unbound here.
   */
  public function primary(Action $action): ?Key {
    return $this->keysFor($action)[0] ?? NULL;
  }

  /**
   * The caller command a key press runs in this scope.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key pressed.
   *
   * @return \DrevOps\PhpTui\Input\Command|null
   *   The command, or NULL when the key runs none here.
   */
  public function command(Key $key): ?Command {
    foreach ($this->commands as $entry) {
      foreach ($entry['keys'] as $bound) {
        if ($bound->equals($key)) {
          return $entry['command'];
        }
      }
    }

    return NULL;
  }

  /**
   * The first key a caller command is bound to in this scope, for hints.
   *
   * @param \DrevOps\PhpTui\Input\Command $command
   *   The command.
   *
   * @return \DrevOps\PhpTui\Input\Key|null
   *   The key, or NULL when the command does not run in this scope.
   */
  public function commandKey(Command $command): ?Key {
    foreach ($this->commands as $entry) {
      if ($entry['command'] === $command) {
        return $entry['keys'][0];
      }
    }

    return NULL;
  }

  /**
   * The caller command hints, 1 per command, each led by its first key.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The hints, in declaration order.
   */
  public function commandHints(): array {
    return array_map(static fn(array $entry): Hint => new Hint($entry['command']->label, $entry['keys'][0]), $this->commands);
  }

}
