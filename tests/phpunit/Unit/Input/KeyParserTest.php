<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Input;

use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\KeyParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the raw key parser.
 */
#[CoversClass(KeyParser::class)]
#[Group('input')]
final class KeyParserTest extends TestCase {

  /**
   * Byte buffers parse into the expected key sequence.
   *
   * @param string $bytes
   *   The raw bytes.
   * @param list<string> $expected
   *   The expected key descriptions.
   */
  #[DataProvider('dataProviderParse')]
  public function testParse(string $bytes, array $expected): void {
    $keys = array_map($this->describe(...), (new KeyParser())->parse($bytes));

    $this->assertSame($expected, $keys);
  }

  /**
   * Data provider for testParse().
   *
   * @return \Iterator<string,array{string,list<string>}>
   *   Byte buffers and expected key descriptions.
   */
  public static function dataProviderParse(): \Iterator {
    yield 'chars' => ['abc', ['char:a', 'char:b', 'char:c']];
    yield 'enter cr' => ["\r", ['Enter']];
    yield 'enter lf' => ["\n", ['Enter']];
    yield 'backspace' => ["\x7f", ['Backspace']];
    yield 'tab' => ["\t", ['Tab']];
    yield 'space' => [' ', ['Space']];
    yield 'ctrl-c interrupt' => ["\x03", ['Interrupt']];
    yield 'ctrl-z suspend' => ["\x1a", ['Suspend']];
    yield 'up' => ["\033[A", ['Up']];
    yield 'down' => ["\033[B", ['Down']];
    yield 'right' => ["\033[C", ['Right']];
    yield 'left' => ["\033[D", ['Left']];
    yield 'home csi' => ["\033[H", ['Home']];
    yield 'end csi' => ["\033[F", ['End']];
    yield 'pageup' => ["\033[5~", ['PageUp']];
    yield 'pagedown' => ["\033[6~", ['PageDown']];
    yield 'delete' => ["\033[3~", ['Delete']];
    yield 'home tilde' => ["\033[1~", ['Home']];
    yield 'end tilde' => ["\033[4~", ['End']];
    yield 'bare escape' => ["\033", ['Escape']];
    yield 'escape then char' => ["\033x", ['Escape', 'char:x']];
    yield 'unknown csi degrades' => ["\033[Z", ['Escape']];
    // Modifier parameters (Shift/Ctrl arrows) resolve to the unmodified key
    // and never leak their parameter bytes as typed characters.
    yield 'shift up' => ["\033[1;2A", ['Up']];
    yield 'ctrl right' => ["\033[1;5C", ['Right']];
    yield 'modified delete' => ["\033[3;5~", ['Delete']];
    // SS3 (application cursor keys mode) mirrors the CSI finals.
    yield 'ss3 up' => ["\033OA", ['Up']];
    yield 'ss3 end' => ["\033OF", ['End']];
    yield 'ss3 unknown degrades' => ["\033OZ", ['Escape']];
    yield 'ss3 truncated degrades' => ["\033O", ['Escape']];
    yield 'mouse wheel up' => ["\033[<64;10;5M", ['MouseWheelUp']];
    yield 'mouse wheel down' => ["\033[<65;10;5M", ['MouseWheelDown']];
    yield 'mouse other ignored' => ["\033[<0;1;1M", []];
    yield 'combo' => ["a\033[Bb", ['char:a', 'Down', 'char:b']];
    // A sequence truncated at a read boundary is swallowed whole rather than
    // leaking its scanned prefix as typed characters.
    yield 'truncated csi introducer degrades' => ["\033[", ['Escape']];
    yield 'incomplete csi degrades' => ["\033[1", ['Escape']];
    yield 'incomplete mouse degrades' => ["\033[<1", ['Escape']];
    // A UTF-8 sequence is one typed character, not one key per byte.
    yield 'multibyte char' => ['é', ['char:é']];
    yield 'multibyte between ascii' => ['aéb', ['char:a', 'char:é', 'char:b']];
    yield 'four byte emoji' => ['😀', ['char:😀']];
    yield 'stray continuation byte stays a byte' => ["\x80", ["char:\x80"]];
  }

