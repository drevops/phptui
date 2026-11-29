<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Condition\ConditionInterface;

/**
 * Dependency behaviour: whether a block is there at all.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
trait DependCapableTrait {

  /**
   * What decides whether this block is there at all.
   */
  protected \Closure|ConditionInterface|null $when = NULL;

  /**
   * Whether this block is off the screen because the answers took it off.
   */
  protected bool $isHidden = FALSE;

  /**
   * The links in the chain of rules leading to this block.
   */
  protected int $depth = 0;

  /**
   * {@inheritdoc}
   */
  public function when(\Closure|ConditionInterface $when): static {
    $this->when = $when;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function condition(): \Closure|ConditionInterface|null {
    return $this->when;
  }

  /**
   * The declared rule deciding whether this block is there at all.
   *
   * A closure condition can be called but not inspected, so it is not
   * returned here: a description of the form has to name the answers a
   * dependency refers to.
   *
   * @return \DrevOps\PhpTui\Condition\ConditionInterface|null
   *   The rule, or NULL when the block is always there or decides for itself.
   */
  public function rule(): ?ConditionInterface {
    return $this->when instanceof ConditionInterface ? $this->when : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function nest(int $depth): static {
    $this->depth = max(0, $depth);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function nesting(): int {
    return $this->depth;
  }

  /**
   * {@inheritdoc}
   */
  public function hide(): static {
    $this->isHidden = TRUE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function reveal(): static {
    $this->isHidden = FALSE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isHidden(): bool {
    return $this->isHidden;
  }

  /**
   * {@inheritdoc}
   */
  public function appliesTo(array $answers = []): bool {
    if ($this->when instanceof ConditionInterface) {
      return $this->when->matches($answers);
    }

    // A closure that declares no parameter ignores what it is handed, so both
    // shapes of condition are called the same way.
    return !$this->when instanceof \Closure || (bool) ($this->when)($answers);
  }

  /**
   * Prefix every row a block draws with the gutter for its chain of rules.
   *
   * @param string $drawn
   *   The rows as the block drew them; newlines separate them.
   * @param string $gutter
   *   The gutter, empty when nothing steps in.
   *
   * @return string
   *   The rows, each laid out after the gutter.
   */
  protected function stepped(string $drawn, string $gutter): string {
    if ($gutter === '') {
      return $drawn;
    }

    // A gutter on a blank row would be invisible trailing space.
    $lines = array_map(static fn(string $line): string => $line === '' ? $line : $gutter . $line, explode("\n", $drawn));

    return implode("\n", $lines);
  }

}
