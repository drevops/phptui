<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Input;

use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Translation\Translator;

/**
 * One labelled fragment of a context's key-hint footer.
 *
 * A hint pairs a human label ("move", "accept", "none/all") with the actions
 * whose live keys illustrate it, so the glyphs are rendered from the active
 * bindings - {@see \DrevOps\PhpTui\Theme\DefaultTheme::renderHints()} - and
 * always match a remap. A context - a field or the panel hub - declares an
 * ordered list of these; the theme turns each into a fragment and joins them.
 * Listing 2 actions under 1 label groups their keys ("←/→ none/all").
 * A caller {@see Command} has no action behind it, so its hint names either
 * the command, whose keys are read from the bindings in force, or a key
 * itself.
 *
 * A legend out of room drops hints from the end, and a kept hint only after
 * every hint that is not kept.
 *
 * @package DrevOps\PhpTui\Input
 */
final class Hint {

  /**
   * The label describing what the keys do, in the active language.
   */
  public readonly string $label;

  /**
   * The actions whose primary keys lead the fragment.
   *
   * @var list<\DrevOps\PhpTui\Input\Action>
   */
  public readonly array $actions;

  /**
   * The keys that lead the fragment as they are, after the actions' keys.
   *
   * @var list<\DrevOps\PhpTui\Input\Key>
   */
  public readonly array $keys;

  /**
   * The caller commands whose first keys lead the fragment, after the keys.
   *
   * @var list<\DrevOps\PhpTui\Input\Command>
   */
  public readonly array $commands;

  /**
   * Whether a legend out of room drops this hint last.
   */
  protected bool $isKept = FALSE;

  /**
   * Construct a hint.
   *
   * @param string $label
   *   The English source label describing what the keys do (e.g. "move",
   *   "accept"); translated to the active language.
   * @param \DrevOps\PhpTui\Input\Action|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Input\Command ...$triggers
   *   The actions and commands whose keys illustrate the label, and any keys
   *   that illustrate it directly.
   */
  public function __construct(
    string $label,
    Action|Key|Command ...$triggers,
  ) {
    $this->label = Ansi::sanitizeLine(Translator::t($label));
    $this->actions = array_values(array_filter($triggers, static fn(Action|Key|Command $trigger): bool => $trigger instanceof Action));
    $this->keys = array_values(array_filter($triggers, static fn(Action|Key|Command $trigger): bool => $trigger instanceof Key));
    $this->commands = array_values(array_filter($triggers, static fn(Action|Key|Command $trigger): bool => $trigger instanceof Command));
  }

  /**
   * Construct a hint labelled by the first command it names.
   *
   * @param \DrevOps\PhpTui\Input\Command $command
   *   The command whose label the hint shows, and whose key leads it.
   * @param \DrevOps\PhpTui\Input\Command ...$commands
   *   Further commands whose keys follow under the same label.
   *
   * @return self
   *   The hint.
   */
  public static function for(Command $command, Command ...$commands): self {
    return new self($command->label, $command, ...$commands);
  }

  /**
   * Keep the hint in a legend that runs out of room.
   *
   * The legend drops every hint that is not kept before it drops this one,
   * and still draws the hints it keeps in their declared order.
   *
   * @return static
   *   The hint.
   */
  public function keep(): static {
    $this->isKept = TRUE;

    return $this;
  }

  /**
   * Whether a legend out of room drops this hint last.
   *
   * @return bool
   *   TRUE when the hint is kept.
   */
  public function isKept(): bool {
    return $this->isKept;
  }

}
