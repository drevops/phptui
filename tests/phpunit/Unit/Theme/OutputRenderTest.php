<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Primitive\Status;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Traits\BuildsThemesTrait;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\EmberTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Utils\Strings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the theme's standalone output rendering: box, status, definitions.
 */
#[CoversClass(DefaultTheme::class)]
#[CoversClass(EmberTheme::class)]
#[Group('theme')]
final class OutputRenderTest extends TestCase {

  use BuildsThemesTrait;

  public function testBoxDrawsTitledFrameSizedToItsContent(): void {
    $lines = $this->theme(color: FALSE)->renderCard('Welcome', ['Pick your fruit.']);

    $this->assertCount(4, $lines);
    $this->assertStringStartsWith('╭', $lines[0]);
    $this->assertStringContainsString('Welcome', $lines[1]);
    $this->assertStringContainsString('Pick your fruit.', $lines[2]);
    $this->assertStringStartsWith('╰', $lines[3]);

    // Every row is the same width, so the frame closes cleanly.
    $widths = array_map(Ansi::width(...), $lines);
    $this->assertSame([$widths[0]], array_unique($widths));
  }

  public function testBoxWithoutTitleDrawsTheBodyAlone(): void {
    $lines = $this->theme(color: FALSE)->renderCard('', ['Pick your fruit.']);

    $this->assertCount(3, $lines);
    $this->assertStringContainsString('Pick your fruit.', $lines[1]);
  }

  public function testBoxWithNeitherTitleNorBodyRendersNothing(): void {
    $this->assertSame([], $this->theme()->renderCard('', []));
  }

  public function testBoxWrapsLongTitleInsideTheBorder(): void {
    $theme = $this->theme(color: FALSE);
    $title = 'Everything below is picked the morning it ships and nothing at all is charged before the crates leave';
    $lines = $theme->renderCard($title, ['Pick your fruit.']);

    // The title flows onto more rows rather than being clipped, and every row
    // still fits inside the border.
    $this->assertGreaterThan(3, count($lines));

    foreach ($lines as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($line));
    }

