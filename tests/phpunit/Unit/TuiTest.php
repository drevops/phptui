<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CancelException;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Derive\Transform;
use DrevOps\PhpTui\Discovery\Dotenv;
use DrevOps\PhpTui\Discovery\JsonValue;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Binding;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Primitive\Progress;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Session;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Terminal\TerminalControl;
use DrevOps\PhpTui\Testing\BufferedTerminal;
use DrevOps\PhpTui\Testing\KeyEncoder;
use DrevOps\PhpTui\Testing\Resize;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\BareLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Tests\Fixtures\Theme\FloorTheme;
use DrevOps\PhpTui\Tests\Fixtures\Theme\OceanTheme;
use DrevOps\PhpTui\Tests\Traits\IsolatesEnvTrait;
use DrevOps\PhpTui\Tests\Traits\OpensSocketPairsTrait;
use DrevOps\PhpTui\Tests\Traits\ResetsTranslatorTrait;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Override\BreadcrumbOverrides;
use DrevOps\PhpTui\Theme\Override\FieldOverrides;
use DrevOps\PhpTui\Theme\ThemeBuilder;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeNameInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use org\bovigo\vfs\vfsStream;

/**
 * Tests the Tui facade.
 */
#[CoversClass(Tui::class)]
#[CoversClass(Translator::class)]
#[Group('tui')]
final class TuiTest extends TestCase {

  use IsolatesEnvTrait;
  use OpensSocketPairsTrait;
  use ResetsTranslatorTrait {
    tearDown as translatorTearDown;
  }

  protected function tearDown(): void {
    LayoutManager::reset();
    $this->restoreEnv();
    $this->translatorTearDown();
  }

  public function testActivatesTranslatorOnRun(): void {
    $this->assertNotInstanceOf(Translator::class, Translator::sharedInstance());

    $translator = new Translator('es', [__DIR__ . '/../Fixtures/translations']);

    // An operation activates this facade's own language.
    (new Tui($this->demoForm()))->translator($translator)->collect();

    $this->assertSame($translator, Translator::sharedInstance());
  }

  public function testEachOperationRestoresItsOwnTranslator(): void {
    $spanish = (new Tui($this->demoForm()))->translator(new Translator('es', [__DIR__ . '/../Fixtures/translations']));
    $plain = new Tui($this->demoForm());

    // A translator-less facade's operation clears the shared language.
    $plain->collect();
    $this->assertNotInstanceOf(Translator::class, Translator::sharedInstance());

    // The translated facade restores its own language on its next operation,
    // even though another facade replaced the shared one meanwhile.
    $spanish->collect();
    $this->assertInstanceOf(Translator::class, Translator::sharedInstance());
  }

  public function testKeysResolvesPresetAndOverrides(): void {
    $tui = (new Tui($this->demoForm()))->keys('vim', [new Binding(Scope::navigation(), Action::Quit, 'x')]);

    $keymap = (new \ReflectionProperty($tui, 'keyMap'))->getValue($tui);
    $this->assertInstanceOf(KeyMap::class, $keymap);
    $nav = $keymap->navigation();
    // The vim preset supplies "j" for MoveDown; the override binds "x" to Quit.
    $this->assertTrue($nav->matches(Key::char('j'), Action::MoveDown));
    $this->assertTrue($nav->matches(Key::char('x'), Action::Quit));
  }

  public function testKeysResolvesCommands(): void {
    $save = new Command('save', static function (): void {}, 's');
    $tui = (new Tui($this->demoForm()))->keys('default', [$save]);

    $keymap = (new \ReflectionProperty($tui, 'keyMap'))->getValue($tui);
    $this->assertInstanceOf(KeyMap::class, $keymap);
    $this->assertSame($save, $keymap->navigation()->command(Key::char('s')));
  }

  public function testKeysThrowsOnConflictingCommand(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('bound to both Quit and the "save" command');

    (new Tui($this->demoForm()))->keys('default', [new Command('save', static function (): void {}, 'q')]);
  }

  public function testKeysThrowsOnInvalidBinding(): void {
    $this->expectException(FormException::class);

    (new Tui($this->demoForm()))->keys('default', [new Binding(Scope::navigation(), Action::Quit, KeyName::Enter)]);
  }

  public function testFooterAndClearOnExitFlowToController(): void {
    $tui = (new Tui($this->demoForm()))->footer(FALSE)->clearOnExit(FALSE);

    $controller = $tui->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    $this->assertFalse((new \ReflectionProperty($controller, 'isFooterShown'))->getValue($controller));
    $this->assertFalse((new \ReflectionProperty($controller, 'isClearingOnExit'))->getValue($controller));
  }

  public function testHintsFlowToTheFooter(): void {
    $tui = (new Tui($this->demoForm()))->color(FALSE)->hints(static fn(array $hints): array => [new Hint('weigh the crate', Action::Quit)]);
    $terminal = new BufferedTerminal(["\x03"], 80, 24);

    try {
      $tui->interact(terminal: $terminal);
    }
    catch (InterruptException) {
      // The interrupt key ends the session once the first frame is drawn.
    }

    $this->assertStringContainsString('Q to weigh the crate', Ansi::strip($terminal->output()));
    $this->assertStringNotContainsString('to move', Ansi::strip($terminal->output()));
  }

