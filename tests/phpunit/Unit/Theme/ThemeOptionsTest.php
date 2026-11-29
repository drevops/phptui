<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Fixtures\Theme\Accent;
use DrevOps\PhpTui\Tests\Fixtures\Theme\AccentOption;
use DrevOps\PhpTui\Tests\Fixtures\Theme\AccentOptionTheme;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\FieldStyle;
use DrevOps\PhpTui\Theme\HAlign;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\VAlign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the theme spacing, border and custom display options.
 */
#[CoversClass(DefaultTheme::class)]
#[Group('theme')]
final class ThemeOptionsTest extends TestCase {

  #[DataProvider('dataProviderBorderStyleAccessor')]
  public function testBorderStyleAccessor(ThemeOptions $options, Border $expected): void {
    $this->assertSame($expected, (new DefaultTheme(24, $options))->borderStyle());
  }

  public static function dataProviderBorderStyleAccessor(): \Iterator {
    // Unset draws the rounded box; only an explicit opt-out goes borderless.
    yield 'defaults' => [ThemeOptions::create(), Border::Rounded];
    yield 'double' => [ThemeOptions::create()->with(ThemeOption::Border, Border::Double), Border::Double];
    yield 'line' => [ThemeOptions::create()->with(ThemeOption::Border, Border::Line), Border::Line];
    yield 'none' => [ThemeOptions::create()->with(ThemeOption::Border, Border::None), Border::None];
  }

