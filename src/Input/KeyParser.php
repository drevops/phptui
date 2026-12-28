<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Input;

/**
 * Parses a raw terminal byte buffer into a list of keys.
 *
 * Recognizes printable characters (including multi-byte UTF-8 sequences),
 * Enter/Backspace/Tab/Space, the Ctrl-C interrupt, the Ctrl-Z suspend, bare
 * Escape, CSI and SS3 arrows and navigation keys (Home/End/PageUp/PageDown/
 * Delete) with any modifier parameters, and SGR mouse-wheel events.
 * Unrecognized or truncated
 * escape sequences are consumed whole and degrade to Escape, and unknown mouse
 * events are consumed without emitting a key.
 *
 * Text between the bracketed-paste markers becomes pasted characters. A paste
 * spans several reads, so 1 parser must read a whole session.
 *
 * @package DrevOps\PhpTui\Input
 */
class KeyParser {

  /**
   * What a terminal sends before pasted text.
   */
  public const string PASTE_START = "\033[200~";

  /**
   * What a terminal sends after pasted text.
   */
  public const string PASTE_END = "\033[201~";

  /**
   * The shortest part of the start marker held for the next read.
   *
   * Anything shorter is a key of its own.
   */
  protected const int HELD_START_LENGTH = 3;

  /**
   * Whether the bytes being read are pasted.
   */
  protected bool $isPasting = FALSE;

  /**
   * Whether the last pasted byte was a carriage return.
   */
  protected bool $isAfterReturn = FALSE;

  /**
   * The end of the last read, held until the rest of it arrives.
   */
  protected string $held = '';

  /**
   * The start of a marker that the last read ended with, already read as a key.
   */
  protected string $tail = '';

  /**
   * Parse a byte buffer into keys.
   *
   * @param string $bytes
   *   The raw bytes.
   *
   * @return list<\DrevOps\PhpTui\Input\Key>
   *   The parsed keys.
   */
  public function parse(string $bytes): array {
    $bytes = $this->held . $bytes;
    $this->held = '';
    $keys = [];
    $length = strlen($bytes);
    $i = 0;

    // An escape at the end of a read is a key of its own, and can still be the
    // start of a marker.
    $marker = substr(self::PASTE_START, strlen($this->tail));

    $continued = '';

    if ($this->tail !== '' && str_starts_with($bytes, $marker)) {
      $this->isPasting = TRUE;
      $this->isAfterReturn = FALSE;
      $i = strlen($marker);
    }
    elseif ($this->tail !== '' && $bytes !== '' && str_starts_with($marker, $bytes)) {
      // 1 byte is as likely typed, so it is read as a key at once.
      if ($length > 1) {
        $this->held = $bytes;

        return [];
      }

      $continued = $this->tail . $bytes;
    }

    $this->tail = $continued;

    while ($i < $length) {
      if ($this->isPasting) {
        [$pasted, $consumed] = $this->parsePaste($bytes, $i);
        array_push($keys, ...$pasted);
        $i += $consumed;
        continue;
      }

      if (substr_compare($bytes, self::PASTE_START, $i, strlen(self::PASTE_START)) === 0) {
        $this->isPasting = TRUE;
        $this->isAfterReturn = FALSE;
        $i += strlen(self::PASTE_START);
        continue;
      }

      if ($length - $i >= self::HELD_START_LENGTH && str_starts_with(self::PASTE_START, substr($bytes, $i))) {
        $this->held = substr($bytes, $i);
        break;
      }

      if ($this->isPartialCharacter($bytes, $i)) {
        $this->held = substr($bytes, $i);
        break;
      }

      if (in_array(substr($bytes, $i), ["\033", "\033["], TRUE)) {
        $this->tail = substr($bytes, $i);
      }

      if ($bytes[$i] === "\033") {
        [$key, $consumed] = $this->parseEscape($bytes, $i);

        if ($key instanceof Key) {
          $keys[] = $key;
        }

        $i += $consumed;
        continue;
      }

      // A multi-byte UTF-8 sequence is 1 typed character, not several keys.
      $span = $this->utf8Span($bytes, $i);

      if ($span > 1) {
        $keys[] = Key::char(substr($bytes, $i, $span));
        $i += $span;
        continue;
      }

      $keys[] = $this->parseSimple($bytes[$i]);
      $i++;
    }

    return $keys;
  }

