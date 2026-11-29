<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Block\Prose;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Traits\BuildsThemesTrait;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DosTheme;
use DrevOps\PhpTui\Theme\EmberTheme;
use DrevOps\PhpTui\Theme\FrostTheme;
use DrevOps\PhpTui\Theme\MidnightTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\MonoTheme;
use DrevOps\PhpTui\Theme\Sgr;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeNameInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the curated built-in themes' palettes, per mode.
 */
#[CoversClass(MidnightTheme::class)]
#[CoversClass(FrostTheme::class)]
#[CoversClass(EmberTheme::class)]
#[CoversClass(MonoTheme::class)]
#[CoversClass(DosTheme::class)]
#[CoversClass(Sgr::class)]
#[Group('theme')]
final class BuiltinThemesTest extends TestCase {

  use BuildsThemesTrait;

  /**
   * Each theme recolours its five palette roles, per mode.
   */
  #[DataProvider('dataProviderPalette')]
  public function testPalette(ThemeNameInterface|string $name, Mode $mode, array $expected): void {
    $theme = $this->builtin($name, 76, ThemeOptions::create()->with(ThemeOption::Mode, $mode));

    // A hue is stated once and every element drawn from it follows, so each
    // role is read back through an element rather than through the palette.
    $this->assertSame(Ansi::style('X', $expected['accent']), $theme->markupTitle('X'));
    $this->assertSame(Ansi::style('X', $expected['accent']), $theme->fieldOption('X', FALSE, TRUE));
    $this->assertSame(Ansi::style('X', $expected['value']), $theme->fieldValue('X'));
    $this->assertSame(Ansi::style('▲', $expected['indicator']), $theme->chromeOverflowMarker(TRUE));
    $this->assertSame(Ansi::style('X', $expected['match']), $theme->fieldOptionMatch('X'));
    $this->assertSame(Ansi::style('X', $expected['border']), $theme->chromeBorder('X'));
  }

  public static function dataProviderPalette(): \Iterator {
    yield 'midnight dark' => [ThemeName::Midnight, Mode::Dark, ['accent' => '1;38;5;141', 'value' => '38;5;114', 'indicator' => '38;5;212', 'match' => '38;5;212', 'border' => '38;5;97']];
    yield 'midnight light' => [ThemeName::Midnight, Mode::Light, ['accent' => '1;38;5;54', 'value' => '38;5;28', 'indicator' => '38;5;162', 'match' => '38;5;162', 'border' => '38;5;61']];
    yield 'frost dark' => [ThemeName::Frost, Mode::Dark, ['accent' => '1;38;5;117', 'value' => '38;5;150', 'indicator' => '38;5;222', 'match' => '38;5;222', 'border' => '38;5;109']];
    yield 'frost light' => [ThemeName::Frost, Mode::Light, ['accent' => '1;38;5;25', 'value' => '38;5;65', 'indicator' => '38;5;136', 'match' => '38;5;136', 'border' => '38;5;66']];
    yield 'ember dark' => [ThemeName::Ember, Mode::Dark, ['accent' => '1;38;5;208', 'value' => '38;5;142', 'indicator' => '38;5;214', 'match' => '38;5;214', 'border' => '38;5;130']];
    yield 'ember light' => [ThemeName::Ember, Mode::Light, ['accent' => '1;38;5;166', 'value' => '38;5;100', 'indicator' => '38;5;172', 'match' => '38;5;172', 'border' => '38;5;94']];
    yield 'mono dark' => [ThemeName::Mono, Mode::Dark, ['accent' => '1;97', 'value' => '38;5;250', 'indicator' => '1', 'match' => '7', 'border' => '38;5;244']];
    yield 'mono light' => [ThemeName::Mono, Mode::Light, ['accent' => '1;30', 'value' => '38;5;240', 'indicator' => '1', 'match' => '7', 'border' => '38;5;246']];
    yield 'dos dark' => [ThemeName::Dos, Mode::Dark, ['accent' => '1;97', 'value' => '96', 'indicator' => '93', 'match' => '93', 'border' => '97']];
    yield 'dos light' => [ThemeName::Dos, Mode::Light, ['accent' => '1;97', 'value' => '96', 'indicator' => '93', 'match' => '93', 'border' => '97']];
  }