  public function testControllerWithoutHintsKeepsTheDefaultHints(): void {
    $controller = $this->tui()->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    $this->assertNull((new \ReflectionProperty($controller, 'hinter'))->getValue($controller));
  }

  public function testLiveTicksAndRedrawsAtTheResizedWidth(): void {
    $counts = [];
    $tui = (new Tui($this->demoForm()))->color(FALSE)->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    }, 100);
    $terminal = new BufferedTerminal([new Tick(), new Resize(40, 24)], 60, 24);

    $tui->interact(terminal: $terminal);

    /** @var non-empty-string $clear */
    $clear = TerminalControl::clear();
    $frames = array_values(array_filter(explode($clear, $terminal->output()), static fn(string $frame): bool => $frame !== ''));
    $widths = array_map(static fn(string $frame): int => Ansi::blockWidth(explode("\n", Ansi::strip($frame))), $frames);

    $this->assertSame([1, 2], $counts);
    $this->assertCount(2, $frames);
    $this->assertSame(60, $widths[0]);
    $this->assertSame(40, $widths[1]);
  }

  public function testFitSizesTheInteractiveTuiBeforeTheFirstFrameAndAfterResize(): void {
    $sizes = [];
    $tui = (new Tui($this->demoForm()))
      ->color(FALSE)
      ->live(static function (int $count): void {
      }, 100)
      ->fit(static function (Size $size) use (&$sizes): void {
        $sizes[] = $size->columns;
      });

    $tui->interact(terminal: new BufferedTerminal([new Resize(40, 24)], 60, 24));

    $this->assertCount(2, $sizes);
    $this->assertGreaterThan($sizes[1], $sizes[0]);
  }

  public function testWatchedStreamWakesTheInteractiveTui(): void {
    [$pipe, $child] = $this->socketPair();
    [$quiet, $silent] = $this->socketPair();
    fwrite($child, 'Pears sorted');
    fwrite($silent, 'Never read');
    $calls = [];

    $tui = (new Tui($this->demoForm()))
      ->color(FALSE)
      ->watch($pipe, static function ($stream) use (&$calls): void {
        $calls[] = fread($stream, 64);
      })
      ->watch($quiet, static function () use (&$calls): void {
        $calls[] = 'quiet';
      })
      ->unwatch($quiet);

    $tui->interact(terminal: new BufferedTerminal([], 60, 24));

    $this->assertSame(['Pears sorted'], $calls);

    foreach ([$pipe, $child, $quiet, $silent] as $stream) {
      fclose($stream);
    }
  }

  public function testConfirmQuitClosesTheInteractiveTuiWithResult(): void {
    $asked = 0;
    $tui = (new Tui($this->demoForm()))->color(FALSE)->confirmQuit(static function (Answers $answers, Session $session) use (&$asked): bool {
      $asked++;
      $session->close('left');

      return FALSE;
    });

    $answers = $tui->interact(terminal: new BufferedTerminal(['q'], 60, 24));

    $this->assertSame(1, $asked);
    $this->assertSame('left', $answers->result);
  }

  public function testLiveRefusesIntervalBelowOneMillisecond(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('The tick interval must be at least 1 millisecond.');

    (new Tui($this->demoForm()))->live(static function (int $count): void {
    }, 0);
  }

  public function testCollect(): void {
    $answers = $this->tui()->collect('{"name":"Acme"}', 'dir', FALSE, '1.0');

    $this->assertSame('Acme', $answers->value('name'));
    // "machine" is derived from "name".
    $this->assertSame('acme', $answers->value('machine'));
  }

  public function testRun(): void {
    // Supplied prompts force the headless path regardless of the TTY.
    $answers = $this->tui()->run('{"name":"Acme"}', '1.0');
    $this->assertSame('Acme', $answers->value('name'));

    // An explicit FALSE forces headless collection from the defaults.
    $answers = $this->tui()->run('', '', '', FALSE);
    $this->assertSame('', $answers->value('name'));
  }

  public function testRunThreadsUpdateToCollect(): void {
    vfsStream::setup('project', NULL, [
      'box.json' => '{"name": "Weekly Box"}',
      '.env' => 'SEASON=winter',
    ]);
    $dir = vfsStream::url('project');

    // Forced headless: run() forwards its update flag to collect(), so
    // discovery pre-fills the answers with detected provenance.
    $answers = $this->discoveryTui()->run('', '', $dir, FALSE, TRUE);
    $this->assertSame('Weekly Box', $answers->value('name'));
    $this->assertSame(Provenance::Detected, $answers->provenanceOf('name'));

    // Update off (the default): the plain declared defaults collect instead.
    $answers = $this->discoveryTui()->run('', '', $dir, FALSE);
    $this->assertSame('', $answers->value('name'));
    $this->assertSame(Provenance::Default, $answers->provenanceOf('name'));
  }

  public function testSchema(): void {
    $this->assertArrayHasKey('prompts', $this->tui()->schema());
  }

  public function testAgentHelp(): void {
    $this->assertStringContainsString('name', $this->tui()->agentHelp());
  }

  public function testSchemaResolvesClosureDefaultWithContext(): void {
    $form = Form::create('T')
      ->panel('p', 'p', function (PanelBuilder $panel): void {
        $panel->text('Version', 'version')->default(fn (Context $context): string => $context->version);
      });

    $prompts = (new Tui($form))->schema(new Context(version: '4.5.6'))['prompts'];
    $this->assertIsArray($prompts);
    $first = $prompts[0];
    $this->assertIsArray($first);
    $this->assertSame('4.5.6', $first['default']);
  }

  public function testAgentHelpResolvesClosureDefaultWithContext(): void {
    $form = Form::create('T')
      ->panel('p', 'p', function (PanelBuilder $panel): void {
        $panel->text('Version', 'version')->default(fn (Context $context): string => $context->version);
      });

    $help = (new Tui($form))->agentHelp(new Context(version: '4.5.6'));

    $this->assertStringContainsString('"default": "4.5.6"', $help);
  }

  public function testEnvPrefix(): void {
    $form = Form::create('Demo')
      ->panel('p', 'p', function (PanelBuilder $panel): void {
        $panel->text('name');
      });

    // No prefix anywhere falls back to the package default.
    $this->assertStringContainsString('PHPTUI_NAME', (new Tui($form))->agentHelp());
    // A constructor prefix wins.
    $this->assertStringContainsString('ARG_NAME', (new Tui($form, env_prefix: 'ARG_'))->agentHelp());

    $form = Form::create('Demo')
      ->envPrefix('FORM_')
      ->panel('p', 'p', function (PanelBuilder $panel): void {
        $panel->text('name');
      });

    // The form-declared prefix is used unless the constructor overrides it.
    $this->assertStringContainsString('FORM_NAME', (new Tui($form))->agentHelp());
    $this->assertStringContainsString('ARG_NAME', (new Tui($form, env_prefix: 'ARG_'))->agentHelp());
  }

  public function testValidate(): void {
    $this->assertSame([], $this->tui()->validate(['name' => 'Acme']));
    $this->assertNotSame([], $this->tui()->validate(['bogus' => 'x']));
  }

  public function testAccessors(): void {
    $tui = $this->tui();

    $this->assertInstanceOf(Panel::class, $tui->root());
    $this->assertSame('Demo', $tui->root()->titleText());
    $this->assertInstanceOf(HandlerRegistry::class, $tui->registry());
  }

  public function testController(): void {
    $controller = $this->tui()->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    $this->assertInstanceOf(ScreenController::class, $controller);
    // The answers the form opens on seed the session.
    $this->assertSame('', $controller->answers()->value('name'));
  }

  public function testLayoutArrangesTheSessionItNames(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'main', function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
    });

    $tester = (new TuiTester($form))->layout(LayoutName::TwoColumn);
    $tester->run("\n");

    // A two-column screen has no header region, so the trail that the default
    // layout pins up top is simply not drawn - which is only true when the
    // named layout actually reached the session.
    $this->assertStringNotContainsString('Orchard', $tester->output());
  }

  #[DataProvider('dataProviderLayoutRegisteredAsDefaultArrangesTheSession')]
  public function testLayoutRegisteredAsDefaultArrangesTheSession(\Closure $pick): void {
    $form = Form::create('Orchard')->panel('Delivery', 'main', function (PanelBuilder $p): void {
      $p->text('Courier', 'courier');
    });
    LayoutManager::register(LayoutName::Default, BareLayout::class);

    $tester = $pick(new TuiTester($form));
    $this->assertInstanceOf(TuiTester::class, $tester);
    $tester->run(Key::named(KeyName::Interrupt));

    // The registered layout keeps no place for the trail, and the shipped one
    // draws the form's title there.
    $this->assertStringContainsString('Delivery', $tester->display());
    $this->assertStringNotContainsString('Orchard', $tester->display());
  }

  public static function dataProviderLayoutRegisteredAsDefaultArrangesTheSession(): \Iterator {
    yield 'no layout named' => [static fn(TuiTester $tester): TuiTester => $tester];
    yield 'the shipped name' => [static fn(TuiTester $tester): TuiTester => $tester->layout(LayoutName::Default)];
  }

  public function testLayoutRefusesNameNothingShipsOrRegisters(): void {
    $this->expectException(FormException::class);

    $this->tui()->layout('orchard-grid');
  }

  public function testPlacedBlocksStandBesideTheFurnitureTheirRegionAlreadyHolds(): void {
    $tester = (new TuiTester($this->demoForm()))
      ->option(ThemeOption::Color, FALSE)->option(ThemeOption::Border, Border::None)
      ->columns(80)
      ->place(RegionName::Header, new Markup('preview', '(read-only preview)'))
      ->place(RegionName::Footer, new Markup('version', 'v1.2.3'), tail: TRUE)
      ->flow(RegionName::Header, Axis::Columns)
      ->flow(RegionName::Footer, Axis::Columns);

    $tester->run(Key::named(KeyName::Interrupt));
    $lines = explode("\n", $tester->display());

    // The furniture is placed first, so what the consumer adds lands after the
    // trail rather than in front of it - and running across is what puts the
    // two on one row instead of two.
    $this->assertSame('Demo (read-only preview)', rtrim($lines[0]));
    // Packing from the end is what holds the version against the far edge.
    $this->assertStringEndsWith('v1.2.3', rtrim($lines[array_key_last($lines)]));
  }

  public function testRegionNobodyTurnedRunsItsBlocksDownItself(): void {
    $tester = (new TuiTester($this->demoForm()))
      ->option(ThemeOption::Color, FALSE)->option(ThemeOption::Border, Border::None)
      ->columns(60)
      ->place(RegionName::Header, new Markup('preview', '(read-only preview)'));

    $tester->run(Key::named(KeyName::Interrupt));
    $lines = explode("\n", $tester->display());

    // Down a header of one row the trail has it and the block has nowhere to
    // go, because a region that was not declared to scroll clips what outruns
    // it. Turning the region across is what makes room for both.
    $this->assertSame('Demo', rtrim($lines[0]));
    $this->assertStringNotContainsString('(read-only preview)', $tester->display());
  }

  #[DataProvider('dataProviderRegionNameNothingAnswersToThrowsWhereItIsWritten')]
  public function testRegionNameNothingAnswersToThrowsWhereItIsWritten(\Closure $state): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown region "orchard"');

    $state($this->tui());
  }

  public static function dataProviderRegionNameNothingAnswersToThrowsWhereItIsWritten(): \Iterator {
    yield 'placing' => [static fn(Tui $tui): Tui => $tui->place(OrchardRegion::Orchard, new Markup('preview', 'Preview'))];
    yield 'flowing' => [static fn(Tui $tui): Tui => $tui->flow(OrchardRegion::Orchard, Axis::Columns)];
    // Named before the layout that would have to answer to it: the check is
    // made again from there, so the order the two are written in is free.
    yield 'placing before the layout' => [static fn(Tui $tui): Tui => $tui->place(OrchardRegion::Orchard, new Markup('preview', 'Preview'))->layout(LayoutName::TwoColumn)];
    yield 'flowing before the layout' => [static fn(Tui $tui): Tui => $tui->flow(OrchardRegion::Orchard, Axis::Columns)->layout(LayoutName::TwoColumn)];
  }

  public function testEverySessionDrivesTheOneDeclaredTree(): void {
    $tui = $this->tui();

    // The declaration is the tree, so a second session drives the very blocks
    // the first one did rather than a copy that could disagree with it.
    $first = $tui->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));
    $second = $tui->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark));

    $panel = static fn(ScreenController $controller): mixed => (new \ReflectionProperty($controller, 'panel'))->getValue($controller);

    $this->assertSame($tui->root(), $panel($first));
    $this->assertSame($panel($first), $panel($second));

    // And drives it as it was declared: the way out of the form is the
    // session's own, so neither session wrote one into the tree for the next
    // one to inherit.
    $actions = array_filter($tui->root()->place()->blocks(), static fn(object $block): bool => $block instanceof Actions);
    $this->assertCount(0, $actions);
  }

  #[DataProvider('dataProviderControllerCarriesTheThemeBorderIntoTheFrame')]
  public function testControllerCarriesTheThemeBorderIntoTheFrame(ThemeOptions $options, Border $expected): void {
    $controller = $this->tui()->controller($options->over(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark)));

    // The frame the theme lays its rows out to is the frame drawn around them,
    // so the border reaches the session rather than the theme alone.
    $this->assertSame($expected, (new \ReflectionProperty($controller, 'border'))->getValue($controller));
  }

  public static function dataProviderControllerCarriesTheThemeBorderIntoTheFrame(): \Iterator {
    yield 'declared' => [ThemeOptions::create()->with(ThemeOption::Border, Border::Double), Border::Double];
    yield 'declared as none' => [ThemeOptions::create()->with(ThemeOption::Border, Border::None), Border::None];
    // A form is framed unless it asks not to be, and the theme is what says so.
    yield 'undeclared' => [ThemeOptions::create(), Border::Rounded];
  }

  public function testInteractDrivesScriptedTerminal(): void {
    // The Demo hub lists the panel, then Submit and Cancel: Down reaches
    // Submit, Enter activates it.
    $terminal = new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Down)), KeyEncoder::encode(Key::named(KeyName::Enter))]);

    $answers = $this->tui()->interact(terminal: $terminal);

    $this->assertInstanceOf(Answers::class, $answers);
    $this->assertStringContainsString('Demo', $terminal->output());
  }

  public function testInteractThrowsOnInterrupt(): void {
    // Ctrl-C aborts mid-form: the facade raises rather than returning the
    // partial answers, so a caller never mistakes an abort for a submit.
    $this->expectException(InterruptException::class);

    $this->tui()->interact(terminal: new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Interrupt))]));
  }

  public function testInteractThrowsOnCancel(): void {
    // The cancel button is the same abort expressed as a click: the facade
    // raises (a subclass of InterruptException, so one catch covers both)
    // rather than returning the answers exactly like a submitted form.
    $this->expectException(CancelException::class);

    // Down reaches the row the buttons share and Right walks along it to
    // Cancel; Enter activates it.
    $down = KeyEncoder::encode(Key::named(KeyName::Down));
    $right = KeyEncoder::encode(Key::named(KeyName::Right));
    $this->tui()->interact(terminal: new BufferedTerminal([$down, $right, KeyEncoder::encode(Key::named(KeyName::Enter))]));
  }

  public function testInteractUpdateModePreFillsDetectedValues(): void {
    vfsStream::setup('project', NULL, [
      'box.json' => '{"name": "Weekly Box"}',
      '.env' => 'SEASON=winter',
    ]);
    $dir = vfsStream::url('project');

    // Update on: interact() carries the flag to the initial state resolution,
    // so the panels open pre-filled with the detected values and their badges.
    $answers = $this->discoveryTui()->interact(directory: $dir, update: TRUE, terminal: new BufferedTerminal([]));
    $this->assertSame('Weekly Box', $answers->value('name'));
    $this->assertSame('winter', $answers->value('season'));
    $this->assertSame(Provenance::Detected, $answers->provenanceOf('name'));
    $this->assertSame(Provenance::Detected, $answers->provenanceOf('season'));

    // Update off (the default): the panels open on the plain declared defaults.
    $answers = $this->discoveryTui()->interact(directory: $dir, terminal: new BufferedTerminal([]));
    $this->assertSame('', $answers->value('name'));
    $this->assertSame(Provenance::Default, $answers->provenanceOf('name'));
  }

  public function testFullscreenSugarMergesIntoThemeOptions(): void {
    $terminal = new BufferedTerminal();

    // The setter supplies the option.
    $tui = $this->tui()->fullscreen();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertTrue($options->get(ThemeOption::Fullscreen));

    // An explicit theme option wins over the sugar.
    $tui = $this->tui()->theme(ThemeName::Auto)->option(ThemeOption::Fullscreen, FALSE)->fullscreen();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertFalse($options->get(ThemeOption::Fullscreen));

    // Without either, the option stays unset.
    $tui = $this->tui();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertFalse($options->has(ThemeOption::Fullscreen));
  }

  public function testMarkdownFlowsToThemeOptions(): void {
    $terminal = new BufferedTerminal();

    // Off by default: the theme sees markdown disabled.
    $tui = $this->tui();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertFalse($options->get(ThemeOption::Markdown));

    // The setter turns it on.
    $tui = $this->tui()->markdown();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertTrue($options->get(ThemeOption::Markdown));

    // An explicit theme option wins over the setter.
    $tui = $this->tui()->theme(ThemeName::Auto)->option(ThemeOption::Markdown, FALSE)->markdown();
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $terminal);
    $this->assertInstanceOf(ThemeOptions::class, $options);
    $this->assertFalse($options->get(ThemeOption::Markdown));
  }

  public function testInteractFullscreenFillsTheScriptedTerminal(): void {
    // No input: the loop renders one frame and stops on exhaustion. The frame
    // stretches to the scripted terminal's exact rows and lays out to its
    // columns rather than the default width - a border pads every line to the
    // full width, so both dimensions are assertable.
    $terminal = new BufferedTerminal([], 50, 16);

    $this->tui()->fullscreen()->color(FALSE)->theme(ThemeName::Auto)->option(ThemeOption::Border, Border::Line)->interact(terminal: $terminal);

    $lines = explode("\n", Ansi::strip($terminal->output()));
    $this->assertCount(16, $lines);

    foreach ($lines as $line) {
      $this->assertSame(50, mb_strlen($line, 'UTF-8'));
    }
  }

  #[DataProvider('dataProviderThemeClosureStatesWhatElementsDraw')]
  public function testThemeClosureStatesWhatElementsDraw(bool $unicode, string $separator, string $selector): void {
    // One Enter descends into the panel, so the trail gains a segment and the
    // rows the field selector marks are on screen.
    $terminal = new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Enter))], 60, 20);

    $this->tui()
      ->color(FALSE)
      ->unicode($unicode)
      ->theme(static fn(ThemeBuilder $builder): ThemeBuilder => $builder
        ->breadcrumb(static fn(BreadcrumbOverrides $group): BreadcrumbOverrides => $group->separator('»', '::'))
        ->field(static fn(FieldOverrides $group): FieldOverrides => $group->selector('→', '=>')))
      ->interact(terminal: $terminal);

    $screen = Ansi::strip($terminal->output());

    $this->assertStringContainsString($separator, $screen);
    $this->assertStringContainsString($selector, $screen);
    // Both display modes are stated together, so neither can be set and the
    // other silently left broken.
    $this->assertStringNotContainsString($unicode ? '::' : '»', $screen);
  }

  public static function dataProviderThemeClosureStatesWhatElementsDraw(): \Iterator {
    yield 'unicode' => [TRUE, '»', '→'];
    yield 'ascii' => [FALSE, '::', '=>'];
  }

  public function testThemeClosurePatchesWhicheverThemeIsSelected(): void {
    $terminal = new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Enter))], 60, 20);

    // A name picks the theme and a closure patches it, in either order: the
    // patch is not a second theme.
    $this->tui()
      ->theme(static fn(ThemeBuilder $builder): ThemeBuilder => $builder->field(static fn(FieldOverrides $group): FieldOverrides => $group->selector('→', '=>')))
      ->theme(ThemeName::Mono)->option(ThemeOption::Color, TRUE)->option(ThemeOption::Unicode, TRUE)
      ->interact(terminal: $terminal);

    $output = $terminal->output();

    // The glyph is the consumer's and the hue is the theme's, so an override
    // names the mark without taking the palette with it.
    $this->assertStringContainsString("\033[1;97m→", $output);
  }

  #[DataProvider('dataProviderFloorThemeRunsTheWholeSession')]
  public function testFloorThemeRunsTheWholeSession(bool $color, bool $unicode): void {
    $output = $this->floorRun($color, $unicode)->output();

    $this->assertStringContainsString('Demo', Ansi::strip($output));

    // The floor declares neither colour nor Unicode, so neither switch reaches
    // it: nothing but the screen clears is escaped, and the cursor is the
    // stand-in that reads without a glyph.
    $this->assertSame(Ansi::strip($output), str_replace(TerminalControl::clear(), '', $output));
    $this->assertStringNotContainsString('❯', $output);
  }

  public static function dataProviderFloorThemeRunsTheWholeSession(): \Iterator {
    yield 'plain terminal' => [FALSE, FALSE];
    yield 'capable terminal' => [TRUE, TRUE];
  }

  public function testFloorThemeDrawsTheSameWhateverTheTerminalOffers(): void {
    // A theme declaring nothing is granted nothing, so the two terminals are
    // handed the identical frame.
    $this->assertSame($this->floorRun(FALSE, FALSE)->output(), $this->floorRun(TRUE, TRUE)->output());
  }

  public function testFloorThemeIsDrawnWithNoFrameAroundIt(): void {
    $controller = $this->tui()->controller(ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, TRUE)->with(ThemeOption::Mode, Mode::Dark), FloorTheme::class);

    // A theme that says nothing about the room it takes gets no edge drawn
    // around it, rather than the session guessing one on its behalf.
    $this->assertSame(Border::None, (new \ReflectionProperty($controller, 'border'))->getValue($controller));
  }

  public function testFloorThemeKeepsItsOwnAnswersUnderThePatch(): void {
    $terminal = new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Enter))], 60, 20);

    (new Tui($this->demoForm()))
      ->color(FALSE)
      ->unicode(TRUE)
      ->theme(static fn(ThemeBuilder $builder): ThemeBuilder => $builder->field(static fn(FieldOverrides $group): FieldOverrides => $group->selector('→', '=>')))
      ->theme(FloorTheme::class)
      ->interact(terminal: $terminal);

    // Taking a patch is a facility a theme declares; one with nowhere to put it
    // keeps every answer of its own rather than refusing to draw.
    $this->assertStringNotContainsString('→', Ansi::strip($terminal->output()));
  }

  public function testPrimitiveNamesTheThemeThatCannotDrawIt(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('cannot draw a primitive');

    (new Tui($this->demoForm()))->theme(FloorTheme::class)->output(new BufferedTerminal());
  }

  #[DataProvider('dataProviderResolveTheme')]
  public function testResolveTheme(?ThemeName $facade_theme, ThemeNameInterface|string|null $theme, ThemeNameInterface|string $expected): void {
    $tui = new Tui($this->demoForm());

    if ($facade_theme instanceof ThemeName) {
      $tui->theme($facade_theme);
    }

    $resolved = (new \ReflectionMethod($tui, 'resolveTheme'))->invoke($tui, $theme);

    $this->assertSame($expected, $resolved);
  }

  public static function dataProviderResolveTheme(): \Iterator {
    // The argument wins over the facade's theme.
    yield 'argument wins over facade' => [ThemeName::Mono, ThemeName::Frost, ThemeName::Frost];
    yield 'class argument wins over facade' => [ThemeName::Mono, OceanTheme::class, OceanTheme::class];
    // No argument falls back to the facade's theme.
    yield 'facade theme used' => [ThemeName::Mono, NULL, ThemeName::Mono];
    // Auto selects the default theme; the dark/light mode is a separate
    // option, not a theme choice.
    yield 'nothing stated is default' => [NULL, NULL, ThemeName::Default];
    yield 'auto argument is default' => [ThemeName::Mono, ThemeName::Auto, ThemeName::Default];
    yield 'auto facade is default' => [ThemeName::Auto, NULL, ThemeName::Default];
  }

  #[DataProvider('dataProviderResolveThemeOptionsDetectsMode')]
  public function testResolveThemeOptionsDetectsMode(bool $color, ?string $osc, Mode $expected_mode): void {
    $this->putEnv('COLORFGBG', NULL);

    $tui = $this->colouredTui($color);
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $this->terminalReturning($osc));
    $this->assertInstanceOf(ThemeOptions::class, $options);

    $this->assertSame($color, $options->get(ThemeOption::Color));
    $this->assertTrue($options->get(ThemeOption::Unicode));
    $this->assertSame($expected_mode, $options->get(ThemeOption::Mode));
  }

  public static function dataProviderResolveThemeOptionsDetectsMode(): \Iterator {
    // With colour on, the mode follows the terminal background.
    yield 'colour on detects light' => [TRUE, "\033]11;rgb:ffff/ffff/ffff\007", Mode::Light];
    yield 'colour on detects dark' => [TRUE, "\033]11;rgb:0000/0000/0000\007", Mode::Dark];
    yield 'colour on no reply defaults dark' => [TRUE, NULL, Mode::Dark];
    // With colour off, the background query is skipped and mode is dark.
    yield 'colour off skips detection' => [FALSE, "\033]11;rgb:ffff/ffff/ffff\007", Mode::Dark];
  }

  public function testResolveThemeOptionsRespectsConsumerOptions(): void {
    $tui = (new Tui($this->demoForm()))->theme(ThemeName::Auto)->option(ThemeOption::Mode, Mode::Light)->option(ThemeOption::Color, FALSE)->option(ThemeOption::Unicode, FALSE);

    // A consumer's explicit options win over detection.
    $options = (new \ReflectionMethod($tui, 'resolveThemeOptions'))->invoke($tui, $this->terminalReturning("\033]11;rgb:0000/0000/0000\007"));
    $this->assertInstanceOf(ThemeOptions::class, $options);

    $this->assertSame(Mode::Light, $options->get(ThemeOption::Mode));
    $this->assertFalse($options->get(ThemeOption::Color));
    $this->assertFalse($options->get(ThemeOption::Unicode));
  }

  #[DataProvider('dataProviderConfiguredOptionsStateOnlyWhatWasForced')]
  public function testConfiguredOptionsStateOnlyWhatWasForced(\Closure $configure, ThemeOptions $expected): void {
    $tui = new Tui($this->demoForm());
    $configure($tui);

    $this->assertEquals($expected, $tui->configuredOptions());
  }

  /**
   * Facade configuration and the display options it states.
   *
   * @return \Generator<string,array{\Closure(\DrevOps\PhpTui\Tui): mixed,\DrevOps\PhpTui\Theme\ThemeOptions}>
   *   The cases.
   */
  public static function dataProviderConfiguredOptionsStateOnlyWhatWasForced(): \Generator {
    yield 'nothing forced' => [static fn(Tui $tui): Tui => $tui, ThemeOptions::create()->with(ThemeOption::Markdown, FALSE)];
    yield 'switches forced' => [static fn(Tui $tui): Tui => $tui->color(TRUE)->unicode(FALSE)->markdown()->fullscreen(), ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, FALSE)->with(ThemeOption::Markdown, TRUE)->with(ThemeOption::Fullscreen, TRUE)];
    yield 'theme options win over switches' => [
      static fn(Tui $tui): Tui => $tui->theme(ThemeName::Auto)->option(ThemeOption::Color, FALSE)->option(ThemeOption::Fullscreen, FALSE)->color(TRUE)->fullscreen(),
      ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Fullscreen, FALSE)->with(ThemeOption::Markdown, FALSE),
    ];
  }

  public function testProgressAsSpinnerRunsTheWorkAndReturnsItsResult(): void {
    $terminal = new BufferedTerminal();

    // A NULL total is an indeterminate spinner. Off a TTY it stays plain, but
    // the callback still runs - advancing the forwarded primitive - and its
    // result is passed straight back.
    $result = (new Tui($this->demoForm()))->progress(NULL, 'Scanning', static function (Progress $progress): string {
      $progress->advance();

      return 'scanned';
    }, $terminal);

    $this->assertSame('scanned', $result);
    $this->assertSame("Scanning\n", $terminal->output());
  }

  public function testProgressAsBarRunsTheWorkAndReturnsItsResult(): void {
    $terminal = new BufferedTerminal();

    // A known total is a determinate bar.
    $result = (new Tui($this->demoForm()))->progress(3, 'Packing', static function (Progress $progress): string {
      $progress->advance('apples');

      return 'packed';
    }, $terminal);

    $this->assertSame('packed', $result);
    $this->assertSame("Packing\n", $terminal->output());
  }

  public function testOutputWritesThemedChromeToTheGivenTerminal(): void {
    $terminal = new BufferedTerminal();

    // Force the glyphs: left to detect, they would follow the machine's locale
    // and the asserted glyph would differ between environments.
    (new Tui($this->demoForm()))->unicode(TRUE)->output($terminal)
      ->box('Pick your fruit.', 'Welcome')
      ->success('Preserves are ready')
      ->definitions(['Jars' => '12']);

    $output = $terminal->output();

    $this->assertStringContainsString('Welcome', $output);
    $this->assertStringContainsString('Pick your fruit.', $output);
    $this->assertStringContainsString('✓ Preserves are ready', $output);
    $this->assertStringContainsString('Jars', $output);
  }

  public function testOutputDropsAutoDetectedColourOffTerminal(): void {
    $terminal = new BufferedTerminal();

    // The in-memory stream is not a TTY, so escape codes would land in the
    // captured text rather than on a terminal.
    (new Tui($this->demoForm()))->output($terminal)->success('Preserves are ready');

    $this->assertStringNotContainsString("\033", $terminal->output());
  }

  public function testOutputKeepsForcedColourOffTerminal(): void {
    $terminal = new BufferedTerminal();

    (new Tui($this->demoForm()))->color(TRUE)->output($terminal)->success('Preserves are ready');

    // Forcing wins over the stream check: the default dark value colour shows.
    $this->assertStringContainsString("\033[32m", $terminal->output());
  }

  public function testOutputHonoursForcedAsciiGlyphs(): void {
    $terminal = new BufferedTerminal();

    (new Tui($this->demoForm()))->unicode(FALSE)->output($terminal)->box('Fruit', 'Welcome');

    $output = $terminal->output();

    $this->assertStringContainsString('+', $output);
    $this->assertStringNotContainsString('╭', $output);
  }

  public function testOutputWrapsToNarrowTerminal(): void {
    // A frame sized past the terminal hard-wraps and corrupts the layout, so
    // the box follows the narrower of the terminal and the default width.
    $terminal = new BufferedTerminal(columns: 30);

    (new Tui($this->demoForm()))->output($terminal)->box('The weekly produce box carries apples, pears, plums, carrots and a bunch of fresh herbs.');

    foreach (explode("\n", trim($terminal->output(), "\n")) as $line) {
      $this->assertLessThanOrEqual(30, Ansi::width($line));
    }
  }

  public function testOutputHonoursTheFacadeMarkdownSwitch(): void {
    $off = new BufferedTerminal();
    $on = new BufferedTerminal();

    (new Tui($this->demoForm()))->output($off)->text('Pick a **ripe** one');
    (new Tui($this->demoForm()))->markdown()->output($on)->text('Pick a **ripe** one');

    // Off, the markup is literal text; on, the subset is consumed and styled.
    $this->assertStringContainsString('**ripe**', $off->output());
    $this->assertStringNotContainsString('**', $on->output());
    $this->assertStringContainsString('ripe', $on->output());
  }

  public function testOutputUsesTheFacadeTheme(): void {
    $terminal = new BufferedTerminal();

    (new Tui($this->demoForm()))->theme(ThemeName::Ember)->color(TRUE)->output($terminal)->info('Packing the order');

    // Ember's accent (bold orange) carries into the info line.
    $this->assertStringContainsString("\033[1;38;5;208m", $terminal->output());
  }

  /**
   * A TUI over a small in-memory form.
   */
  protected function tui(): Tui {
    $form = Form::create('Demo')
      ->panel('p', 'p', function (PanelBuilder $panel): void {
        $panel->text('name')->required();
        $panel->text('machine')->derive(new Derive('{{name}}', Transform::Machine));
      });

    return new Tui($form, env_prefix: 'TEST_');
  }

  /**
   * A minimal Demo form builder.
   */
  protected function demoForm(): Form {
    return Form::create('Demo')->panel('p', 'p', function (PanelBuilder $panel): void {
      $panel->text('name');
    });
  }

  /**
   * A TUI whose fields discover their defaults from the project directory.
   */
  protected function discoveryTui(): Tui {
    $form = Form::create('Update')
      ->panel('Box', 'box', function (PanelBuilder $panel): void {
        $panel->text('Box name', 'name')->default('')->discover(new JsonValue('box.json', 'name'));
        $panel->text('Season', 'season')->default('summer')->discover(new Dotenv('SEASON'));
      });

    return new Tui($form);
  }

  /**
   * Run a whole session on a theme named for a class built on the floor.
   *
   * Selected the way any other theme is and driven to the end, so what comes
   * back is a session a consumer could have run rather than one only a harness
   * can reach.
   *
   * @param bool $color
   *   Whether the terminal is told to paint.
   * @param bool $unicode
   *   Whether the terminal is told it draws glyphs outside ASCII.
   *
   * @return \DrevOps\PhpTui\Testing\BufferedTerminal
   *   The terminal the session drew on.
   */
  protected function floorRun(bool $color, bool $unicode): BufferedTerminal {
    // Down reaches Submit and Enter presses it, so the session opens a panel,
    // draws every piece of furniture around it and ends.
    $terminal = new BufferedTerminal([KeyEncoder::encode(Key::named(KeyName::Down)), KeyEncoder::encode(Key::named(KeyName::Enter))], 60, 20);

    $answers = (new Tui($this->demoForm()))->color($color)->unicode($unicode)->theme(FloorTheme::class)->interact(terminal: $terminal);

    $this->assertInstanceOf(Answers::class, $answers);

    return $terminal;
  }

  /**
   * A TUI forcing colour on or off (and Unicode on).
   */
  protected function colouredTui(bool $color): Tui {
    return (new Tui($this->demoForm()))->color($color)->unicode(TRUE);
  }

  /**
   * A terminal whose background query yields a fixed reply.
   */
  protected function terminalReturning(?string $response): Terminal {
    return new class($response) extends Terminal {

      public function __construct(protected ?string $response) {
        parent::__construct();
      }

      #[\Override]
      public function queryBackground(): ?string {
        return $this->response;
      }

    };
  }

}
