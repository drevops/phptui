<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Capability\ActivateCapableInterface;
use DrevOps\PhpTui\Block\Capability\FocusCapableInterface;
use DrevOps\PhpTui\Block\Capability\FocusCapableTrait;
use DrevOps\PhpTui\Block\Capability\RejectCapableInterface;
use DrevOps\PhpTui\Block\Element\ActionsElementsInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The buttons that end the form.
 *
 * Submit, cancel, and any the form declares. A press performs an action and
 * reveals nothing, so the block activates. It is the only block other than a
 * field that refuses anything: the submit is withheld while a required field
 * is empty. Unlike a field, it holds no value while refusing. The block also
 * draws the reason the form cannot be ended yet.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Actions extends AbstractBlock implements ActivateCapableInterface, FocusCapableInterface, RejectCapableInterface {

  use FocusCapableTrait;

  /**
   * The buttons, keyed by name, in declaration order.
   *
   * @var array<string,string>
   */
  protected array $buttons = [];

  /**
   * The name of the button the cursor rests on, if any does.
   */
  protected ?string $selected = NULL;

  /**
   * The name of the button that was pressed, if one was.
   */
  protected ?string $activated = NULL;

  /**
   * The reason the form cannot be ended yet, if there is one.
   */
  protected ?string $refusal = NULL;

  /**
   * Declare a button.
   *
   * @param string $name
   *   The name it is addressed by.
   * @param string $label
   *   The label it draws.
   *
   * @return static
   *   The block.
   */
  public function action(string $name, string $label): static {
    $this->buttons[$name] = Ansi::sanitize($label);
    $this->selected ??= $name;

    return $this;
  }

  /**
   * The names of the buttons, in declaration order.
   *
   * @return list<string>
   *   The names.
   */
  public function names(): array {
    return array_keys($this->buttons);
  }

  /**
   * Rest the cursor on a button.
   *
   * @param string $name
   *   The button name.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the action name is unknown.
   */
  public function select(string $name): static {
    if (!isset($this->buttons[$name])) {
      throw new FormException(Translator::t('Unknown action "@name". This block declares: @names.', [
        '@name' => $name,
        '@names' => implode(', ', $this->names()),
      ]));
    }

    $this->selected = $name;

    return $this;
  }

  /**
   * The button the cursor rests on.
   *
   * @return string|null
   *   The name, or NULL while no button is declared.
   */
  public function selected(): ?string {
    return $this->selected;
  }

  /**
   * Withhold the end of the form, and say why.
   *
   * @param string|null $reason
   *   The reason, or NULL to allow it again.
   *
   * @return static
   *   The block.
   */
  public function refuse(?string $reason): static {
    $this->refusal = $reason === NULL ? NULL : Ansi::sanitize($reason);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function refusal(): ?string {
    return $this->refusal;
  }

  /**
   * {@inheritdoc}
   */
  public function activate(): bool {
    // A refusal leaves the button unpressed, and the reason stays until
    // whatever it names is answered.
    if ($this->refusal !== NULL || $this->selected === NULL) {
      return FALSE;
    }

    $this->activated = $this->selected;

    return TRUE;
  }

  /**
   * The button that was pressed.
   *
   * @return string|null
   *   The name, or NULL while none was.
   */
  public function activated(): ?string {
    return $this->activated;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $elements = $this->elements($theme, ActionsElementsInterface::class, 'actions');
    $parts = [];

    foreach ($this->buttons as $name => $label) {
      // The selected mark shows the button the next key press activates, so an
      // unfocused row marks none.
      $parts[] = $this->isFocused() && $name === $this->selected ? $elements->actionSelected($label) : $elements->actionButton($label);
    }

    $buttons = $elements->actionSelector($this->isFocused()) . ' ' . implode($elements->actionSeparator(), $parts);

    // The reason is drawn directly against the buttons, with no row between
    // them. It is kept off the mark's column, because the mark shows the
    // cursor and the cursor cannot rest on the reason.
    if ($this->refusal !== NULL) {
      return $elements->actionSelector(FALSE) . ' ' . $elements->actionRefusal(Translator::t($this->refusal)) . "\n" . $buttons;
    }

    return $buttons;
  }

}