  /**
   * A picked option keeps the palette hue and gains weight.
   */
  #[DataProvider('dataProviderPickedOptionIsBold')]
  public function testPickedOptionIsBold(ThemeNameInterface|string $name, string $expected): void {
    $theme = $this->builtin($name, 76, ThemeOptions::create()->with(ThemeOption::Mode, Mode::Dark));

    $this->assertSame(Ansi::style('X', $expected), $theme->panelSummary('X'));
  }

  public static function dataProviderPickedOptionIsBold(): \Iterator {
    yield 'midnight' => [ThemeName::Midnight, '38;5;114'];
    yield 'frost' => [ThemeName::Frost, '38;5;150'];
    yield 'ember' => [ThemeName::Ember, '38;5;142'];
    yield 'mono' => [ThemeName::Mono, '38;5;250'];
    yield 'dos' => [ThemeName::Dos, '96'];
  }

  /**
   * With colour off every palette role degrades to plain text.
   */
  #[DataProvider('dataProviderColourOffStripsPalette')]
  public function testColourOffStripsPalette(ThemeNameInterface|string $name): void {
    $theme = $this->builtin($name, 76, ThemeOptions::create()->with(ThemeOption::Color, FALSE));

    $this->assertFalse($theme->isColor());
    $this->assertSame('Setup', $theme->markupTitle('Setup'));
    $this->assertSame('X', $theme->fieldValue('X'));
    $this->assertSame('▲', $theme->chromeOverflowMarker(TRUE));
    $this->assertSame('X', $theme->fieldOptionMatch('X'));
    $this->assertSame('X', $theme->chromeBorder('X'));
  }

  public static function dataProviderColourOffStripsPalette(): \Iterator {
    yield 'midnight' => [ThemeName::Midnight];
    yield 'frost' => [ThemeName::Frost];
    yield 'ember' => [ThemeName::Ember];
    yield 'mono' => [ThemeName::Mono];
    yield 'dos' => [ThemeName::Dos];
  }

