<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Terminal;

use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Markup;
use DrevOps\PhpTui\Terminal\MarkupType;
use DrevOps\PhpTui\Terminal\MarkupSegment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the lightweight markup parser.
 */
#[CoversClass(Markup::class)]
#[CoversClass(MarkupSegment::class)]
#[Group('terminal')]
final class MarkupTest extends TestCase {

  public function testParsePlainText(): void {
    $lines = Markup::parse('just text', FALSE);

    $this->assertCount(1, $lines);
    $this->assertFalse($lines[0]->isBullet);
    $this->assertEquals([new MarkupSegment(MarkupType::Text, 'just text')], $lines[0]->segments);
  }

  public function testParseSplitsPhysicalLines(): void {
    $lines = Markup::parse("one\ntwo", FALSE);

    $this->assertCount(2, $lines);
    $this->assertSame('one', $lines[0]->segments[0]->text);
    $this->assertSame('two', $lines[1]->segments[0]->text);
  }

  public function testParseLinkInBothModes(): void {
    foreach ([FALSE, TRUE] as $markdown) {
      $lines = Markup::parse('see [Orchard](https://example.com/orchard) now', $markdown);
      $segments = $lines[0]->segments;

      $this->assertCount(3, $segments);
      $this->assertSame(MarkupType::Text, $segments[0]->type);
      $this->assertSame('see ', $segments[0]->text);
      $this->assertSame(MarkupType::Link, $segments[1]->type);
      $this->assertSame('Orchard', $segments[1]->text);
      $this->assertSame('https://example.com/orchard', $segments[1]->url);
      $this->assertSame(' now', $segments[2]->text);
    }
  }

  public function testParseLeavesNonUrlBracketsLiteral(): void {
    $lines = Markup::parse('pack it [see step 3](later)', TRUE);

    $this->assertCount(1, $lines[0]->segments);
    $this->assertSame(MarkupType::Text, $lines[0]->segments[0]->type);
    $this->assertSame('pack it [see step 3](later)', $lines[0]->segments[0]->text);
  }

  #[DataProvider('dataProviderParseMarkdownMarkersAreLiteralWhenOff')]
  public function testParseMarkdownMarkersAreLiteralWhenOff(string $source): void {
    $lines = Markup::parse($source, FALSE);

    $this->assertCount(1, $lines[0]->segments);
    $this->assertSame(MarkupType::Text, $lines[0]->segments[0]->type);
    $this->assertSame($source, $lines[0]->segments[0]->text);
  }

  public static function dataProviderParseMarkdownMarkersAreLiteralWhenOff(): \Iterator {
    yield 'bold' => ['**bold**'];
    yield 'emphasis' => ['*emphasis*'];
    yield 'code' => ['`code`'];
    yield 'bullet' => ['- bullet'];
  }

  public function testParseBold(): void {
    $segments = Markup::parse('a **two words** b', TRUE)[0]->segments;

    $this->assertSame(MarkupType::Bold, $segments[1]->type);
    $this->assertSame('two words', $segments[1]->text);
  }

  public function testParseEmphasis(): void {
    $segments = Markup::parse('a *ripe* pear', TRUE)[0]->segments;

    $this->assertSame(MarkupType::Emphasis, $segments[1]->type);
    $this->assertSame('ripe', $segments[1]->text);
  }

  public function testParseEmphasisIgnoresSpacedAsterisks(): void {
    $segments = Markup::parse('2 * 3 * 4', TRUE)[0]->segments;

    $this->assertCount(1, $segments);
    $this->assertSame('2 * 3 * 4', $segments[0]->text);
  }

  public function testParseInlineCode(): void {
    $segments = Markup::parse('run `harvest` today', TRUE)[0]->segments;

    $this->assertSame(MarkupType::Code, $segments[1]->type);
    $this->assertSame('harvest', $segments[1]->text);
  }

  public function testParseBulletList(): void {
    $lines = Markup::parse("- apples\n- pears", TRUE);

    $this->assertTrue($lines[0]->isBullet);
    $this->assertSame('apples', $lines[0]->segments[0]->text);
    $this->assertTrue($lines[1]->isBullet);
    $this->assertSame('pears', $lines[1]->segments[0]->text);
  }

  public function testParseBulletKeepsInlineMarkup(): void {
    $line = Markup::parse('* **Ripe** fruit', TRUE)[0];

    $this->assertTrue($line->isBullet);
    $this->assertSame(MarkupType::Bold, $line->segments[0]->type);
    $this->assertSame('Ripe', $line->segments[0]->text);
  }

  public function testLinksLeavesPlainTextUntouched(): void {
    $this->assertSame('no links here', Markup::links('no links here', TRUE));
    $this->assertSame('brackets [only]', Markup::links('brackets [only]', TRUE));
  }

  public function testLinksResolvesToHyperlinkWithColor(): void {
    $out = Markup::links('open [Basket](https://example.com/basket)', TRUE);

    $this->assertSame('open ' . Ansi::link('Basket', 'https://example.com/basket'), $out);
  }

  public function testLinksDegradesWithoutColor(): void {
    $this->assertSame('open Basket (https://example.com/basket)', Markup::links('open [Basket](https://example.com/basket)', FALSE));
  }

  public function testLinksStripsControlBytesFromTarget(): void {
    // A control byte in the target must not survive into the plain degrade,
    // where it would inject a raw escape into the printed output.
    $out = Markup::links("open [Basket](https://example.com/b\033[31m)", FALSE);

    $this->assertSame('open Basket (https://example.com/b[31m)', $out);
    $this->assertStringNotContainsString("\033", $out);
  }