    $this->assertStringContainsString('crates', implode(' ', $lines));
  }

  public function testCardPutsItsGridBelowTheBodyInsideTheBorder(): void {
    $lines = $this->theme(color: FALSE)->renderCard('Summary', ['Your order is packed.'], ['Item', 'Count'], [['Apricot', '12']]);

    $body = implode("\n", $lines);

    $this->assertStringContainsString('Summary', $body);
    $this->assertStringContainsString('Your order is packed.', $body);
    $this->assertStringContainsString('Apricot', $body);

    // The grid sits inside the card's own border, so every row closes at the
    // same width and the outer frame is unbroken.
    $widths = array_map(Ansi::width(...), $lines);
    $this->assertSame([$widths[0]], array_unique($widths));

    // A blank row sets the grid off from the body above it.
    $this->assertStringContainsString('│', $lines[3]);
    $this->assertSame('', trim($lines[3], '│ '));
  }

  public function testUnborderedCardIndentsInsteadOfBoxing(): void {
    $lines = $this->theme(color: FALSE)->renderCard('Summary', ['Packed.'], [], [], FALSE);

    $this->assertSame(['  Summary', '  Packed.'], $lines);
  }

  public function testCardWithOnlyGridDrawsTheGridAlone(): void {
    $lines = $this->theme(color: FALSE)->renderCard('', [], ['Item'], [['Apricot']]);

    // With no title or body there is nothing to set the grid off from, so it
    // opens the card rather than following a blank row.
    $this->assertStringContainsString('Item', implode("\n", $lines));
    $this->assertNotSame('', trim($lines[1], '│ '));
  }

  public function testCardNarrowsItsGridToStayInsideTheBorder(): void {
    $theme = new DefaultTheme(30, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));
    $lines = $theme->renderCard('Summary', [], ['Item', 'Count'], [['A very long produce name indeed', '12']]);

    foreach ($lines as $line) {
      $this->assertLessThanOrEqual(30, Ansi::width($line));
    }
  }

  public function testTableDrawsAnAlignedGrid(): void {
    $lines = $this->theme(color: FALSE)->renderTable(['Item', 'Count'], [['Apricot', '12'], ['Carrot', '6']]);

    // Top rule, header row, header rule, two body rows, bottom rule.
    $this->assertCount(6, $lines);
    $this->assertStringStartsWith('╭', $lines[0]);
    $this->assertStringContainsString('Item', $lines[1]);
    $this->assertStringContainsString('Apricot', $lines[3]);
    $this->assertStringContainsString('Carrot', $lines[4]);
    $this->assertStringStartsWith('╰', $lines[5]);

    $widths = array_map(Ansi::width(...), $lines);
    $this->assertSame([$widths[0]], array_unique($widths));
  }

  public function testTableWithoutHeadersDrawsRowsAlone(): void {
    $lines = $this->theme(color: FALSE)->renderTable([], [['Apricot', '12']]);

    $this->assertCount(3, $lines);
    $this->assertStringContainsString('Apricot', $lines[1]);
  }

  /**
   * Tests that a selection marks only the line of the selected row.
   *
   * @param list<string> $headers
   *   The header cells.
   * @param int $selected
   *   The selected row index.
   * @param int $marked
   *   The line index carrying the mark; -1 for none.
   */
  #[DataProvider('dataProviderTableWithSelectionMarksOnlyThatRow')]
  public function testTableWithSelectionMarksOnlyThatRow(array $headers, int $selected, int $marked): void {
    $lines = $this->theme(color: FALSE)->renderTable($headers, [['Apricot'], ['Carrot']], $selected);

    foreach ($lines as $index => $line) {
      $this->assertStringStartsWith($index === $marked ? '❯ ' : '  ', $line);
    }
  }

  public static function dataProviderTableWithSelectionMarksOnlyThatRow(): \Iterator {
    yield 'header, first row' => [['Item'], 0, 3];
    yield 'header, second row' => [['Item'], 1, 4];
    yield 'no header, first row' => [[], 0, 1];
    yield 'no header, second row' => [[], 1, 2];
    yield 'none selected' => [['Item'], -1, -1];
    yield 'index past the rows' => [['Item'], 5, -1];
    yield 'index equal to the row count, header' => [['Item'], 2, -1];
    yield 'index equal to the row count, no header' => [[], 2, -1];
  }

  public function testTableWithSelectionStaysInsideTheFrame(): void {
    $theme = new DefaultTheme(20, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    foreach ($theme->renderTable(['Item'], [['A very long produce name indeed']], 0) as $line) {
      $this->assertLessThanOrEqual(20, Ansi::width($line));
    }
  }

  public function testTableWithSelectionAtItsNarrowestStaysInsideTheFrame(): void {
    // 3 one-character columns need 13 columns, so the grid cannot shrink to
    // the 12 the gutter leaves inside a 14-column frame.
    $theme = new DefaultTheme(14, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    foreach ($theme->renderTable(['A', 'B', 'C'], [['x', 'y', 'z']], 0) as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($line));
    }
  }

  public function testTableWithSelectionHighlightsTheSelectedCells(): void {
    $plain = implode("\n", $this->theme(color: TRUE)->renderTable([], [['Apricot'], ['Carrot']], -1));
    $selected = implode("\n", $this->theme(color: TRUE)->renderTable([], [['Apricot'], ['Carrot']], 1));

    $this->assertNotSame($plain, $selected);
    $this->assertSame(Ansi::strip($plain), str_replace('❯', ' ', Ansi::strip($selected)));
  }

  public function testTableFallsBackToAsciiGlyphs(): void {
    $lines = $this->theme(color: FALSE, unicode: FALSE)->renderTable(['Item'], [['Apricot']]);

    $this->assertStringStartsWith('+', $lines[0]);
    $this->assertStringNotContainsString('╭', implode('', $lines));
  }

  public function testTextWrapsToTheFrameAndKeepsBlankLines(): void {
    $theme = $this->theme(color: FALSE);
    $long = 'The weekly produce box carries apples, pears, plums, carrots, beetroot and a bunch of fresh herbs picked the same morning.';
    $lines = $theme->renderText($long . "\n\nPacked at dawn.");

    $this->assertGreaterThan(2, count($lines));

    foreach ($lines as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($line));
    }

    // The blank source line survives as a blank rendered line.
    $this->assertContains('', $lines);
    $this->assertSame('Packed at dawn.', end($lines));
  }

  public function testTextRendersNothingForAnEmptyString(): void {
    $this->assertSame([''], $this->theme()->renderText(''));
  }

  public function testRuleSpansTheRowWidth(): void {
    $theme = $this->theme(color: FALSE);
    $rule = $theme->renderRule();

    // The row width, not the frame's: a rule sits inside the border like any
    // other row, so it stops where the border's gutter begins.
    $this->assertSame($theme->contentWidth(), Ansi::width($rule));
    $this->assertSame('─', Strings::split($rule)[0]);
  }

  public function testBannerStacksTheLogoAboveItsVersion(): void {
    $lines = $this->theme(color: FALSE)->renderBanner("Produce\nBox", '1.2.3');

    $this->assertSame('Produce', $lines[0]);
    $this->assertSame('Box', $lines[1]);
    $this->assertSame('', $lines[2]);
    $this->assertStringContainsString('1.2.3', $lines[3]);
  }

  public function testBannerWithoutVersionIsTheLogoAlone(): void {
    $this->assertSame(['Produce'], $this->theme(color: FALSE)->renderBanner('Produce', ''));
  }

  public function testBoxWrapsLongBodyTextInsideTheBorder(): void {
    $theme = $this->theme(color: FALSE);
    $long = 'The weekly produce box carries apples, pears, plums, carrots, beetroot and a bunch of fresh herbs picked the same morning.';
    $lines = $theme->renderCard('', [$long]);

    // The sentence flows onto more rows rather than being clipped, and every
    // row still fits the frame.
    $this->assertGreaterThan(3, count($lines));

    foreach ($lines as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($line));
    }

    $this->assertStringContainsString('apples', implode(' ', $lines));
    $this->assertStringContainsString('herbs', implode(' ', $lines));
  }

  public function testBoxKeepsBlankLinesAndSplitsEmbeddedNewlines(): void {
    $lines = $this->theme(color: FALSE)->renderCard('', ['Apples', '', "Pears\r\nPlums"]);

    // Four content rows between the two rules: the blank one is preserved and
    // the CRLF pair splits into two.
    $this->assertCount(6, $lines);
    $this->assertStringContainsString('Apples', $lines[1]);
    $this->assertSame('', trim($lines[2], '│ '));
    $this->assertStringContainsString('Pears', $lines[3]);
    $this->assertStringContainsString('Plums', $lines[4]);
  }

  public function testBoxFallsBackToAsciiGlyphs(): void {
    $lines = $this->theme(color: FALSE, unicode: FALSE)->renderCard('Welcome', ['Fruit']);

    $this->assertStringStartsWith('+', $lines[0]);
    $this->assertStringContainsString('|', $lines[1]);
    $this->assertStringNotContainsString('╭', implode('', $lines));
  }

  public function testBoxCarriesTheThemeBorderAndHeadingColour(): void {
    $lines = $this->theme()->renderCard('Welcome', ['Fruit']);

    // The default dark border is cyan and the heading is bold grey.
    $this->assertStringContainsString("\033[36m", $lines[0]);
    $this->assertStringContainsString("\033[1;90m", $lines[1]);
  }

  #[DataProvider('dataProviderStatusLeadsWithItsOwnGlyph')]
  public function testStatusLeadsWithItsOwnGlyph(Status $status, string $unicode, string $ascii): void {
    $this->assertSame($unicode . ' Ready', $this->theme(color: FALSE)->renderStatus($status, 'Ready'));
    $this->assertSame($ascii . ' Ready', $this->theme(color: FALSE, unicode: FALSE)->renderStatus($status, 'Ready'));
  }

  /**
   * Data provider for testStatusLeadsWithItsOwnGlyph().
   *
   * @return \Iterator<string, array{Status, string, string}>
   *   The status, its Unicode glyph and its ASCII glyph.
   */
  public static function dataProviderStatusLeadsWithItsOwnGlyph(): \Iterator {
    yield 'note' => [Status::Note, '•', '-'];
    yield 'info' => [Status::Info, '›', '>'];
    yield 'success' => [Status::Success, '✓', '+'];
    yield 'warning' => [Status::Warning, '!', '!'];
    yield 'error' => [Status::Error, '✗', 'x'];
  }

  public function testEveryStatusGlyphIsOneColumnWide(): void {
    $theme = $this->theme(color: FALSE);

    // A run of status lines only aligns while no glyph renders double-width; an
    // empty message leaves the glyph alone on the line to measure.
    foreach (Status::cases() as $status) {
      $this->assertSame(1, Ansi::width($theme->renderStatus($status, '')), $status->value);
    }
  }

  #[DataProvider('dataProviderStatusCarriesItsOwnColour')]
  public function testStatusCarriesItsOwnColour(Status $status, string $sgr): void {
    $this->assertStringContainsString($sgr, $this->theme()->renderStatus($status, 'Ready'));
  }

  /**
   * Data provider for testStatusCarriesItsOwnColour().
   *
   * @return \Iterator<string, array{Status, string}>
   *   The status and the SGR the default dark theme paints it with.
   */
  public static function dataProviderStatusCarriesItsOwnColour(): \Iterator {
    yield 'note is grey' => [Status::Note, "\033[90m"];
    yield 'info is the accent' => [Status::Info, "\033[1;36m"];
    yield 'success is green' => [Status::Success, "\033[32m"];
    yield 'warning is the indicator' => [Status::Warning, "\033[1;33m"];
    yield 'error is red' => [Status::Error, "\033[31m"];
  }

  public function testStatusFoldsLineBreaksAndTrimsAnEmptyMessage(): void {
    $theme = $this->theme(color: FALSE);

    $this->assertSame('✓ Packed the box and sealed it', $theme->renderStatus(Status::Success, "Packed the box\nand sealed it"));
    // With no message the glyph stands alone rather than trailing a space.
    $this->assertSame('✓', $theme->renderStatus(Status::Success, ''));
  }

  public function testStatusResolvesLinksInItsMessage(): void {
    $line = $this->theme(color: FALSE)->renderStatus(Status::Info, 'See [the orchard](https://example.com/orchard)');

    // Without colour a link degrades to its label and target in plain text.
    $this->assertStringContainsString('the orchard', $line);
    $this->assertStringContainsString('https://example.com/orchard', $line);
    $this->assertStringNotContainsString('](', $line);
  }

  public function testBuiltinThemeRendersStatusInItsOwnAccent(): void {
    // Ember's highlight is bold orange; an info line inherits it with no
    // per-theme override, exactly as the spinner does.
    $theme = $this->builtin(ThemeName::Ember, ThemeInterface::DEFAULT_WIDTH, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    $this->assertStringContainsString("\033[1;38;5;208m", $theme->renderStatus(Status::Info, 'Packing'));
  }

  public function testDefinitionsAlignValuesInOneColumn(): void {
    $lines = $this->theme(color: FALSE)->renderDefinitions(['Jars' => '12', 'Fruit' => 'Apricot']);

    $this->assertSame(['  Jars   12', '  Fruit  Apricot'], $lines);
  }

  public function testDefinitionsWithNoPairsRenderNothing(): void {
    $this->assertSame([], $this->theme()->renderDefinitions([]));
  }

  public function testDefinitionsKeepLabelWhoseValueIsEmpty(): void {
    $this->assertSame(['  Jars  '], $this->theme(color: FALSE)->renderDefinitions(['Jars' => '']));
  }

  public function testDefinitionsAcceptNumericLabel(): void {
    // A numeric-string key arrives as an integer; it still renders as a label.
    $this->assertSame(['  2024  Apricot'], $this->theme(color: FALSE)->renderDefinitions(['2024' => 'Apricot']));
  }

  public function testDefinitionsFoldLineBreaksInLabelsAndValues(): void {
    $this->assertSame(['  Jars  12 sealed'], $this->theme(color: FALSE)->renderDefinitions(['Jars' => "12\nsealed"]));
  }

  public function testDefinitionsWrapLongValueUnderTheValueColumn(): void {
    $theme = $this->theme(color: FALSE);
    $value = 'Apricot, plum, greengage, damson, mirabelle, quince, medlar, pear, apple and a handful of blackcurrants.';
    $lines = $theme->renderDefinitions(['Fruit' => $value]);

    $this->assertGreaterThan(1, count($lines));
    // The continuation aligns under the value, not under the label.
    $this->assertSame(strpos($lines[0], 'Apricot'), strspn($lines[1], ' '));

    foreach ($lines as $line) {
      $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($line));
    }
  }

  public function testDefinitionsCapRunawayLabelAtHalfTheFrame(): void {
    $theme = $this->theme(color: FALSE);
    $label = str_repeat('long', 40);
    $lines = $theme->renderDefinitions([$label => 'Apricot']);

    // The label is clipped to half the frame, so the value keeps its own room.
    $this->assertStringContainsString('Apricot', $lines[0]);
    $this->assertLessThanOrEqual($theme->contentWidth(), Ansi::width($lines[0]));
  }

  public function testDefinitionsStyleLabelsAndValuesApart(): void {
    $lines = $this->theme()->renderDefinitions(['Jars' => '12']);

    // The value carries the theme's value colour (default dark: green).
    $this->assertStringContainsString("\033[32m", $lines[0]);
    $this->assertStringContainsString('Jars', $lines[0]);
  }

}
