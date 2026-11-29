<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Tests\Traits\ResetsTranslatorTrait;
use DrevOps\PhpTui\Theme\ThemeManager;
use DrevOps\PhpTui\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Guards the exception split across the source.
 *
 * A wrong declaration or configuration throws a FormException with a
 * translated message; a call in the wrong state throws a \LogicException.
 */
#[CoversNothing]
final class ExceptionConventionTest extends TestCase {

  use ResetsTranslatorTrait;

  /**
   * Source files allowed to build a FormException from an untranslated message.
   *
   * The translator cannot translate its own failure to load a catalog.
   */
  protected const array UNTRANSLATED = ['Translation/Translator.php'];

  public function testSourceThrowsNoReplacedSplException(): void {
    $found = [];

    foreach ($this->sources() as $relative => $tokens) {
      foreach ($tokens as $i => $token) {
        if (!is_array($token) || $token[0] !== T_NEW) {
          continue;
        }

        $class = $this->shortName($this->nextToken($tokens, $i));

        if (in_array($class, ['InvalidArgumentException', 'UnexpectedValueException', 'OutOfBoundsException'], TRUE)) {
          $found[] = sprintf('%s:%d %s', $relative, $token[2], $class);
        }
      }
    }

    $this->assertSame([], $found, 'Throw FormException for a wrong declaration and \LogicException for misuse.');
  }

  public function testEveryFormExceptionMessageIsTranslated(): void {
    $found = [];

    foreach ($this->sources() as $relative => $tokens) {
      if (in_array($relative, self::UNTRANSLATED, TRUE)) {
        continue;
      }

      foreach ($tokens as $i => $token) {
        if (!is_array($token) || $token[0] !== T_NEW || $this->shortName($this->nextToken($tokens, $i)) !== 'FormException') {
          continue;
        }

        // Step over the class name and the opening parenthesis.
        $start = $this->index($tokens, $i, 2);
        $call = [];

        for ($step = 0; $step < 4; $step++) {
          $call[] = $this->nextToken($tokens, $this->index($tokens, $start, $step));
        }

        $call[0] = $this->shortName($call[0]);

        if ($call !== ['Translator', '::', 't', '(']) {
          $found[] = sprintf('%s:%d', $relative, $token[2]);
        }
      }
    }

    $this->assertSame([], $found, 'Pass every FormException message through Translator::t().');
  }

  public function testFormExceptionMessageIsLocalized(): void {
    Translator::setShared(new Translator('uk'));

    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Невідома тема "bogus"');

    ThemeManager::create('bogus');
  }

  /**
   * The token streams of every source file, keyed by path under src/.
   *
   * @return array<string,list<array{int,string,int}|string>>
   *   The tokens of each file.
   */
  protected function sources(): array {
    $root = dirname(__DIR__, 3) . '/src/';
    $sources = [];

    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

    foreach ($iterator as $entry) {
      if (!$entry instanceof \SplFileInfo || $entry->getExtension() !== 'php') {
        continue;
      }

      $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root)));
      $sources[$relative] = token_get_all((string) file_get_contents($entry->getPathname()));
    }

    ksort($sources);

    return $sources;
  }

  /**
   * The class name without its namespace, however the source spells it.
   *
   * An imported, qualified and fully qualified name of 1 class compare equal.
   *
   * @param string $name
   *   The class name as written.
   *
   * @return string
   *   The unqualified name.
   */
  protected function shortName(string $name): string {
    $position = strrpos($name, '\\');

    return $position === FALSE ? $name : substr($name, $position + 1);
  }

  /**
   * The text of the first significant token after an index.
   *
   * @param list<array{int,string,int}|string> $tokens
   *   The token stream.
   * @param int $index
   *   The index to read past.
   *
   * @return string
   *   The token text, or an empty string at the end of the stream.
   */
  protected function nextToken(array $tokens, int $index): string {
    $next = $this->index($tokens, $index, 1);
    $token = $tokens[$next] ?? '';

    return is_array($token) ? $token[1] : $token;
  }

  /**
   * The index of the nth significant token after an index.
   *
   * @param list<array{int,string,int}|string> $tokens
   *   The token stream.
   * @param int $index
   *   The index to read past.
   * @param int $steps
   *   How many significant tokens to step over.
   *
   * @return int
   *   The index reached.
   */
  protected function index(array $tokens, int $index, int $steps): int {
    $count = count($tokens);

    while ($steps > 0 && ++$index < $count) {
      $token = $tokens[$index];

      if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE)) {
        continue;
      }

      $steps--;
    }

    return $index;
  }

}
