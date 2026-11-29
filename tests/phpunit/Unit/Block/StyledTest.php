<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests styled text: a run of text with a tone and a weight.
 */
#[CoversClass(Styled::class)]
#[Group('block')]
final class StyledTest extends TestCase {

  #[DataProvider('dataProviderStyledCarriesItsTextToneAndWeight')]
  public function testStyledCarriesItsTextToneAndWeight(Styled $styled, ?Tone $tone, bool $is_strong): void {
    $this->assertSame('Apple', $styled->text);
    $this->assertSame($tone, $styled->tone);
    $this->assertSame($is_strong, $styled->isStrong);
  }

  public static function dataProviderStyledCarriesItsTextToneAndWeight(): \Iterator {
    yield 'plain' => [new Styled('Apple'), NULL, FALSE];
    yield 'toned' => [new Styled('Apple', Tone::Warning), Tone::Warning, FALSE];
    yield 'strong' => [Styled::strong('Apple'), NULL, TRUE];
    yield 'strong in a tone' => [Styled::strong('Apple', Tone::Accent), Tone::Accent, TRUE];
    yield 'muted' => [Styled::muted('Apple'), Tone::Muted, FALSE];
  }

}