  #[DataProvider('dataProviderHyperlink')]
  public function testHyperlink(string $text, string $url, bool $color, string $expected): void {
    $this->assertSame($expected, Markup::hyperlink($text, $url, $color));
  }

  public static function dataProviderHyperlink(): \Iterator {
    yield 'colour on' => ['Grapes', 'https://example.com/grapes', TRUE, "\033]8;;https://example.com/grapes\007Grapes\033]8;;\007"];
    yield 'colour off' => ['Grapes', 'https://example.com/grapes', FALSE, 'Grapes (https://example.com/grapes)'];
    yield 'empty label uses url' => ['', 'https://example.com/grapes', TRUE, "\033]8;;https://example.com/grapes\007https://example.com/grapes\033]8;;\007"];
    yield 'label equal to url is not doubled' => ['https://example.com', 'https://example.com', FALSE, 'https://example.com'];
    yield 'empty url is plain text' => ['Grapes', '', FALSE, 'Grapes'];
  }

  #[DataProvider('dataProviderWidth')]
  public function testWidth(string $source, bool $markdown, bool $color, int $expected): void {
    $this->assertSame($expected, Markup::width($source, $markdown, $color));
  }

  public static function dataProviderWidth(): \Iterator {
    yield 'plain' => ['carrot', FALSE, TRUE, 6];
    yield 'link colour on measures label' => ['[Kale](https://example.com/kale)', FALSE, TRUE, 4];
    yield 'link colour off measures degrade' => ['[Kale](https://example.com/k)', FALSE, FALSE, strlen('Kale (https://example.com/k)')];
    yield 'bold measures inner text' => ['**Fresh**', TRUE, TRUE, 5];
    yield 'bullet adds marker width' => ['- pears', TRUE, TRUE, 7];
    yield 'widest of several lines' => ["a\nlonger line", FALSE, TRUE, 11];
  }

  /**
   * Tests which targets become links.
   */
  #[DataProvider('dataProviderLinkTargetScheme')]
  public function testLinkTargetScheme(string $url, bool $is_link): void {
    $this->assertSame($is_link, str_contains(Markup::links('[Crates](' . $url . ')', TRUE), "\033]8;;"));
  }

  public static function dataProviderLinkTargetScheme(): \Iterator {
    yield 'web' => ['https://example.com', TRUE];
    yield 'plain web' => ['HTTP://example.com', TRUE];
    yield 'mail' => ['mailto:crates@example.com', TRUE];
    yield 'phone' => ['tel:123', TRUE];
    yield 'local file' => ['file:///orchard', FALSE];
    yield 'another program' => ['crates://open', FALSE];
    yield 'too long' => ['https://' . str_repeat('a', 2048), FALSE];
  }

  /**
   * Tests that a label reading as an address shows the address it opens.
   */
  #[DataProvider('dataProviderLinkLabelThatReadsAsAnAddress')]
  public function testLinkLabelThatReadsAsAnAddress(string $label, string $shown): void {
    $source = '[' . $label . '](https://example.com)';

    $this->assertSame($shown, Ansi::strip(Markup::links($source, TRUE)));
    $this->assertSame(strlen($shown), Markup::width($source, FALSE, TRUE));
  }

  public static function dataProviderLinkLabelThatReadsAsAnAddress(): \Iterator {
    yield 'words' => ['Crates', 'Crates'];
    yield 'the same address' => ['https://example.com', 'https://example.com'];
    yield 'another address' => ['https://orchard.example', 'https://orchard.example (https://example.com)'];
    yield 'a mail address' => ['crates@orchard.example', 'crates@orchard.example (https://example.com)'];
    yield 'a mail scheme' => ['mailto:crates@orchard.example', 'mailto:crates@orchard.example (https://example.com)'];
    yield 'a bare host' => ['orchard.example/crates', 'orchard.example/crates (https://example.com)'];
    yield 'its own host' => ['example.com', 'example.com'];
    yield 'words with a stop' => ['Ripe figs, e.g.', 'Ripe figs, e.g.'];
    yield 'an address with no scheme' => [' www.orchard.example', 'www.orchard.example (https://example.com)'];
    yield 'an address among words' => ['Pay at orchard.example now', 'Pay at orchard.example now (https://example.com)'];
    yield 'a numeric host' => ['192.0.2.7', '192.0.2.7 (https://example.com)'];
    yield 'an address padded past the frame' => ['orchard.example' . str_repeat(' ', 200) . '.', 'orchard.example . (https://example.com)'];
    yield 'a long address' => [
      'https://orchard.example/' . str_repeat('fig', 50),
      'https://orchard.example/figfigfigfigf... (https://example.com)',
    ];
  }

  public function testLabelSplitByFormatCharacterShowsItsTarget(): void {
    $drawn = Ansi::strip(Markup::links("[orchard\u{200B}.example](https://example.com)", TRUE));

    $this->assertStringEndsWith('(https://example.com)', $drawn);
  }

  public function testUnclosedBoldMarkersAreLiteral(): void {
    $source = str_repeat('**a ', 50000);
    $started = hrtime(TRUE);

    $this->assertSame($source, implode('', array_map(static fn(MarkupSegment $segment): string => $segment->text, Markup::parse($source, TRUE)[0]->segments)));
    $this->assertLessThan(5, (hrtime(TRUE) - $started) / 1e9);
  }

  public function testUnclosedBracketsAreLiteral(): void {
    $source = str_repeat('[', 200000);

    $this->assertSame($source, Markup::links($source, TRUE));
    $this->assertSame('[[Crates (https://example.com)', Markup::links('[[[Crates](https://example.com)', FALSE));
  }

}
