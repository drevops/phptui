<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\Cells;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Capability\RowSelectionCapableTrait;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Fixtures\Block\Crate;
use DrevOps\PhpTui\Tests\Fixtures\Theme\BlankTheme;
use DrevOps\PhpTui\Tests\Fixtures\Theme\FloorTheme;
use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the listing block: borderless rows with one selected row.
 */
#[CoversClass(Listing::class)]
#[CoversClass(Cells::class)]
#[CoversClass(AbstractTheme::class)]
#[CoversClass(DefaultTheme::class)]
#[CoversTrait(RowSelectionCapableTrait::class)]
#[Group('block')]
final class ListingTest extends TestCase {

  public function testListingHandsBackItsIdHeadersAndRows(): void {
    $listing = (new Listing('crates', ['FRUIT', [Crate::Packed, 'STATE']]))->rows(['apple' => ['Apple', [Crate::Packed, 'packed']], 7 => ['Pear', 'waiting']]);

    $this->assertSame('crates', $listing->id());
    $this->assertSame([['FRUIT'], [Crate::Packed, 'STATE']], $listing->headerCells());
    $this->assertSame(['apple' => [['Apple'], [Crate::Packed, 'packed']], '7' => [['Pear'], ['waiting']]], $listing->rowCells());
  }

  #[DataProvider('dataProviderListingDraws')]
  public function testListingDraws(\Closure $build, string $expected, bool $unicode = TRUE): void {
    $listing = new Listing('crates');
    $build($listing);

    $this->assertSame($expected, $listing->render(self::theme($unicode)));
  }

  public static function dataProviderListingDraws(): \Iterator {
    yield 'no rows draw nothing' => [
      static fn(Listing $l): Listing => $l,
      '',
    ];
    yield 'rows align their cells behind a blank gutter' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ['Apple', '3'], 'p' => ['Pear', '12']]),
      "  Apple  3\n  Pear   12",
    ];
    yield 'the selected row carries the mark' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ['Apple', '3'], 'p' => ['Pear', '12']])->select('p'),
      "  Apple  3\n❯ Pear   12",
    ];
    yield 'the header sits over the columns with a blank gutter' => [
      static fn(Listing $l): Listing => $l->headers(['FRUIT', 'CRATES'])->rows(['a' => ['Apple', '3']])->select('a'),
      "  FRUIT  CRATES\n❯ Apple  3",
    ];
    yield 'a header with no rows draws alone' => [
      static fn(Listing $l): Listing => $l->headers(['FRUIT']),
      '  FRUIT',
    ];
    yield 'a list cell draws its parts a space apart' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [[Crate::Packed, 'Apple'], 'packed'], 'f' => ['Fig', 'waiting']]),
      "  ✓ Apple  packed\n  Fig      waiting",
    ];
    yield 'styled text draws its text' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [Styled::strong('Apple', Tone::Accent), Styled::muted('ripe')]]),
      '  Apple  ripe',
    ];
    yield 'a spinner draws at the listing frame' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [new Spinner(), 'Apple']])->frame(1),
      '  ⠙  Apple',
    ];
    yield 'a mark draws its stand-in in ASCII' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [[Crate::Packed, 'Apple']]])->select('a'),
      '> + Apple',
      FALSE,
    ];
    yield 'text is sanitized and folded onto one line' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ["Ap\nple\e[31m"]]),
      '  Ap ple[31m',
    ];
    yield 'a row wider than the frame is cut' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [str_repeat('Apple', 6)]]),
      '  ' . substr(str_repeat('Apple', 6), 0, 18),
    ];
  }

  public function testColourSurvivesInTheDrawnRows(): void {
    $listing = (new Listing('crates'))->rows(['a' => [Styled::strong('Apple', Tone::Accent)]])->select('a');
    $drawn = $listing->render(new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)));

    $this->assertStringContainsString("\e[", $drawn);
    $this->assertSame('❯ Apple', Ansi::strip($drawn));
  }

  public function testFloorThemeDrawsPlainSelector(): void {
    $listing = (new Listing('crates', ['FRUIT']))->rows(['a' => ['Apple'], 'p' => ['Pear']])->select('a');

    $this->assertSame("  FRUIT\n> Apple\n  Pear", $listing->render(new FloorTheme(20)));
  }

  public function testThemeWithoutBoardElementsThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('cannot draw a listing');

    (new Listing('crates'))->rows(['a' => ['Apple']])->render(new BlankTheme());
  }

  #[DataProvider('dataProviderSelectionFollowsTheRules')]
  public function testSelectionFollowsTheRules(\Closure $build, ?string $expected, ?int $line): void {
    $listing = new Listing('crates');
    $build($listing);

    $this->assertSame($expected, $listing->selected());
    $this->assertSame($line, $listing->trackedLine());
  }

  public static function dataProviderSelectionFollowsTheRules(): \Iterator {
    $three = ['a' => ['Apple'], 'p' => ['Pear'], 'f' => ['Fig']];

    yield 'nothing is selected at first' => [static fn(Listing $l): Listing => $l->rows($three), NULL, NULL];
    yield 'a selected row is tracked at its position' => [static fn(Listing $l): Listing => $l->rows($three)->select('p'), 'p', 1];
    yield 'a header pushes the tracked line down' => [static fn(Listing $l): Listing => $l->headers(['FRUIT'])->rows($three)->select('p'), 'p', 2];
    yield 'selecting NULL clears it' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->select(NULL), NULL, NULL];
    yield 'moving with nothing selected selects the first row' => [static fn(Listing $l): Listing => $l->rows($three)->move(-1), 'a', 0];
    yield 'moving stops at the last row' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->move(5), 'f', 2];
    yield 'moving stops at the first row' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->move(-5), 'a', 0];
    yield 'moving an empty listing selects nothing' => [static fn(Listing $l): Listing => $l->move(1), NULL, NULL];
    yield 'replacing rows keeps the selection on its key' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->rows(['f' => ['Fig'], 'p' => ['Pear']]), 'p', 1];
    yield 'a gone key falls to the row at its position' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->rows(['a' => ['Apple'], 'f' => ['Fig']]), 'f', 1];
    yield 'a gone key falls to the last row when fewer remain' => [static fn(Listing $l): Listing => $l->rows($three)->select('f')->rows(['a' => ['Apple']]), 'a', 0];
    yield 'no rows left selects nothing' => [static fn(Listing $l): Listing => $l->rows($three)->select('f')->rows([]), NULL, NULL];
    yield 'a numeric key is selected as a string' => [static fn(Listing $l): Listing => $l->rows([3 => ['Apple'], 5 => ['Pear']])->select(5), '5', 1];
  }

  #[DataProvider('dataProviderHeaderRowIsTheLineHeld')]
  public function testHeaderRowIsTheLineHeld(array $headers, int $expected): void {
    $this->assertSame($expected, (new Listing('crates', $headers))->rows(['a' => ['Apple']])->heldLines());
  }

  public static function dataProviderHeaderRowIsTheLineHeld(): \Iterator {
    yield 'no header holds nothing' => [[], 0];
    yield 'a header holds its row' => [['FRUIT', 'WEIGHT'], 1];
  }

  public function testSelectingAnUnknownKeyThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Listing "crates" has no row with key "kiwi" to select. Its rows: a.');

    (new Listing('crates'))->rows(['a' => ['Apple']])->select('kiwi');
  }

  /**
   * A borderless theme 24 columns wide, colour off.
   */
  protected static function theme(bool $unicode = TRUE): DefaultTheme {
    return new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));
  }

}
