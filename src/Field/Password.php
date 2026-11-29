<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableInterface;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableTrait;
use DrevOps\PhpTui\Field\Capability\RevealCapableInterface;
use DrevOps\PhpTui\Field\Capability\TextEditCapableInterface;
use DrevOps\PhpTui\Field\Capability\TextEditCapableTrait;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Strings;

/**
 * Single-line text input rendered masked; the accepted value stays plain.
 *
 * 2 opt-in enhancements are off by default: a reveal toggle and a confirmation
 * mode.
 *
 * The reveal toggle cycles the live display between hidden, masked and
 * plaintext without touching the stored value. The confirmation mode prompts
 * for the value a second time and rejects a mismatch before accepting.
 *
 * @package DrevOps\PhpTui\Field
 */
class Password extends AbstractField implements TextEditCapableInterface, RevealCapableInterface, PlaceholderCapableInterface {

  use TextEditCapableTrait;
  use PlaceholderCapableTrait;

  /**
   * The current live display mode.
   */
  protected PasswordDisplay $display = PasswordDisplay::Masked;

  /**
   * The stashed first entry while confirming; NULL before or without confirm.
   */
  protected ?string $firstEntry = NULL;

  /**
   * Construct a password field.
   *
   * @param string $default
   *   The initial value (and live input buffer).
   * @param bool $isRevealable
   *   Whether the reveal toggle is enabled.
   * @param bool $isConfirmation
   *   Whether confirmation mode is enabled.
   */
  public function __construct(string $default = '', protected bool $isRevealable = FALSE, protected bool $isConfirmation = FALSE) {
    $this->initTextBuffer($default);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::Password);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->isRevealable && $keys->matches($key, Action::Reveal)) {
      $this->toggleReveal();

      return;
    }

    if ($this->isConfirmation && $keys->matches($key, Action::Accept)) {
      $this->submit();

      return;
    }

    if ($this->handleCancel($key)) {
      return;
    }

    if ($this->handleAccept($key)) {
      return;
    }

    $this->handleTextEditKey($key);
  }

  /**
   * {@inheritdoc}
   *
   * Cycles the live display between hidden, masked and plaintext; inert unless
   * the reveal toggle is enabled. The stored value is never affected.
   */
  public function toggleReveal(): void {
    if (!$this->isRevealable) {
      return;
    }

    $this->display = $this->display->next();
  }

  /**
   * Advance the 2-step confirmation on Enter.
   */
  protected function submit(): void {
    if ($this->firstEntry === NULL) {
      $this->firstEntry = $this->buffer;
      $this->buffer = '';
      $this->cursor = 0;
      $this->error = NULL;

      return;
    }

    if ($this->buffer !== $this->firstEntry) {
      $this->error = Translator::t('Passwords do not match.');
      $this->reset();

      return;
    }

    $this->accept($this->firstEntry);
  }

  /**
   * Clear both entries and return to the first prompt, keeping any error.
   */
  protected function reset(): void {
    $this->firstEntry = NULL;
    $this->buffer = '';
    $this->cursor = 0;
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    $rows = [$this->renderLine($theme)];

    if ($this->firstEntry !== NULL) {
      $rows[] = $this->elements($theme)->fieldState(Translator::t('re-enter to confirm'));
    }

    return implode("\n", $rows);
  }

  /**
   * {@inheritdoc}
   *
   * The reveal toggle is the non-obvious action, so it leads when the field
   * is revealable; otherwise the base accept/cancel hints stand alone.
   */
  #[\Override]
  public function hints(): array {
    if (!$this->isRevealable) {
      return parent::hints();
    }

    return [new Hint('reveal', Action::Reveal), ...parent::hints()];
  }

  /**
   * Render the input line for the current display mode.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme supplying the mask and caret glyphs.
   *
   * @return string
   *   The rendered input line.
   */
  protected function renderLine(ThemeInterface $theme): string {
    // An empty buffer has nothing to conceal, so the placeholder shows in every
    // display mode until a first character is entered.
    $placeholder = $this->placeholderText($this->buffer);
    $elements = $this->elements($theme);

    return match ($this->display) {
      PasswordDisplay::Hidden => $elements->fieldInput('', '', $placeholder),
      PasswordDisplay::Masked => $elements->fieldInput(str_repeat($elements->fieldMask(), $this->cursor), str_repeat($elements->fieldMask(), Strings::length($this->buffer) - $this->cursor), $placeholder),
      PasswordDisplay::Plaintext => $this->renderInputLine($theme, $placeholder),
    };
  }

}
