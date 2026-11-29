<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Testing;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The scripted terminal a tester runs a session against.
 *
 * Holds the reported terminal size, encodes the scripted input into what the
 * terminal delivers, and strips the captured output for assertions.
 *
 * @package DrevOps\PhpTui\Testing
 */
trait ScriptedTerminalTrait {

  /**
   * The message thrown when a result is read before run() was called.
   */
  protected const string NOT_RUN = 'Call run() before reading the results.';

  /**
   * The reported terminal width.
   */
  protected int $columns = 80;

  /**
   * The reported terminal height.
   */
  protected int $rows = 24;

  /**
   * Set the reported terminal width.
   *
   * @param int $columns
   *   The number of columns, at least 1.
   *
   * @return $this
   *   The tester.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the width is below 1 column, which no frame can be laid out to.
   */
  public function columns(int $columns): static {
    if ($columns < 1) {
      throw new FormException(Translator::t('The terminal width must be at least 1 column.'));
    }

    $this->columns = $columns;

    return $this;
  }

  /**
   * Set the reported terminal height.
   *
   * @param int $rows
   *   The number of rows.
   *
   * @return $this
   *   The tester.
   */
  public function rows(int $rows): static {
    $this->rows = $rows;

    return $this;
  }

  /**
   * Everything the last run() wrote to the terminal.
   *
   * @return string
   *   The captured output, including ANSI escape sequences.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  abstract public function output(): string;

  /**
   * The captured output with its ANSI escape sequences stripped.
   *
   * @return string
   *   The stripped output, convenient for substring assertions.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function display(): string {
    return Ansi::strip($this->output());
  }

  /**
   * Encode scripted input into what the terminal delivers, 1 item per read().
   *
   * @param array<string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick|\DrevOps\PhpTui\Testing\Resize|\DrevOps\PhpTui\Testing\Background> $items
   *   The scripted input: raw keystroke bytes, a Key, or a Tick, Resize or
   *   Background.
   *
   * @return list<string|\DrevOps\PhpTui\Testing\Tick|\DrevOps\PhpTui\Testing\Resize|\DrevOps\PhpTui\Testing\Background>
   *   The input with each Key encoded to its canonical bytes.
   */
  protected function keystrokes(array $items): array {
    $keystrokes = [];

    foreach ($items as $item) {
      $keystrokes[] = $item instanceof Key ? KeyEncoder::encode($item) : $item;
    }

    return $keystrokes;
  }

}
