<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Terminal;

/**
 * Pure terminal control sequences (alternate screen, cursor, mouse, paste).
 *
 * Kept separate from I/O so the sequences are unit-testable; a Terminal writes
 * them to the real TTY.
 *
 * @package DrevOps\PhpTui\Terminal
 */
final class TerminalControl {

  /**
   * Enter the alternate screen buffer (disables native scrollback).
   *
   * @return string
   *   The control sequence.
   */
  public static function altScreenOn(): string {
    return Ansi::ESC . '[?1049h';
  }

  /**
   * Leave the alternate screen buffer.
   *
   * @return string
   *   The control sequence.
   */
  public static function altScreenOff(): string {
    return Ansi::ESC . '[?1049l';
  }

  /**
   * Hide the cursor.
   *
   * @return string
   *   The control sequence.
   */
  public static function hideCursor(): string {
    return Ansi::ESC . '[?25l';
  }

  /**
   * Show the cursor.
   *
   * @return string
   *   The control sequence.
   */
  public static function showCursor(): string {
    return Ansi::ESC . '[?25h';
  }

  /**
   * Enable SGR mouse tracking.
   *
   * @return string
   *   The control sequence.
   */
  public static function mouseOn(): string {
    return Ansi::ESC . '[?1000h' . Ansi::ESC . '[?1006h';
  }

  /**
   * Disable SGR mouse tracking.
   *
   * @return string
   *   The control sequence.
   */
  public static function mouseOff(): string {
    return Ansi::ESC . '[?1000l' . Ansi::ESC . '[?1006l';
  }

  /**
   * Have the terminal mark pasted text (bracketed paste).
   *
   * @return string
   *   The control sequence.
   */
  public static function pasteOn(): string {
    return Ansi::ESC . '[?2004h';
  }

  /**
   * Stop the terminal marking pasted text.
   *
   * @return string
   *   The control sequence.
   */
  public static function pasteOff(): string {
    return Ansi::ESC . '[?2004l';
  }

  /**
   * Clear the screen and home the cursor.
   *
   * @return string
   *   The control sequence.
   */
  public static function clear(): string {
    return Ansi::ESC . '[2J' . Ansi::ESC . '[H';
  }

  /**
   * Erase the whole current line, leaving the cursor where it is.
   *
   * @return string
   *   The control sequence.
   */
  public static function eraseLine(): string {
    return Ansi::ESC . '[2K';
  }

  /**
   * Erase from the cursor to the end of the current line.
   *
   * @return string
   *   The control sequence.
   */
  public static function eraseToLineEnd(): string {
    return Ansi::ESC . '[K';
  }

  /**
   * Query the terminal's background colour (OSC 11).
   *
   * @return string
   *   The control sequence.
   */
  public static function queryBackground(): string {
    return Ansi::ESC . ']11;?' . "\007";
  }

  /**
   * The full restore sequence (paste and mouse off, cursor shown, main screen).
   *
   * @return string
   *   The control sequence.
   */
  public static function restore(): string {
    return self::pasteOff() . self::mouseOff() . self::showCursor() . self::altScreenOff();
  }

}
