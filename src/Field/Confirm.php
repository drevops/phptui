<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Field\Capability\StepCapableInterface;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * A yes/no toggle.
 *
 * @package DrevOps\PhpTui\Field
 */
class Confirm extends AbstractField implements StepCapableInterface {

  /**
   * The chosen answer.
   */
  protected bool $isYes;

  /**
   * Construct a confirm field.
   *
   * @param bool $default
   *   The initial choice.
   */
  public function __construct(bool $default = FALSE) {
    $this->isYes = $default;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::Confirm);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->handleCancel($key)) {
      return;
    }

    if ($this->handleAccept($key)) {
      return;
    }

    if ($keys->matches($key, Action::Toggle)) {
      $this->stepBy(1);

      return;
    }

    if ($keys->matches($key, Action::Yes)) {
      $this->isYes = TRUE;

      return;
    }

    if ($keys->matches($key, Action::No)) {
      $this->isYes = FALSE;
    }
  }

  /**
   * {@inheritdoc}
   *
   * The domain is the yes/no pair, so any odd step flips the value.
   */
  public function stepBy(int $delta): void {
    if ($delta % 2 !== 0) {
      $this->isYes = !$this->isYes;
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function liveValue(): mixed {
    return $this->isYes;
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    return $this->renderExclusiveRow($theme, Translator::t('Yes'), $this->isYes) . '  ' . $this->renderExclusiveRow($theme, Translator::t('No'), !$this->isYes);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function hints(): array {
    return [
      new Hint('answer yes or no', Action::Yes, Action::No),
      new Hint('toggle', Action::Toggle),
      ...parent::hints(),
    ];
  }

}