  /**
   * The dos theme frames its content in a double-line window by default.
   */
  public function testDosDefaultsToBorderedWindow(): void {
    // With no border declared, dos draws its double-line MS-DOS window.
    $this->assertSame(Border::Double, $this->builtin(ThemeName::Dos, 40, ThemeOptions::create()->with(ThemeOption::Color, FALSE))->borderStyle());

    // An explicit border option still wins over the theme's default.
    $this->assertSame(Border::None, $this->builtin(ThemeName::Dos, 40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::None))->borderStyle());
  }

  /**
   * The dos theme washes the screen blue in either mode, colour permitting.
   */
  public function testDosPaintsBlueBackground(): void {
    $this->assertSame('44', $this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Mode, Mode::Dark))->background());
    $this->assertSame('44', $this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Mode, Mode::Light))->background());
    $this->assertNull($this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Color, FALSE))->background());
  }

  /**
   * The dos theme paints secondary text in CGA light grey, not the dim grey.
   */
  #[DataProvider('dataProviderDosSecondaryTextIsLegibleOnBlue')]
  public function testDosSecondaryTextIsLegibleOnBlue(Mode $mode): void {
    $theme = $this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Mode, $mode));

    $this->assertSame(Ansi::style('X', '37'), $theme->breadcrumbLabel('X'));
    $this->assertSame(Ansi::style('X', '37'), $theme->fieldState('X'));
    $this->assertSame(Ansi::style('X', '37'), $theme->fieldDescription('X'));
    $this->assertSame(Ansi::style('X', '37'), $theme->markupLine('X'));
  }

  public static function dataProviderDosSecondaryTextIsLegibleOnBlue(): \Iterator {
    yield 'dark' => [Mode::Dark];
    yield 'light' => [Mode::Light];
  }

  /**
   * A theme's heading hue reaches the pieces its elements are assembled into.
   */
  public function testDosHeadingReachesTheGridItHeads(): void {
    $theme = $this->builtin(ThemeName::Dos, 40, ThemeOptions::create()->with(ThemeOption::Border, Border::Line));

    $this->assertStringContainsString(Ansi::style('Fruit', '1;37'), implode("\n", $theme->renderTable(['Fruit'], [['Apple']])));
    $this->assertStringContainsString(Ansi::style('Yields', '1;37'), implode("\n", $theme->renderCard('Yields', [])));
  }

  /**
   * CGA has no italic, so the dos constraint takes a colour of its own.
   */
  #[DataProvider('dataProviderDosConstraintTakesItsOwnColour')]
  public function testDosConstraintTakesItsOwnColour(Mode $mode): void {
    $theme = $this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Mode, $mode));

    $this->assertSame(Ansi::style('X', '96'), $theme->fieldConstraint('X'));
    $this->assertNotSame($theme->fieldDescription('X'), $theme->fieldConstraint('X'));
  }

  public static function dataProviderDosConstraintTakesItsOwnColour(): \Iterator {
    yield 'dark' => [Mode::Dark];
    yield 'light' => [Mode::Light];
  }

  /**
   * Every theme separates guidance from description by colour, not italic.
   *
   * A constraint is drawn directly beneath the highlighted option's own
   * description, so the two need a cue that survives the surface: an SVG
   * render carries colour but drops italic entirely.
   */
  #[DataProvider('dataProviderGuidanceTakesItsOwnColour')]
  public function testGuidanceTakesItsOwnColour(ThemeNameInterface|string $name, Mode $mode): void {
    $theme = $this->builtin($name, 76, ThemeOptions::create()->with(ThemeOption::Mode, $mode));

    $constraint = $theme->fieldConstraint('X');
    $description = $theme->fieldDescription('X');

    $this->assertNotSame($description, $constraint);
    $this->assertNotSame($description, str_replace(Sgr::Italic->value . ';', '', $constraint));
  }

  public static function dataProviderGuidanceTakesItsOwnColour(): \Iterator {
    foreach ([ThemeName::Default, ThemeName::Midnight, ThemeName::Frost, ThemeName::Ember, ThemeName::Mono, ThemeName::Dos] as $name) {
      yield $name->value . ' dark' => [$name, Mode::Dark];
      yield $name->value . ' light' => [$name, Mode::Light];
    }
  }

  /**
   * Guidance stays apart from a description with the colour switched off.
   *
   * Strip the surface back and neither hue nor italic survives, so the voice
   * has to fall back on something a plain terminal still carries.
   */
  #[DataProvider('dataProviderGuidanceSurvivesColourOff')]
  public function testGuidanceSurvivesColourOff(ThemeNameInterface|string $name, bool $unicode): void {
    $theme = $this->builtin($name, 76, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));

    $this->assertNotSame($theme->fieldDescription('X'), $theme->fieldConstraint('X'));
  }

  public static function dataProviderGuidanceSurvivesColourOff(): \Iterator {
    foreach ([ThemeName::Default, ThemeName::Midnight, ThemeName::Frost, ThemeName::Ember, ThemeName::Mono, ThemeName::Dos] as $name) {
      yield $name->value . ' unicode' => [$name, TRUE];
      yield $name->value . ' ascii' => [$name, FALSE];
    }
  }

  /**
   * A theme's line element reaches the body text, not only its own rows.
   */
  public function testDosDescriptionBodyCarriesTheThemeElement(): void {
    $dos = $this->builtin(ThemeName::Dos, 76);
    $default = $this->builtin(ThemeName::Default, 76);

    $line = Prose::lines('Picked this morning', $dos)[0];

    // The body is styled by the same element the one-line rows use, so the dos
    // theme's legible white reaches it instead of the dim grey it inherits.
    $this->assertSame($dos->markupLine('Picked this morning'), $line);
    $this->assertNotSame(Prose::lines('Picked this morning', $default)[0], $line);
  }

  /**
   * The bullet leading a list item is themed with the text beside it.
   */
  public function testDosBulletCarriesTheThemeElement(): void {
    $theme = $this->builtin(ThemeName::Dos, 76, ThemeOptions::create()->with(ThemeOption::Markdown, TRUE));

    $line = Prose::lines('- crisp apples', $theme)[0];

    $this->assertStringContainsString($theme->markupLine($theme->markupBullet() . ' '), $line);
    $this->assertStringContainsString($theme->markupLine('crisp apples'), $line);
  }

}
