<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a title in the release notes is drawn as plain text.
 */
#[CoversNothing]
#[Group('release')]
final class ReleaseNotesTest extends TestCase {

  #[DataProvider('dataProviderTitleCharacterIsEscaped')]
  public function testTitleCharacterIsEscaped(string $character): void {
    $config = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/release-drafter.yml');

    $this->assertSame(1, preg_match("/^change-title-escapes: '(.*)'$/m", $config, $matches));
    $this->assertStringContainsString($character, $matches[1] ?? '');
  }

  public static function dataProviderTitleCharacterIsEscaped(): \Iterator {
    yield 'a link' => ['['];
    yield 'a mention' => ['@'];
    yield 'an address with a scheme' => [':'];
    yield 'a bare address' => ['.'];
    yield 'a reference' => ['#'];
    yield 'a code span' => ['`'];
  }

}
