<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Traits\BuildsThemesTrait;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\DosTheme;
use DrevOps\PhpTui\Theme\Sgr;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that every shipped theme draws a link wherever the default theme does.
 */
#[CoversClass(DefaultTheme::class)]
#[CoversClass(DosTheme::class)]
#[Group('theme')]
final class ThemeLinksTest extends TestCase {

  use BuildsThemesTrait;

  /**
   * A link to draw.
   */
  protected const string LINK = '[Prices](https://example.com/prices)';

  /**
   * The terminal's hyperlink sequence for the link.
   */
  protected const string HYPERLINK = "\033]8;;https://example.com/prices\007Prices\033]8;;\007";

  /**
   * The link as it reads without colour.
   */
  protected const string DEGRADED = 'Prices (https://example.com/prices)';

  /**
   * With colour on, an element draws the hyperlink sequence and its label.
   */
  #[DataProvider('dataProviderElementDrawsHyperlink')]
  public function testElementDrawsHyperlink(ThemeName $name, \Closure $draw, bool $unicode): void {
    $drawn = $draw($this->linkTheme($name, TRUE, $unicode), 'See ' . self::LINK);

    $this->assertStringContainsString(self::HYPERLINK, $drawn);
    $this->assertStringEndsWith('See Prices', Ansi::strip($drawn));
  }

  public static function dataProviderElementDrawsHyperlink(): \Iterator {
    yield from self::elements();
  }

  /**
   * With colour off, an element draws the label and the address as text.
   */
  #[DataProvider('dataProviderElementDrawsAddressWithoutColour')]
  public function testElementDrawsAddressWithoutColour(ThemeName $name, \Closure $draw, bool $unicode): void {
    $drawn = $draw($this->linkTheme($name, FALSE, $unicode), 'See ' . self::LINK);

    $this->assertStringEndsWith('See ' . self::DEGRADED, $drawn);
    $this->assertStringNotContainsString("\033", $drawn);
  }

  public static function dataProviderElementDrawsAddressWithoutColour(): \Iterator {
    yield from self::elements();
  }

  /**
   * A target that is not a web, mail or phone address stays literal text.
   */
  #[DataProvider('dataProviderElementKeepsRefusedTargetLiteral')]
  public function testElementKeepsRefusedTargetLiteral(ThemeName $name, \Closure $draw, bool $unicode): void {
    $drawn = $draw($this->linkTheme($name, TRUE, $unicode), '[Prices](file:///prices)');

    $this->assertStringNotContainsString("\033]8;;", $drawn);
    $this->assertStringEndsWith('[Prices](file:///prices)', Ansi::strip($drawn));
  }

  public static function dataProviderElementKeepsRefusedTargetLiteral(): \Iterator {
    yield from self::elements();
  }

  /**
   * A header names the target it links to, or carries no link.
   */
  #[DataProvider('dataProviderTableHeaderTarget')]
  public function testTableHeaderTarget(ThemeName $name, int $width, bool $is_linked): void {
    $lines = $this->linkTheme($name, TRUE, TRUE, $width)->renderTable(['[apple.example](https://pear.example/)', 'Fruit'], [['12', 'Apple']]);

    $this->assertCount(1, $this->widths($lines));
    $this->assertSame($is_linked, str_contains($lines[1], "\033]8;;https://pear.example/\007"));
    $this->assertSame($is_linked, str_contains(Ansi::strip($lines[1]), 'apple.example (https://pear.example/)'));
  }

  public static function dataProviderTableHeaderTarget(): \Iterator {
    foreach (ThemeName::cases() as $name) {
      yield $name->value . ' fits' => [$name, 76, TRUE];
      yield $name->value . ' clipped inside the target' => [$name, 40, FALSE];
      yield $name->value . ' clipped inside the label' => [$name, 24, FALSE];
    }
  }

  /**
   * Each header is resolved once and keeps its own target.
   */
  #[DataProvider('dataProviderTableHeaderResolvesOnce')]
  public function testTableHeaderResolvesOnce(ThemeName $name): void {
    $theme = $this->linkTheme($name, TRUE, TRUE);

    // The 2 headers show the same text.
    $line = $theme->renderTable(['[Prices](https://example.com/a)', '[Prices](https://example.com/b)'], [])[1];
    $first = strpos($line, "\033]8;;https://example.com/a\007Prices\033]8;;\007");
    $second = strpos($line, "\033]8;;https://example.com/b\007Prices\033]8;;\007");
    $this->assertIsInt($first);
    $this->assertIsInt($second);
    $this->assertLessThan($second, $first);

    // The target holds the source of another link.
    $lines = $theme->renderTable(['[Figs](https://example.com/[Kale](https://example.com/b) c)'], []);
    $this->assertStringContainsString("\033]8;;https://example.com/[Kale](https://example.com/b\007Figs\033]8;;\007 c)", $lines[1]);
    $this->assertCount(1, $this->widths($lines));
  }