  /**
   * Pasted bytes parse into pasted characters, however the reads cut them.
   *
   * @param list<string> $reads
   *   The bytes each read delivers.
   * @param list<string> $expected
   *   The expected key descriptions.
   */
  #[DataProvider('dataProviderParsePaste')]
  public function testParsePaste(array $reads, array $expected): void {
    $parser = new KeyParser();
    $keys = [];

    foreach ($reads as $bytes) {
      array_push($keys, ...array_map($this->describe(...), $parser->parse($bytes)));
    }

    $this->assertSame($expected, $keys);
  }

  /**
   * Data provider for testParsePaste().
   *
   * @return \Iterator<string,array{list<string>,list<string>}>
   *   The reads and the expected key descriptions.
   */
  public static function dataProviderParsePaste(): \Iterator {
    yield 'typed around a paste' => [["a\033[200~b\033[201~c"], ['char:a', 'pasted:b', 'char:c']];
    yield 'an empty paste' => [["\033[200~\033[201~\r"], ['Enter']];
    yield 'line breaks fold to newlines' => [["\033[200~a\rb\r\nc\n\033[201~"], ['pasted:a', "pasted:\n", 'pasted:b', "pasted:\n", 'pasted:c', "pasted:\n"]];
    yield 'a line break split across reads' => [["\033[200~\r", "\na\033[201~"], ["pasted:\n", 'pasted:a']];
    yield 'control bytes are dropped' => [["\033[200~\x05\033[2J\x1a\x7f\033[201~"], ['pasted:[', 'pasted:2', 'pasted:J']];
    yield 'an end marker split across reads' => [["\033[200~a\033[20", "1~\r"], ['pasted:a', 'Enter']];
    yield 'an escape that starts no marker' => [["\033[200~a\033", 'b'], ['pasted:a', 'pasted:b']];
    yield 'a start marker split across reads' => [["\033[20", "0~a\033[201~"], ['pasted:a']];
    yield 'a start marker split after the escape' => [["\033", "[200~q\r\033[201~"], ['Escape', 'pasted:q', "pasted:\n"]];
    yield 'a start marker split after the bracket' => [["\033[", "200~q\033[201~"], ['Escape', 'pasted:q']];
    yield 'a start marker split 3 ways' => [["\033", '[2', "00~q\r\033[201~"], ['Escape', 'pasted:q', "pasted:\n"]];
    yield 'a start marker split byte by byte' => [["\033", '[', '200~', "q\033[201~"], ['Escape', 'char:[', 'pasted:q']];
    yield 'a held continuation that starts no marker' => [["\033", '[2', 'x'], ['Escape', 'char:[', 'char:2', 'char:x']];
    yield 'an escape before typed digits' => [["\033", '2'], ['Escape', 'char:2']];
    yield 'a typed character split across reads' => [["\xE2", "\x82\xACa"], ['char:€', 'char:a']];
    yield 'a held prefix that ends as a key' => [["\033[2", '~'], ['Escape']];
    yield 'a character split across reads' => [["\033[200~\xC3", "\xA9\033[201~"], ['pasted:é']];
    yield 'an interrupt ends the paste' => [["\033[200~a\x03b"], ['pasted:a', 'Interrupt', 'char:b']];
  }

  public function testResetForgetsAnUnfinishedPaste(): void {
    $parser = new KeyParser();
    $parser->parse("\033[200~figs\033[20");
    $parser->reset();

    $this->assertSame(['char:q'], array_map($this->describe(...), $parser->parse('q')));
  }

  /**
   * Describe a key for assertion.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return string
   *   The description.
   */
  protected function describe(Key $key): string {
    if ($key->isChar()) {
      return ($key->isPasted ? 'pasted:' : 'char:') . ($key->char ?? '');
    }

    return $key->name instanceof KeyName ? $key->name->name : '?';
  }

}