  /**
   * Whether the last read ended inside a paste.
   *
   * @return bool
   *   TRUE until the end marker of the paste is read.
   */
  public function isPasting(): bool {
    return $this->isPasting;
  }

  /**
   * Forget what earlier reads left unfinished.
   */
  public function reset(): void {
    $this->isPasting = FALSE;
    $this->isAfterReturn = FALSE;
    $this->held = '';
    $this->tail = '';
  }

  /**
   * Parse pasted bytes, up to the end marker or the end of the read.
   *
   * Control bytes other than line breaks and tabs are dropped. The interrupt is
   * kept and ends the paste, so a terminal that never sends the end marker
   * cannot lock the session.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param int $start
   *   The offset the pasted bytes start at.
   *
   * @return array{list<\DrevOps\PhpTui\Input\Key>,int}
   *   The keys and the number of bytes consumed.
   */
  protected function parsePaste(string $bytes, int $start): array {
    $length = strlen($bytes);
    $keys = [];
    $i = $start;

    while ($i < $length) {
      $rest = $length - $i;

      if (substr_compare($bytes, self::PASTE_END, $i, strlen(self::PASTE_END)) === 0) {
        $this->isPasting = FALSE;

        return [$keys, $i - $start + strlen(self::PASTE_END)];
      }

      $is_partial_marker = $rest < strlen(self::PASTE_END) && str_starts_with(self::PASTE_END, substr($bytes, $i));

      if ($is_partial_marker || $this->isPartialCharacter($bytes, $i)) {
        $this->held = substr($bytes, $i);

        return [$keys, $length - $start];
      }

      $span = $this->utf8Span($bytes, $i);
      $char = substr($bytes, $i, $span);
      $i += $span;

      if ($char === "\x03") {
        $this->isPasting = FALSE;
        $keys[] = Key::named(KeyName::Interrupt);

        return [$keys, $i - $start];
      }

      // CRLF is 1 line break.
      $is_line_end = $char === "\n" && $this->isAfterReturn;
      $this->isAfterReturn = $char === "\r";

      if ($is_line_end) {
        continue;
      }

      $char = $char === "\r" ? "\n" : $char;

      if (!in_array($char, ["\n", "\t"], TRUE) && (ord($char) < 0x20 || $char === "\x7f")) {
        continue;
      }

      $keys[] = Key::pasted($char);
    }

    return [$keys, $length - $start];
  }

  /**
   * Whether the read ends inside the UTF-8 sequence starting at an offset.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param int $start
   *   The offset of the candidate lead byte.
   *
   * @return bool
   *   TRUE when more bytes could complete the character.
   */
  protected function isPartialCharacter(string $bytes, int $start): bool {
    return preg_match('/^(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D', substr($bytes, $start, 4)) === 1;
  }

  /**
   * The byte length of the UTF-8 sequence starting at an offset.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param int $start
   *   The offset of the candidate lead byte.
   *
   * @return int
   *   The sequence length (2-4) when a complete, well-formed multi-byte
   *   sequence starts here; 1 for ASCII, a stray byte or a truncated sequence.
   */
  protected function utf8Span(string $bytes, int $start): int {
    $lead = ord($bytes[$start]);

    $span = match (TRUE) {
      $lead >= 0xC2 && $lead <= 0xDF => 2,
      $lead >= 0xE0 && $lead <= 0xEF => 3,
      $lead >= 0xF0 && $lead <= 0xF4 => 4,
      default => 1,
    };

    if ($span === 1 || $start + $span > strlen($bytes)) {
      return 1;
    }

    for ($i = 1; $i < $span; $i++) {
      $byte = ord($bytes[$start + $i]);

      if ($byte < 0x80 || $byte > 0xBF) {
        return 1;
      }
    }

    return $span;
  }

  /**
   * Parse a single non-escape byte.
   *
   * @param string $char
   *   The byte.
   *
   * @return \DrevOps\PhpTui\Input\Key
   *   The key.
   */
  protected function parseSimple(string $char): Key {
    return match ($char) {
      "\r", "\n" => Key::named(KeyName::Enter),
      "\x7f", "\x08" => Key::named(KeyName::Backspace),
      "\t" => Key::named(KeyName::Tab),
      ' ' => Key::named(KeyName::Space),
      "\x03" => Key::named(KeyName::Interrupt),
      "\x1a" => Key::named(KeyName::Suspend),
      default => Key::char($char),
    };
  }