  public static function dataProviderTableHeaderResolvesOnce(): \Iterator {
    foreach (ThemeName::cases() as $name) {
      yield $name->value => [$name];
    }
  }

  /**
   * A clipped header carries no link at any width, even one its target holds.
   */
  #[DataProvider('dataProviderClippedTableHeaderHoldsNoLink')]
  public function testClippedTableHeaderHoldsNoLink(ThemeName $name, bool $color): void {
    $source = '[apple.example](https://pear.example/[Kale](https://other.example/k) tail text)';
    $shown = 'apple.example (https://pear.example/[Kale](https://other.example/k) tail text)';
    $clipped = 0;

    foreach (range(12, 100) as $width) {
      $lines = $this->linkTheme($name, $color, TRUE, $width)->renderTable([$source], []);
      $is_whole = str_contains(Ansi::strip($lines[1]), $shown);
      $clipped += $is_whole ? 0 : 1;

      $this->assertCount(1, $this->widths($lines), 'Width ' . $width);
      $this->assertSame($color && $is_whole ? 1 : 0, substr_count($lines[1], "\033]8;;http"), 'Width ' . $width);
      $this->assertStringNotContainsString("\033]8;;https://other.example", $lines[1], 'Width ' . $width);
    }

    // The range covers a clipped header and a whole one.
    $this->assertGreaterThan(0, $clipped);
    $this->assertLessThan(89, $clipped);
  }

  public static function dataProviderClippedTableHeaderHoldsNoLink(): \Iterator {
    foreach (ThemeName::cases() as $name) {
      yield $name->value . ' colour' => [$name, TRUE];
      yield $name->value . ' plain' => [$name, FALSE];
    }
  }

  /**
   * A column fits the header a theme draws, whether or not it resolves links.
   *
   * @param \Closure(int, \DrevOps\PhpTui\Theme\ThemeOptions): \DrevOps\PhpTui\Theme\DefaultTheme $create
   *   Creates the theme.
   * @param bool $resolves
   *   Whether the theme's heading resolves links.
   * @param bool $color
   *   Whether colour is on.
   */
  #[DataProvider('dataProviderCustomHeadingFitsItsColumn')]
  public function testCustomHeadingFitsItsColumn(\Closure $create, bool $resolves, bool $color): void {
    $options = ThemeOptions::create()->with(ThemeOption::Color, $color)->with(ThemeOption::Unicode, TRUE);
    $resolved = $color ? 'Prices' : self::DEGRADED;
    $shown = $resolves ? $resolved : self::LINK;

    foreach (range(12, 90) as $width) {
      $lines = $create($width, $options)->renderTable([self::LINK, 'Fruit'], [['12', 'Apple']]);

      $this->assertCount(1, $this->widths($lines), 'Width ' . $width);
    }

    $lines = $create(90, $options)->renderTable([self::LINK, 'Fruit'], [['12', 'Apple']]);
    $this->assertStringContainsString(' ' . $shown . ' ', Ansi::strip($lines[1]));
    $this->assertSame([strlen($shown) + strlen('Fruit') + 7], $this->widths($lines));
  }

