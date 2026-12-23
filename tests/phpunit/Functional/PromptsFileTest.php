<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Resolver\InputResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests which prompts are read from a file.
 */
#[CoversClass(InputResolver::class)]
#[Group('resolver')]
final class PromptsFileTest extends TestCase {

  public function testTextOpeningLikeJsonIsNotReadAsPath(): void {
    $origin = (string) getcwd();
    $directory = dirname(__DIR__, 3) . '/.artifacts/tmp/prompts-' . getmypid();
    mkdir($directory, 0777, TRUE);

    try {
      chdir($directory);
      file_put_contents('[crates].json', '{"crate": "pear"}');
      $this->expectException(FormException::class);

      (new InputResolver())->resolve([], '[crates].json', []);
    }
    finally {
      chdir($origin);
      array_map(unlink(...), array_filter([$directory . '/[crates].json'], is_file(...)));
      rmdir($directory);
    }
  }

}