  public function testBorderCostsTheContentItsChromeColumns(): void {
    // A bordered frame spends a border column and a gutter each side, so what
    // is left for content is four columns narrower than the frame.
    $this->assertSame(20, (new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Border, Border::Line)))->contentWidth());
    $this->assertSame(24, (new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Border, Border::None)))->contentWidth());
  }

  public function testSpacingAccessor(): void {
    $this->assertSame(Spacing::Padded, (new DefaultTheme(40))->spacing());
    $this->assertSame(Spacing::Compact, (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Spacing, Spacing::Compact)))->spacing());
    $this->assertSame(Spacing::Normal, (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Spacing, Spacing::Normal)))->spacing());
  }

  public function testFieldStyleInvalidValueThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('is not a valid "field"');

    new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, 'boxed'));
  }

  public function testFieldFlatInputHasPlainCaretNoFill(): void {
    $line = (new DefaultTheme(40))->fieldInput('ab', 'cd', 'ef');

    // Flat keeps the value with the caret glyph and a dimmed ghost - no fill.
    $this->assertStringNotContainsString("\033[30;47m", $line);
    $this->assertStringNotContainsString("\033[97;44m", $line);
    $this->assertStringContainsString('ab', Ansi::strip($line));
    $this->assertStringContainsString('cd', Ansi::strip($line));
  }

  public function testFieldBoxedInputFillsBehindTheValue(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)->with(ThemeOption::Border, Border::None)))->fieldInput('localhost', '');

    // The fill opens before the value, so the background runs behind the text
    // itself, and the field is padded to a fixed, visible width.
    $this->assertStringStartsWith("\033[30;47m", $line);
    $this->assertStringContainsString("\033[30;47mlocalhost", $line);
    $this->assertSame(40, Ansi::width($line));
    $this->assertStringEndsWith("\033[0m", $line);
  }

  public function testFieldBoxedEmptyInputIsVisible(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)->with(ThemeOption::Border, Border::None)))->fieldInput('', '');

    // An empty buffer still renders a full-width filled bar (caret + pad).
    $this->assertStringStartsWith("\033[30;47m", $line);
    $this->assertSame(40, Ansi::width($line));
  }

  public function testFieldBoxedInputAdaptsToLightMode(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)->with(ThemeOption::Mode, Mode::Light)))->fieldInput('x', '');

    // Light mode fills dark (white on blue) for contrast on a light terminal.
    $this->assertStringStartsWith("\033[97;44m", $line);
  }

  public function testFieldUnderlineInputUnderlinesField(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Underline)))->fieldInput('x', 'y');

    $this->assertStringStartsWith("\033[4;32m", $line);
    $this->assertStringContainsString('x', Ansi::strip($line));
    $this->assertStringContainsString('y', Ansi::strip($line));
  }

  public function testFieldBoxedInputCaretShowsTheLetter(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)))->fieldInput('ab', 'cd');

    // The caret reverses the character it sits on ('c'), so the letter shows
    // through the cursor rather than a solid block.
    $this->assertStringContainsString("\033[7mc\033[27m", $line);
  }

  public function testFieldBoxedInputFillRunsUnbrokenThroughCaretAndGhost(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)))->fieldInput('ab', 'cd', 'xyz');

    // The caret (reverse) and ghost (dim) toggle off rather than reset, so the
    // fill is never punctured: exactly one closing reset in the whole line.
    $this->assertSame(1, substr_count($line, "\033[0m"));
    $this->assertStringContainsString("\033[2mxyz\033[22m", $line);
  }

  public function testFieldInputNoColourFallsBackToFlat(): void {
    $line = (new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Field, FieldStyle::Boxed)->with(ThemeOption::Color, FALSE)))->fieldInput('ab', 'cd');

    // No colour: no SGR and no padding, just the value with the ascii caret.
    $this->assertStringNotContainsString("\033[", $line);
    $this->assertStringContainsString('ab', $line);
    $this->assertStringContainsString('cd', $line);
  }

  public function testUnknownOptionThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown theme option "accent"');

    // The default theme does not list the accent option among its types.
    new DefaultTheme(40, ThemeOptions::create()->with(AccentOption::Accent, Accent::Warm));
  }

  public function testInvalidValueThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('is not a valid "spacing"');

    new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Spacing, Border::Line));
  }

  #[DataProvider('dataProviderLayoutOptionAccessors')]
  public function testLayoutOptionAccessors(ThemeOptions $options, bool $fullscreen, HAlign $halign, VAlign $valign): void {
    $theme = new DefaultTheme(40, $options);

    $this->assertSame($fullscreen, $theme->isFullscreen());
    $this->assertSame($halign, $theme->halign());
    $this->assertSame($valign, $theme->valign());
  }

  public static function dataProviderLayoutOptionAccessors(): \Iterator {
    yield 'defaults' => [ThemeOptions::create(), FALSE, HAlign::Left, VAlign::Top];
    yield 'centered' => [ThemeOptions::create()->with(ThemeOption::Fullscreen, TRUE)->with(ThemeOption::HAlign, HAlign::Center)->with(ThemeOption::VAlign, VAlign::Middle), TRUE, HAlign::Center, VAlign::Middle];
    yield 'far corner' => [ThemeOptions::create()->with(ThemeOption::Fullscreen, TRUE)->with(ThemeOption::HAlign, HAlign::Right)->with(ThemeOption::VAlign, VAlign::Bottom), TRUE, HAlign::Right, VAlign::Bottom];
  }

  #[DataProvider('dataProviderLayoutOptionInvalidValueThrows')]
  public function testLayoutOptionInvalidValueThrows(ThemeOption $option, mixed $value, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    new DefaultTheme(40, ThemeOptions::create()->with($option, $value));
  }

  public static function dataProviderLayoutOptionInvalidValueThrows(): \Iterator {
    yield 'halign as its backing value' => [ThemeOption::HAlign, 'center', 'is not a valid "halign". Allowed: "left", "center", "right".'];
    yield 'valign as another enum' => [ThemeOption::VAlign, HAlign::Center, 'is not a valid "valign"'];
    yield 'fullscreen non-bool' => [ThemeOption::Fullscreen, 'yes', 'is not a valid "fullscreen"'];
    yield 'negative min width' => [ThemeOption::MinWidth, -1, 'is not a valid "min_width"'];
    yield 'non-integer max width' => [ThemeOption::MaxWidth, '100', 'is not a valid "max_width"'];
    yield 'non-scalar value' => [ThemeOption::Color, [TRUE], 'array is not a valid "color"'];
  }

  public function testUnknownOptionMessageListsIntegerOptions(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('min_width');

    new DefaultTheme(40, ThemeOptions::create()->with(AccentOption::Accent, Accent::Cool));
  }

  #[DataProvider('dataProviderContradictoryMinMaxThrows')]
  public function testContradictoryMinMaxThrows(ThemeOptions $options, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    new DefaultTheme(40, $options);
  }

  public static function dataProviderContradictoryMinMaxThrows(): \Iterator {
    yield 'width' => [ThemeOptions::create()->with(ThemeOption::MinWidth, 100)->with(ThemeOption::MaxWidth, 50), '"min_width" must not exceed "max_width"'];
    yield 'height' => [ThemeOptions::create()->with(ThemeOption::MinHeight, 20)->with(ThemeOption::MaxHeight, 8), '"min_height" must not exceed "max_height"'];
  }

  #[DataProvider('dataProviderCompatibleMinMaxPasses')]
  public function testCompatibleMinMaxPasses(ThemeOptions $options): void {
    // Equal bounds, an uncapped maximum and an implicit default minimum are
    // all satisfiable, so none of them throw at declaration.
    $this->assertInstanceOf(DefaultTheme::class, new DefaultTheme(40, $options));
  }

  public static function dataProviderCompatibleMinMaxPasses(): \Iterator {
    yield 'equal bounds' => [ThemeOptions::create()->with(ThemeOption::MinWidth, 50)->with(ThemeOption::MaxWidth, 50)];
    yield 'uncapped maximum' => [ThemeOptions::create()->with(ThemeOption::MinWidth, 100)->with(ThemeOption::MaxWidth, 0)];
    yield 'default minimum under a low cap' => [ThemeOptions::create()->with(ThemeOption::MaxHeight, 8)];
  }

  public function testSizeOptionAccessorsAndDefaults(): void {
    $defaults = new DefaultTheme(40);
    $this->assertSame(0, $defaults->minWidth());
    $this->assertSame(10, $defaults->minHeight());
    $this->assertSame(0, $defaults->maxWidth());
    $this->assertSame(0, $defaults->maxHeight());

    $theme = new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::MinWidth, 50)->with(ThemeOption::MinHeight, 12)->with(ThemeOption::MaxWidth, 100)->with(ThemeOption::MaxHeight, 40));
    $this->assertSame(50, $theme->minWidth());
    $this->assertSame(12, $theme->minHeight());
    $this->assertSame(100, $theme->maxWidth());
    $this->assertSame(40, $theme->maxHeight());
  }

  public function testFullscreenMaxWidthCapsTheFrame(): void {
    // The cap narrows a fullscreen frame; uncapped keeps the terminal width.
    $this->assertSame(100, (new DefaultTheme(200, ThemeOptions::create()->with(ThemeOption::Fullscreen, TRUE)->with(ThemeOption::MaxWidth, 100)->with(ThemeOption::Border, Border::None)))->contentWidth());
    $this->assertSame(200, (new DefaultTheme(200, ThemeOptions::create()->with(ThemeOption::Fullscreen, TRUE)->with(ThemeOption::Border, Border::None)))->contentWidth());

    // A cap wider than the terminal never widens the frame.
    $this->assertSame(80, (new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Fullscreen, TRUE)->with(ThemeOption::MaxWidth, 100)->with(ThemeOption::Border, Border::None)))->contentWidth());

    // Outside fullscreen the cap has no effect on sizing.
    $this->assertSame(200, (new DefaultTheme(200, ThemeOptions::create()->with(ThemeOption::MaxWidth, 100)->with(ThemeOption::Border, Border::None)))->contentWidth());
  }

  public function testCustomOptionDeclaredByOptionTypes(): void {
    $theme = new AccentOptionTheme(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(AccentOption::Accent, Accent::Warm));
    $this->assertSame(Accent::Warm, $theme->accentOption());

    // Unset falls back to the theme's default.
    $this->assertSame(Accent::Cool, (new AccentOptionTheme(ThemeOptions::create()->with(ThemeOption::Color, FALSE)))->accentOption());
  }

  public function testCustomOptionInvalidValueThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('is not a valid "accent"');

    new AccentOptionTheme(ThemeOptions::create()->with(AccentOption::Accent, 'hot'));
  }

  public function testOptionOfAnotherTypeFallsBackToDefault(): void {
    // Each reader takes only a value of its own type, so a value of another
    // type yields the default.
    $theme = new class(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Spacing, Spacing::Compact)) extends DefaultTheme {

      public function colorAsMode(): Mode {
        return $this->enumOption(ThemeOption::Color, Mode::class, Mode::Light);
      }

      public function colorAsInteger(): int {
        return $this->integerOption(ThemeOption::Color, 7);
      }

      public function spacingAsBool(): bool {
        return $this->boolOption(ThemeOption::Spacing, TRUE);
      }

    };

    $this->assertSame(Mode::Light, $theme->colorAsMode());
    $this->assertSame(7, $theme->colorAsInteger());
    $this->assertTrue($theme->spacingAsBool());
  }

}