  public static function dataProviderCustomHeadingFitsItsColumn(): \Iterator {
    $themes = [
      'default keeps the source' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DefaultTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::White), $text);
          }

        },
        FALSE,
      ],
      'default resolves links' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DefaultTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::White), $this->linkify($text));
          }

        },
        TRUE,
      ],
      'default calls the parent' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DefaultTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::Italic), parent::heading($text));
          }

        },
        TRUE,
      ],
      'dos keeps the source' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DosTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::White), $text);
          }

        },
        FALSE,
      ],
      'dos resolves links' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DosTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::White), $this->linkify($text));
          }

        },
        TRUE,
      ],
      'dos calls the parent' => [
        static fn(int $width, ThemeOptions $options): DefaultTheme => new class($width, $options) extends DosTheme {

          /**
           * {@inheritdoc}
           */
          #[\Override]
          protected function heading(string $text): string {
            return $this->paint(Sgr::of(Sgr::Italic), parent::heading($text));
          }

        },
        TRUE,
      ],
    ];

    foreach ($themes as $label => [$create, $resolves]) {
      yield $label . ' colour' => [$create, $resolves, TRUE];
      yield $label . ' plain' => [$create, $resolves, FALSE];
    }
  }

  /**
   * Every shipped theme with every element that draws a link.
   */
  protected static function elements(): \Iterator {
    $elements = [
      'field label' => static fn(DefaultTheme $theme, string $text): string => $theme->fieldLabel($text),
      'field description' => static fn(DefaultTheme $theme, string $text): string => $theme->fieldDescription($text),
      'field option' => static fn(DefaultTheme $theme, string $text): string => $theme->fieldOption($text, FALSE),
      'field option description' => static fn(DefaultTheme $theme, string $text): string => $theme->fieldOptionDescription($text),
      'field constraint' => static fn(DefaultTheme $theme, string $text): string => $theme->fieldConstraint($text),
      'panel title' => static fn(DefaultTheme $theme, string $text): string => $theme->panelTitle($text),
      'panel description' => static fn(DefaultTheme $theme, string $text): string => $theme->panelDescription($text),
      'markup title' => static fn(DefaultTheme $theme, string $text): string => $theme->markupTitle($text),
      'markup line' => static fn(DefaultTheme $theme, string $text): string => $theme->markupLine($text),
    ];

    foreach (ThemeName::cases() as $name) {
      foreach ($elements as $element => $draw) {
        yield $name->value . ' ' . $element . ' unicode' => [$name, $draw, TRUE];
        yield $name->value . ' ' . $element . ' ascii' => [$name, $draw, FALSE];
      }
    }
  }

  /**
   * A card draws the link in its title and sizes its box to the drawn text.
   */
  #[DataProvider('dataProviderCardTitle')]
  public function testCardTitle(ThemeName $name, bool $color, bool $unicode): void {
    $lines = $this->linkTheme($name, $color, $unicode)->renderCard(self::LINK, []);
    $shown = $color ? 'Prices' : self::DEGRADED;

    $this->assertCount(3, $lines);
    $this->assertStringContainsString($color ? self::HYPERLINK : self::DEGRADED, $lines[1]);
    $this->assertStringContainsString(' ' . $shown . ' ', Ansi::strip($lines[1]));
    // 1 border and 1 gutter column on each side.
    $this->assertSame([strlen($shown) + 4], $this->widths($lines));
  }

  public static function dataProviderCardTitle(): \Iterator {
    yield from self::displayModes();
  }

  /**
   * A table draws the link in its header and sizes the column to the text.
   */
  #[DataProvider('dataProviderTableHeader')]
  public function testTableHeader(ThemeName $name, bool $color, bool $unicode): void {
    $lines = $this->linkTheme($name, $color, $unicode)->renderTable([self::LINK, 'Fruit'], [['12', 'Apple']]);
    $shown = $color ? 'Prices' : self::DEGRADED;

    $this->assertStringContainsString($color ? self::HYPERLINK : self::DEGRADED, $lines[1]);
    $this->assertStringContainsString(' ' . $shown . ' ', Ansi::strip($lines[1]));
    // 3 bars and 4 gutter columns around the 2 cells.
    $this->assertSame([strlen($shown) + strlen('Fruit') + 7], $this->widths($lines));
  }

  public static function dataProviderTableHeader(): \Iterator {
    yield from self::displayModes();
  }

  /**
   * A header clipped to its column keeps the grid aligned and drops the link.
   */
  #[DataProvider('dataProviderClippedTableHeader')]
  public function testClippedTableHeader(ThemeName $name, bool $color, bool $unicode): void {
    // The frame's own border and padding take 4 of the columns.
    $lines = $this->linkTheme($name, $color, $unicode, 19)->renderTable([self::LINK, 'Fruit'], [['12', 'Apple']]);

    $this->assertSame([15], $this->widths($lines));
    $this->assertStringContainsString($unicode ? 'Pri…' : 'Pric', Ansi::strip($lines[1]));
    $this->assertStringNotContainsString("\033]8;;", $lines[1]);
  }

  public static function dataProviderClippedTableHeader(): \Iterator {
    yield from self::displayModes();
  }

  /**
   * Every shipped theme with every display mode.
   */
  protected static function displayModes(): \Iterator {
    foreach (ThemeName::cases() as $name) {
      yield $name->value . ' colour unicode' => [$name, TRUE, TRUE];
      yield $name->value . ' colour ascii' => [$name, TRUE, FALSE];
      yield $name->value . ' plain unicode' => [$name, FALSE, TRUE];
      yield $name->value . ' plain ascii' => [$name, FALSE, FALSE];
    }
  }

  /**
   * A shipped theme with its display mode pinned.
   */
  protected function linkTheme(ThemeName $name, bool $color, bool $unicode, int $width = 76): DefaultTheme {
    return $this->builtin($name, $width, ThemeOptions::create()->with(ThemeOption::Color, $color)->with(ThemeOption::Unicode, $unicode));
  }

  /**
   * The distinct visible widths of a run of lines.
   *
   * @param list<string> $lines
   *   The lines.
   *
   * @return list<int>
   *   The widths, 1 when the lines are aligned.
   */
  protected function widths(array $lines): array {
    return array_values(array_unique(array_map(Ansi::width(...), $lines)));
  }

}