  /**
   * Parse an escape sequence starting at an offset.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param int $start
   *   The offset of the ESC byte.
   *
   * @return array{\DrevOps\PhpTui\Input\Key|null,int}
   *   The key (or NULL) and the number of bytes consumed.
   */
  protected function parseEscape(string $bytes, int $start): array {
    $length = strlen($bytes);

    if ($start + 1 >= $length) {
      return [Key::named(KeyName::Escape), 1];
    }

    // SS3 (ESC O <final>): the application-cursor-keys form of the arrows and
    // Home/End; the final byte matches its CSI counterpart.
    if ($bytes[$start + 1] === 'O') {
      if ($start + 2 >= $length) {
        return [Key::named(KeyName::Escape), 2];
      }

      $name = $this->csiName($bytes[$start + 2], '');

      return [Key::named($name ?? KeyName::Escape), 3];
    }

    if ($bytes[$start + 1] !== '[') {
      return [Key::named(KeyName::Escape), 1];
    }

    if ($start + 2 < $length && $bytes[$start + 2] === '<') {
      return $this->parseMouse($bytes, $start);
    }

    // Accept the full CSI parameter byte range (digits, ";" and friends) so a
    // modifier sequence such as Shift-Up (ESC [ 1 ; 2 A) is consumed whole
    // rather than leaking its tail as typed characters.
    $j = $start + 2;
    $params = '';

    while ($j < $length && ord($bytes[$j]) >= 0x30 && ord($bytes[$j]) <= 0x3F) {
      $params .= $bytes[$j];
      $j++;
    }

    if ($j >= $length) {
      // Truncated at a read boundary: swallow the scanned prefix rather than
      // leaking it as typed characters.
      return [Key::named(KeyName::Escape), $j - $start];
    }

    $name = $this->csiName($bytes[$j], $params);

    return [Key::named($name ?? KeyName::Escape), $j - $start + 1];
  }

  /**
   * Resolve a CSI final byte (and parameters) to a key name.
   *
   * @param string $final
   *   The final byte.
   * @param string $params
   *   The numeric parameters.
   *
   * @return \DrevOps\PhpTui\Input\KeyName|null
   *   The key name, or NULL when unrecognized.
   */
  protected function csiName(string $final, string $params): ?KeyName {
    return match ($final) {
      'A' => KeyName::Up,
      'B' => KeyName::Down,
      'C' => KeyName::Right,
      'D' => KeyName::Left,
      'H' => KeyName::Home,
      'F' => KeyName::End,
      '~' => $this->tildeName($params),
      default => NULL,
    };
  }

  /**
   * Resolve a `CSI <n> ~` parameter to a key name.
   *
   * @param string $params
   *   The parameter bytes; a modifier after ";" does not change the key.
   *
   * @return \DrevOps\PhpTui\Input\KeyName|null
   *   The key name, or NULL when unrecognized.
   */
  protected function tildeName(string $params): ?KeyName {
    return match (explode(';', $params)[0]) {
      '1', '7' => KeyName::Home,
      '4', '8' => KeyName::End,
      '3' => KeyName::Delete,
      '5' => KeyName::PageUp,
      '6' => KeyName::PageDown,
      default => NULL,
    };
  }

  /**
   * Parse an SGR mouse sequence starting at an offset.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param int $start
   *   The offset of the ESC byte.
   *
   * @return array{\DrevOps\PhpTui\Input\Key|null,int}
   *   The key (or NULL) and the number of bytes consumed.
   */
  protected function parseMouse(string $bytes, int $start): array {
    $length = strlen($bytes);
    $j = $start + 3;
    $data = '';

    while ($j < $length && $bytes[$j] !== 'M' && $bytes[$j] !== 'm') {
      $data .= $bytes[$j];
      $j++;
    }

    if ($j >= $length) {
      // Truncated at a read boundary: swallow the scanned prefix rather than
      // leaking it as typed characters.
      return [Key::named(KeyName::Escape), $j - $start];
    }

    $parts = explode(';', $data);
    $button = (int) $parts[0];
    $name = match ($button) {
      64 => KeyName::MouseWheelUp,
      65 => KeyName::MouseWheelDown,
      default => NULL,
    };

    return [$name instanceof KeyName ? Key::named($name) : NULL, $j - $start + 1];
  }

}
