<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Builder;

use DrevOps\PhpTui\Block\DateBounds;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\FilePickerMode;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Progress;
use DrevOps\PhpTui\Block\RenderMode;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Block\TableSpec;
use DrevOps\PhpTui\Block\Template;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Block\Weekday;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Fixup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Discovery\Dotenv;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Layout\GridLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the fluent form builder.
 */
#[CoversClass(Form::class)]
#[CoversClass(PanelBuilder::class)]
#[CoversClass(FieldBuilder::class)]
#[Group('builder')]
final class FormTest extends TestCase {

  public function testBuildsExpectedForm(): void {
    $fixup = new Fixup(set: 'a', to: 'b', when: Condition::eq('x', 'y'));

    $builder = Form::create('My app')
      ->banner('LOGO')
      ->buttons(TRUE, 'Install', 'Quit')
      ->envPrefix('APP_')
      ->fixup($fixup)
      ->panel('General', 'general', function (PanelBuilder $p): void {
        $p->description('General settings.');
        $p->text('Site name', 'name')->description('The name.')->required()->default('Acme');
        $p->text('Machine name', 'machine_name')->derive(new Derive('{{ name }}'));
        $p->select('Profile', 'profile')->options(['standard' => 'Standard', 'minimal' => 'Minimal'])->default('standard');
        $p->select('Services', 'services')->multiple()->option('solr', 'Solr', 'Search')->option('redis', 'Redis');
        $p->confirm('Keep docs?', 'docs')->default(TRUE)->when(Condition::eq('profile', 'standard'));
        $p->toggle('Visibility', 'visibility')->options(['public' => 'Public', 'private' => 'Private'])->default('private');
        $p->password('Secret', 'secret')->revealable()->confirmation();
        $p->suggest('Timezone', 'timezone')->discover(new Dotenv('TZ'));
        $p->reorder('Priorities', 'ranking')->options(['fast' => 'Fast', 'cheap' => 'Cheap', 'good' => 'Good'])->default(['good', 'fast']);
        $p->panel('Advanced', 'advanced', function (PanelBuilder $sp): void {
          $sp->text('Web root', 'webroot')->default('web');
        });
      });

    $form = $builder->root();

    $this->assertSame('My app', $form->titleText());
    $this->assertSame('LOGO', $builder->bannerText());
    $this->assertTrue($form->buttonPair()->isShown);
    $this->assertSame('Install', $form->buttonPair()->submitLabel);
    $this->assertSame('Quit', $form->buttonPair()->cancelLabel);
    $this->assertSame('APP_', $builder->envPrefixText());
    $this->assertSame([$fixup], $builder->fixups());
    $this->assertSame('General settings.', $form->children()[0]->descriptionText());

    $name = self::fieldOf($form, 'name');
    $this->assertInstanceOf(Field::class, $name);
    $this->assertSame('Site name', $name->labelText());
    $this->assertSame('The name.', $name->descriptionText());
    $this->assertSame(FieldType::Text, $name->type());
    $this->assertSame('Acme', $name->value());
    $this->assertTrue($name->isRequired());

    $machine = self::fieldOf($form, 'machine_name');
    $this->assertInstanceOf(Field::class, $machine);
    $this->assertSame('{{ name }}', $machine->derivation()?->template);

    $profile = self::fieldOf($form, 'profile');
    $this->assertInstanceOf(Field::class, $profile);
    $this->assertSame(FieldType::Select, $profile->type());
    $this->assertSame('standard', $profile->value());
    $this->assertSame('Standard', $profile->optionOf('standard')?->label);

    $services = self::fieldOf($form, 'services');
    $this->assertInstanceOf(Field::class, $services);
    $this->assertSame(FieldType::Select, $services->type());
    $this->assertTrue($services->isMultiple());
    $this->assertSame('Search', $services->optionOf('solr')?->description);

    $docs = self::fieldOf($form, 'docs');
    $this->assertInstanceOf(Field::class, $docs);
    $this->assertSame(FieldType::Confirm, $docs->type());
    $this->assertTrue($docs->value());
    $condition = $docs->condition();
    $this->assertInstanceOf(Condition::class, $condition);
    $this->assertSame(['field' => 'profile', 'eq' => 'standard'], $condition->toArray());

    $visibility = self::fieldOf($form, 'visibility');
    $this->assertInstanceOf(Field::class, $visibility);
    $this->assertSame(FieldType::Toggle, $visibility->type());
    $this->assertSame('private', $visibility->value());
    $this->assertSame('Public', $visibility->optionOf('public')?->label);

    $secret = self::fieldOf($form, 'secret');
    $this->assertInstanceOf(Field::class, $secret);
    $this->assertSame(FieldType::Password, $secret->type());
    $this->assertTrue($secret->isRevealable());
    $this->assertTrue($secret->isConfirmation());

    $timezone = self::fieldOf($form, 'timezone');
    $this->assertInstanceOf(Field::class, $timezone);
    $this->assertSame(FieldType::Suggest, $timezone->type());
    $this->assertInstanceOf(Dotenv::class, $timezone->discovery());
    $this->assertSame('TZ', $timezone->discovery()->key);

    $ranking = self::fieldOf($form, 'ranking');
    $this->assertInstanceOf(Field::class, $ranking);
    $this->assertSame(FieldType::Reorder, $ranking->type());
    // A partial declared default is completed to a full ranking in declared
    // order: the given values first, the remaining options appended.
    $this->assertSame(['good', 'fast', 'cheap'], $ranking->value());

    $webroot = self::fieldOf($form, 'webroot');
    $this->assertInstanceOf(Field::class, $webroot);
    $this->assertSame('web', $webroot->value());
    $this->assertSame('Advanced', $form->children()[0]->children()[0]->titleText());
  }

  public function testDefaultsAndFallbacks(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('t');
        $panel->select('s')->option('a');
        $panel->select('m')->multiple();
        $panel->confirm('c');
        $panel->suggest('g');
        $panel->number('n');
        $panel->calendar('dt');
        $panel->textarea('ta');
        $panel->password('pw');
        $panel->search('se')->option('a');
        $panel->search('ms')->multiple()->option('a');
        $panel->toggle('tg')->option('on', 'On')->option('off', 'Off');
        $panel->filePicker('fp');
        $panel->filePicker('mfp')->multiple();
        $panel->pause('pa');
        $panel->reorder('rk')->option('a')->option('b')->option('c');
      })
      ->root();

    // Type defaults when none is declared.
    $this->assertSame('', self::fieldOf($form, 't')?->value());
    $this->assertSame('', self::fieldOf($form, 's')?->value());
    $this->assertSame([], self::fieldOf($form, 'm')?->value());
    $this->assertFalse(self::fieldOf($form, 'c')?->value());
    $this->assertSame('', self::fieldOf($form, 'g')?->value());
    $this->assertSame(0, self::fieldOf($form, 'n')?->value());
    // A date with no explicit default is empty; the field opens on today.
    $this->assertSame('', self::fieldOf($form, 'dt')?->value());
    $this->assertSame('', self::fieldOf($form, 'ta')?->value());
    $this->assertSame('', self::fieldOf($form, 'pw')?->value());
    // The password options are opt-in, so they default off.
    $password = self::fieldOf($form, 'pw');
    $this->assertInstanceOf(Field::class, $password);
    $this->assertFalse($password->isRevealable());
    $this->assertFalse($password->isConfirmation());
    $this->assertSame('', self::fieldOf($form, 'se')?->value());
    $this->assertSame([], self::fieldOf($form, 'ms')?->value());
    // A toggle defaults to its first option, since it always holds a value.
    $this->assertSame('on', self::fieldOf($form, 'tg')?->value());
    // A single picker defaults to an empty path; a multiple picker to no paths.
    $this->assertSame('', self::fieldOf($form, 'fp')?->value());
    $this->assertSame([], self::fieldOf($form, 'mfp')?->value());
    // A reorder with no declared default ranks every option in declared order.
    $this->assertSame(['a', 'b', 'c'], self::fieldOf($form, 'rk')?->value());
    // The picker options are opt-in, so they default off.
    $picker = self::fieldOf($form, 'fp');
    $this->assertInstanceOf(Field::class, $picker);
    $this->assertSame(FilePickerMode::Any, $picker->pickerConstraints()->mode);
    $this->assertSame('', $picker->pickerStart());
    $this->assertSame([], $picker->pickerConstraints()->extensions);
    $this->assertFalse($picker->isShowingHidden());
    // A pause defaults to acknowledged so headless runs never block on it.
    $this->assertTrue(self::fieldOf($form, 'pa')?->value());

    // Label and option-label fall back to the id/value.
    $this->assertSame('t', self::fieldOf($form, 't')?->labelText());
    $this->assertSame('a', self::fieldOf($form, 's')?->optionOf('a')?->label);

    // Form-level defaults (the global TUI runtime is tested on the Tui facade).
    $this->assertTrue($form->buttonPair()->isShown);
    $this->assertSame('Submit', $form->buttonPair()->submitLabel);
    $this->assertSame('', $form->children()[0]->descriptionText());
  }

  public function testStandaloneOptsOutOfInlineEditing(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->confirm('a');
        $panel->select('b')->option('x')->standalone();
        // A later standalone(FALSE) restores inline editing.
        $panel->text('c')->standalone()->standalone(FALSE);
      })
      ->root();

    // A field is edited inline by default.
    $this->assertSame(RenderMode::Inline, self::fieldOf($form, 'a')?->renderMode());
    // Declaring it standalone opts out to the full-screen editor.
    $this->assertSame(RenderMode::Standalone, self::fieldOf($form, 'b')?->renderMode());
    // standalone(FALSE) restores inline editing.
    $this->assertSame(RenderMode::Inline, self::fieldOf($form, 'c')?->renderMode());
  }

  public function testExternalEditorFlag(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->textarea('Notes', 'notes')->externalEditor();
        $panel->textarea('Plain', 'plain');
      })
      ->root();

    $this->assertTrue(self::fieldOf($form, 'notes')?->isExternalEditor());
    $this->assertFalse(self::fieldOf($form, 'plain')?->isExternalEditor());
  }

  public function testHotkeysFlag(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        // A heading claims no hotkey, and a duplicate is only a conflict
        // while hotkeys are on.
        $panel->select('Fruit', 'fruit')->hotkeys()->heading('[A]ll')->options(['apple' => '[A]pple', 'banana' => '[B]anana']);
        $panel->select('Off', 'off')->hotkeys()->hotkeys(FALSE)->options(['apple' => '[A]pple', 'apricot' => '[A]pricot']);
        $panel->select('Plain', 'plain')->options(['apple' => '[A]pple', 'apricot' => '[A]pricot']);
      })
      ->root();

    $this->assertTrue(self::fieldOf($form, 'fruit')?->isHotkeys());
    $this->assertFalse(self::fieldOf($form, 'off')?->isHotkeys());
    $this->assertFalse(self::fieldOf($form, 'plain')?->isHotkeys());
  }

  public function testNoteField(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->note('Getting started', 'intro')->body('Fill in each field.');
        $panel->note('Bare');
        $panel->note('Boxed', 'boxed')->border();
        $panel->note('Stock', 'stock')->table(['Fruit', 'Qty'], [['Apple', '3'], ['Pear', '5']]);
      })
      ->root();

    $intro = self::markupOf($form, 'intro');
    $this->assertInstanceOf(Markup::class, $intro);
    // The title is the label and the body is what the card shows.
    $this->assertSame('Getting started', $intro->titleText());
    $this->assertSame('Fill in each field.', $intro->bodyText());
    // A note is not bordered unless it opts in.
    $this->assertFalse($intro->isBordered());
    // A note carries no table unless it opts in.
    $this->assertNotInstanceOf(TableSpec::class, $intro->tableSpec());

    // A note declared with one name draws it as the title and answers to the
    // machine form of it.
    $this->assertSame('Bare', self::markupOf($form, 'bare')?->titleText());

    // ->border() draws the card inside a box.
    $this->assertTrue(self::markupOf($form, 'boxed')?->isBordered());

    // ->table() stores the header cells and body rows on the block.
    $stock = self::markupOf($form, 'stock')?->tableSpec();
    $this->assertInstanceOf(TableSpec::class, $stock);
    $this->assertSame(['Fruit', 'Qty'], $stock->headers);
    $this->assertSame([['Apple', '3'], ['Pear', '5']], $stock->rows);
  }

  public function testValidateAndTransformStored(): void {
    $validator = fn (mixed $v): ?string => NULL;
    $transformer = fn (mixed $v): mixed => $v;

    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel) use ($validator, $transformer): void {
        $panel->text('x')->validate($validator)->transform($transformer);
      })
      ->root();

    $field = self::fieldOf($form, 'x');
    $this->assertInstanceOf(Field::class, $field);
    $this->assertSame($validator, $field->validator());
    $this->assertSame($transformer, $field->transformer());
  }

  public function testRequiredFlagAndMessageStored(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Plain', 'plain');
        $panel->text('Produce name', 'name')->required();
        $panel->text('Garden plot name', 'plot')->required(message: 'The garden plot name is required.');
        $panel->text('Delivery note', 'note')->required(FALSE);
      })
      ->root();

    $plain = self::fieldOf($form, 'plain');
    $this->assertInstanceOf(Field::class, $plain);
    $this->assertFalse($plain->isRequired());
    $this->assertSame('', $plain->requiredMessage());

    $name = self::fieldOf($form, 'name');
    $this->assertInstanceOf(Field::class, $name);
    $this->assertTrue($name->isRequired());
    $this->assertSame('', $name->requiredMessage());

    $plot = self::fieldOf($form, 'plot');
    $this->assertInstanceOf(Field::class, $plot);
    $this->assertTrue($plot->isRequired());
    $this->assertSame('The garden plot name is required.', $plot->requiredMessage());

    $note = self::fieldOf($form, 'note');
    $this->assertInstanceOf(Field::class, $note);
    $this->assertFalse($note->isRequired());
  }

  public function testCompletionSourceStored(): void {
    $list = ['acme-site', 'acme-app'];
    $closure = fn (array $answers): array => [];

    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel) use ($list, $closure): void {
        $panel->text('Name', 'name')->complete($list);
        $panel->text('Repo', 'repo')->complete($closure);
        $panel->text('Plain', 'plain');
      })
      ->root();

    $this->assertSame($list, self::fieldOf($form, 'name')?->completion());
    $this->assertSame($closure, self::fieldOf($form, 'repo')?->completion());
    // A field with no completion source defaults to an empty list.
    $this->assertSame([], self::fieldOf($form, 'plain')?->completion());
  }

  public function testEnvNameAndAliasesStored(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Crate size', 'crate_size')->env('LEGACY_CRATE')->envAliases(['OLD_CRATE', 'OLDER_CRATE']);
        $panel->text('Grade', 'grade');
      })
      ->root();

    $crate = self::fieldOf($form, 'crate_size');
    $this->assertInstanceOf(Field::class, $crate);
    $this->assertSame('LEGACY_CRATE', $crate->envName());
    $this->assertSame(['OLD_CRATE', 'OLDER_CRATE'], $crate->envAliasesList());

    // A field that names nothing keeps the mechanical name and no aliases.
    $grade = self::fieldOf($form, 'grade');
    $this->assertInstanceOf(Field::class, $grade);
    $this->assertSame('', $grade->envName());
    $this->assertSame([], $grade->envAliasesList());
  }

  public function testEnvAliasesAreReindexed(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Crate size', 'crate_size')->envAliases([2 => 'OLD_CRATE', 5 => 'OLDER_CRATE']);
      })
      ->root();

    $this->assertSame(['OLD_CRATE', 'OLDER_CRATE'], self::fieldOf($form, 'crate_size')?->envAliasesList());
  }

  public function testGhostTextOptInStored(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->suggest('Fruit', 'fruit')->options(['Apple' => 'Apple'])->ghost();
        $panel->suggest('Berry', 'berry')->options(['Fig' => 'Fig'])->ghost(FALSE);
        $panel->suggest('Plain', 'plain')->options(['Pear' => 'Pear']);
      })
      ->root();

    $this->assertTrue(self::fieldOf($form, 'fruit')?->isGhost());
    $this->assertFalse(self::fieldOf($form, 'berry')?->isGhost());
    // Ghost-text is opt-in, so a field that never asks for it stays without.
    $this->assertFalse(self::fieldOf($form, 'plain')?->isGhost());
  }

  public function testTemplateAssembled(): void {
    $grade = fn (string $value): ?string => $value === 'a' ? NULL : 'nope';

    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel) use ($grade): void {
        $panel->template('Crate label', 'crate')
          ->pattern('{{orchard}}-{{grade}}')
          ->slot('orchard', 'Orchard')
          ->slot('grade', 'Grade', $grade)
          ->default('valley-a');
      })
      ->root();

    $crate = self::fieldOf($form, 'crate');
    $this->assertInstanceOf(Field::class, $crate);
    $this->assertInstanceOf(Template::class, $crate->template());
    $this->assertSame('{{orchard}}-{{grade}}', $crate->template()->pattern());
    $this->assertSame(['orchard', 'grade'], $crate->template()->placeholders());
    $this->assertSame('Orchard', $crate->template()->labelOf('orchard'));
    $this->assertSame($grade, $crate->template()->validatorOf('grade'));
    $this->assertNotInstanceOf(\Closure::class, $crate->template()->validatorOf('orchard'));
    $this->assertSame('valley-a', $crate->value());
  }

  public function testSlotWithoutLabelOrValidatorLeavesBothUnset(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->template('Crate', 'crate')->pattern('{{a}}-{{b}}')->slot('a');
      })
      ->root();

    $template = self::fieldOf($form, 'crate')?->template();
    $this->assertInstanceOf(Template::class, $template);
    $this->assertSame('a', $template->labelOf('a'));
    $this->assertNotInstanceOf(\Closure::class, $template->validatorOf('a'));
  }

  public function testHelpAndPlaceholderCarryOntoTheField(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Crop', 'crop')
          ->description('The crop being logged.')
          ->help('Type a few letters to filter.')
          ->placeholder('E.g. Golden Beetroot');
      })
      ->root();

    $crop = self::fieldOf($form, 'crop');
    $this->assertInstanceOf(Field::class, $crop);
    $this->assertSame('The crop being logged.', $crop->descriptionText());
    $this->assertSame('Type a few letters to filter.', $crop->helpText());
    $this->assertSame('E.g. Golden Beetroot', $crop->placeholderText());
  }

  public function testHelpAndPlaceholderDefaultToEmpty(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Crop', 'crop');
      })
      ->root();

    $crop = self::fieldOf($form, 'crop');
    $this->assertInstanceOf(Field::class, $crop);
    $this->assertSame('', $crop->helpText());
    $this->assertSame('', $crop->placeholderText());
  }

  public function testPatternIsRefusedOnNonTemplateField(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Field "name" of type "text" fills in no fixed shape; ->pattern() applies to template.');

    Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->text('Name', 'name')->pattern('{{a}}-{{b}}');
      })
      ->root();
  }

  public function testNumberBoundsAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->number('Port', 'port')->min(1)->max(65535)->step(5);
        $panel->number('Plain', 'plain');
      })
      ->root();

    $port = self::fieldOf($form, 'port');
    $this->assertInstanceOf(Field::class, $port);
    $this->assertInstanceOf(NumberBounds::class, $port->numberBounds());
    $this->assertSame(1, $port->numberBounds()->min);
    $this->assertSame(65535, $port->numberBounds()->max);
    $this->assertSame(5, $port->numberBounds()->step);

    // A number with nothing declared carries no bounds - behaviour unchanged.
    $this->assertNotInstanceOf(NumberBounds::class, self::fieldOf($form, 'plain')?->numberBounds());
  }

  public function testRatingScaleAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->rating('Recommend us', 'nps')->min(0)->max(10);
        $panel->rating('Taste', 'taste');
      })
      ->root();

    $nps = self::fieldOf($form, 'nps');
    $this->assertInstanceOf(Field::class, $nps);
    $this->assertInstanceOf(NumberBounds::class, $nps->numberBounds());
    $this->assertSame(0, $nps->numberBounds()->min);
    $this->assertSame(10, $nps->numberBounds()->max);
    $this->assertSame(0, $nps->value());

    // A rating with nothing declared still carries a scale: one to five,
    // sitting on its lowest point.
    $taste = self::fieldOf($form, 'taste');
    $this->assertInstanceOf(NumberBounds::class, $taste?->numberBounds());
    $this->assertSame(1, $taste->numberBounds()->min);
    $this->assertSame(5, $taste->numberBounds()->max);
    $this->assertNull($taste->numberBounds()->step);
    $this->assertSame(1, $taste->value());
  }

  public function testRatingKeepsDeclaredDefault(): void {
    $form = Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->rating('taste')->default(4))
      ->root();

    $this->assertSame(4, self::fieldOf($form, 'taste')?->value());
  }

  public function testRatingCaptionsAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->rating('taste')->captions([1 => 'Poor', 5 => 'Excellent']))
      ->root();

    $this->assertSame([1 => 'Poor', 5 => 'Excellent'], self::fieldOf($form, 'taste')?->ratingCaptions());
  }

  /**
   * Tests that captions on the scale are kept, whatever the call order.
   *
   * @param \Closure $declare
   *   The declaration, given the builder of a rating.
   * @param array<int,string> $expected
   *   The captions the built field carries.
   */
  #[DataProvider('dataProviderRatingCaptionsOnScaleAreKept')]
  public function testRatingCaptionsOnScaleAreKept(\Closure $declare, array $expected): void {
    $form = Form::create('T')
      ->panel('P', 'p', static fn(PanelBuilder $p): FieldBuilder => $declare($p->rating('r')))
      ->root();

    $this->assertSame($expected, self::fieldOf($form, 'r')?->ratingCaptions());
  }

  /**
   * Data provider for testRatingCaptionsOnScaleAreKept().
   *
   * @return \Iterator<string, array{\Closure, array<int,string>}>
   *   The declaration and the captions it leaves on the field.
   */
  public static function dataProviderRatingCaptionsOnScaleAreKept(): \Iterator {
    $ends = [0 => 'Unripe', 10 => 'Ripe'];

    yield 'captions first' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions($ends)->min(0)->max(10),
      $ends,
    ];
    yield 'captions between min and max' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->min(0)->captions($ends)->max(10),
      $ends,
    ];
    yield 'captions between max and min' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->max(10)->captions($ends)->min(0),
      $ends,
    ];
    yield 'captions last' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->min(0)->max(10)->captions($ends),
      $ends,
    ];
    yield 'scale through zero' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([-2 => 'Sour', 0 => 'Mild', 2 => 'Sweet'])->min(-2)->max(2),
      [-2 => 'Sour', 0 => 'Mild', 2 => 'Sweet'],
    ];
    yield 'scale below zero' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([-5 => 'Sour', -1 => 'Mild'])->min(-5)->max(-1),
      [-5 => 'Sour', -1 => 'Mild'],
    ];
    yield 'only min declared' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([0 => 'Unripe', 5 => 'Ripe'])->min(0),
      [0 => 'Unripe', 5 => 'Ripe'],
    ];
    yield 'only max declared' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([1 => 'Unripe', 10 => 'Ripe'])->max(10),
      [1 => 'Unripe', 10 => 'Ripe'],
    ];
    yield 'last captions replace earlier ones' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([9 => 'Ripe'])->captions([3 => 'Ready']),
      [3 => 'Ready'],
    ];
    yield 'no captions' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([]),
      [],
    ];
  }

  /**
   * Tests that a caption off the final scale is refused when the form builds.
   *
   * @param \Closure $declare
   *   The declaration, given the builder of a rating.
   * @param int $point
   *   The refused point.
   * @param string $scale
   *   The range phrase of the final scale.
   */
  #[DataProvider('dataProviderRatingCaptionOffScaleThrows')]
  public function testRatingCaptionOffScaleThrows(\Closure $declare, int $point, string $scale): void {
    // The declaration runs before the exception is expected, so a caption
    // refused at the call instead of the build fails the test.
    $form = Form::create('T')->panel('P', 'p', static fn(PanelBuilder $p): FieldBuilder => $declare($p->rating('r')));

    $this->expectException(FormException::class);
    $this->expectExceptionMessage(sprintf('Field "r" captions the point %d, which is outside its scale of %s.', $point, $scale));

    $form->root();
  }

  /**
   * Data provider for testRatingCaptionOffScaleThrows().
   *
   * @return \Iterator<string, array{\Closure, int, string}>
   *   The declaration, the refused point and the range phrase of the scale.
   */
  public static function dataProviderRatingCaptionOffScaleThrows(): \Iterator {
    $captions = [2 => 'Unripe', 9 => 'Ripe'];

    yield 'captions first' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions($captions)->min(2)->max(8),
      9,
      'between 2 and 8',
    ];
    yield 'captions between min and max' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->min(2)->captions($captions)->max(8),
      9,
      'between 2 and 8',
    ];
    yield 'captions between max and min' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->max(8)->captions($captions)->min(2),
      9,
      'between 2 and 8',
    ];
    yield 'captions last' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->min(2)->max(8)->captions($captions),
      9,
      'between 2 and 8',
    ];
    yield 'below the scale' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([1 => 'Unripe'])->min(2)->max(8),
      1,
      'between 2 and 8',
    ];
    yield 'above the default scale' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([6 => 'Ripe']),
      6,
      'between 1 and 5',
    ];
    yield 'below the default scale' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([0 => 'Unripe']),
      0,
      'between 1 and 5',
    ];
    yield 'above a scale from zero' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([4 => 'Ripe'])->min(0)->max(3),
      4,
      'between 0 and 3',
    ];
    yield 'below a scale through zero' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([-3 => 'Sour'])->min(-2)->max(2),
      -3,
      'between -2 and 2',
    ];
    yield 'only min declared' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([6 => 'Ripe'])->min(0),
      6,
      'between 0 and 5',
    ];
    yield 'only max declared' => [
      static fn(FieldBuilder $r): FieldBuilder => $r->captions([0 => 'Unripe'])->max(10),
      0,
      'between 1 and 10',
    ];
  }

  #[DataProvider('dataProviderRatingCollapsedScaleThrows')]
  public function testRatingCollapsedScaleThrows(int $min, int $max): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage(sprintf('Field "r" declares a scale from %d to %d; a scale needs at least two points', $min, $max));

    Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->rating('r')->min($min)->max($max))
      ->root();
  }

  /**
   * Data provider for testRatingCollapsedScaleThrows().
   *
   * @return \Iterator<string, array{int, int}>
   *   The declared ends of a scale holding fewer than two points.
   */
  public static function dataProviderRatingCollapsedScaleThrows(): \Iterator {
    yield 'one point' => [3, 3];
    yield 'inverted' => [5, 2];
  }

  public function testDateBoundsAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->calendar('Birthday', 'birthday')->minDate('2000-01-01')->maxDate('2030-12-31')->weekStart(Weekday::Sunday);
        $panel->calendar('Plain', 'plain');
      })
      ->root();

    $birthday = self::fieldOf($form, 'birthday');
    $this->assertInstanceOf(Field::class, $birthday);
    $this->assertInstanceOf(DateBounds::class, $birthday->dateBounds());
    $this->assertSame('2000-01-01', $birthday->dateBounds()->min?->format('Y-m-d'));
    $this->assertSame('2030-12-31', $birthday->dateBounds()->max?->format('Y-m-d'));
    $this->assertSame(Weekday::Sunday, $birthday->dateBounds()->weekStart);

    // A date with nothing declared still carries bounds, defaulting to a
    // Monday-first, open range.
    $plain = self::fieldOf($form, 'plain');
    $this->assertInstanceOf(DateBounds::class, $plain?->dateBounds());
    $this->assertNotInstanceOf(\DateTimeImmutable::class, $plain->dateBounds()->min);
    $this->assertNotInstanceOf(\DateTimeImmutable::class, $plain->dateBounds()->max);
    $this->assertSame(Weekday::Monday, $plain->dateBounds()->weekStart);
  }

  public function testDateBoundsAreRefusedOnNonDateField(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Field "t" of type "text" picks no date; ->minDate() applies to calendar.');

    Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->text('t')->minDate('2020-01-01'))
      ->root();
  }

  public function testPageSizeAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->search('Paged', 'paged')->options(['a' => 'A'])->pageSize(5);
        $panel->search('Plain', 'plain')->options(['a' => 'A']);
      })
      ->root();

    $this->assertSame(5, self::fieldOf($form, 'paged')?->pageRows());

    // A field with nothing declared carries no page size and uses the default.
    $this->assertNull(self::fieldOf($form, 'plain')?->pageRows());
  }

  public function testSelectionBoundsAssembled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->select('Tags', 'tags')->multiple()->minSelections(2)->maxSelections(4)->option('a')->option('b');
        $panel->search('Services', 'svc')->multiple()->minSelections(1)->option('x');
        $panel->filePicker('Files', 'files')->multiple()->maxSelections(3);
        $panel->select('Plain', 'plain')->multiple()->option('a');
      })
      ->root();

    $tags = self::fieldOf($form, 'tags');
    $this->assertInstanceOf(Field::class, $tags);
    $this->assertInstanceOf(SelectionBounds::class, $tags->selectionBounds());
    $this->assertSame(2, $tags->selectionBounds()->min);
    $this->assertSame(4, $tags->selectionBounds()->max);

    // A min-only bound leaves the ceiling open.
    $svc = self::fieldOf($form, 'svc');
    $this->assertInstanceOf(SelectionBounds::class, $svc?->selectionBounds());
    $this->assertSame(1, $svc->selectionBounds()->min);
    $this->assertNull($svc->selectionBounds()->max);

    // A file picker also takes selection bounds; a max-only bound leaves the
    // floor open.
    $files = self::fieldOf($form, 'files');
    $this->assertInstanceOf(SelectionBounds::class, $files?->selectionBounds());
    $this->assertNull($files->selectionBounds()->min);
    $this->assertSame(3, $files->selectionBounds()->max);

    // A multiple field with no selection limits carries none.
    $this->assertNotInstanceOf(SelectionBounds::class, self::fieldOf($form, 'plain')?->selectionBounds());
  }

  public function testFilePickerOptions(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $panel): void {
        $panel->filePicker('Config', 'config')->startIn('/opt')->filesOnly()->extensions(['yml', 'yaml'])->showHidden()->maxSize(1048576);
        $panel->filePicker('Assets', 'assets')->multiple()->directoriesOnly();
      })
      ->root();

    $form_field = self::fieldOf($form, 'config');
    $this->assertInstanceOf(Field::class, $form_field);
    $this->assertSame(FieldType::FilePicker, $form_field->type());
    $this->assertSame(FilePickerMode::File, $form_field->pickerConstraints()->mode);
    $this->assertSame('/opt', $form_field->pickerStart());
    $this->assertSame(['yml', 'yaml'], $form_field->pickerConstraints()->extensions);
    $this->assertSame(1048576, $form_field->pickerConstraints()->maxSize);
    $this->assertTrue($form_field->isShowingHidden());

    $assets = self::fieldOf($form, 'assets');
    $this->assertInstanceOf(Field::class, $assets);
    $this->assertSame(FieldType::FilePicker, $assets->type());
    $this->assertTrue($assets->isMultiple());
    $this->assertSame(FilePickerMode::Directory, $assets->pickerConstraints()->mode);
  }

  public function testOptionTypesAndDisabled(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->select('profile')
          ->heading('Recommended')
          ->option('standard', 'Standard')
          ->separator()
          ->option('demo', 'Demo', 'A demo', disabled: TRUE, disabled_reason: 'requires PHP 8.4');
      })
      ->root();

    $profile = self::fieldOf($form, 'profile');
    $this->assertInstanceOf(Field::class, $profile);

    $options = $profile->optionsList();
    $this->assertCount(4, $options);
    $this->assertSame(OptionType::Heading, $options[0]->type);
    $this->assertSame('Recommended', $options[0]->label);
    $this->assertSame(OptionType::Option, $options[1]->type);
    $this->assertSame(OptionType::Separator, $options[2]->type);
    $this->assertTrue($options[3]->isDisabled);
    $this->assertSame('requires PHP 8.4', $options[3]->disabledReason);

    $this->assertSame(['standard'], $profile->selectableValues());
  }

  public function testRepeatedOptionValueOverridesInPlace(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->select('s')->option('a', 'First')->separator()->option('a', 'Second');
      })
      ->root();

    $field = self::fieldOf($form, 's');
    $this->assertInstanceOf(Field::class, $field);

    // The second declaration overrides the first in place; the separator stays.
    $this->assertCount(2, $field->optionsList());
    $this->assertSame('Second', $field->optionOf('a')?->label);
    $this->assertSame(['a'], $field->selectableValues());
  }

  #[DataProvider('dataProviderToggleInvalidDefaultThrows')]
  public function testToggleInvalidDefaultThrows(mixed $default): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Toggle field "t" default must be one of: a, b.');

    Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->toggle('t')->option('a')->option('b')->default($default))
      ->root();
  }

  /**
   * Data provider for testToggleInvalidDefaultThrows().
   *
   * @return \Iterator<string, array{mixed}>
   *   A default value that is not one of the toggle's option values.
   */
  public static function dataProviderToggleInvalidDefaultThrows(): \Iterator {
    yield 'unknown string' => ['c'];
    yield 'boolean' => [TRUE];
    yield 'integer' => [123];
    yield 'null' => [NULL];
  }

  public function testToggleNumericStringOptionsDefaultToFirstValue(): void {
    $form = Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->toggle('flag')->option('0', 'Off')->option('1', 'On'))
      ->root();

    // The implicit default is the first option's value "0" as a string, not a
    // numeric-string coerced to int by the array key.
    $this->assertSame('0', self::fieldOf($form, 'flag')?->value());
  }

  public function testReorderToleratesDirtyDefault(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->reorder('rk')->option('a')->option('b')->default('notalist');
        $p->reorder('rk2')->option('a')->option('b')->default(['b', 42, 'a']);
      })
      ->root();

    // A non-list default falls back to the full declared order.
    $this->assertSame(['a', 'b'], self::fieldOf($form, 'rk')?->value());
    // Non-string entries are ignored; the remaining values still complete it.
    $this->assertSame(['b', 'a'], self::fieldOf($form, 'rk2')?->value());
  }

  public function testModalPanelBuildsWithConfiguredButtons(): void {
    $form = Form::create('T')
      ->panel('Root', 'root', function (PanelBuilder $p): void {
        $p->text('name');
        $p->panel('Delete?', 'confirm', function (PanelBuilder $m): void {
          $m->modal('Yes', 'No')->description('This cannot be undone.');
          $m->confirm('sure');
        });
      })
      ->root();

    $modal = $form->children()[0]->children()[0];
    $this->assertTrue($modal->isModal());
    $this->assertSame('This cannot be undone.', $modal->descriptionText());
    $this->assertSame('Yes', $modal->buttonPair()->submitLabel);
    $this->assertSame('No', $modal->buttonPair()->cancelLabel);
    $this->assertTrue($modal->buttonPair()->isShown);
  }

  public function testModalDefaultsButtonLabels(): void {
    $form = Form::create('T')
      ->panel('M', 'm', fn(PanelBuilder $p): PanelBuilder => $p->modal())
      ->root();

    $modal = $form->children()[0];
    $this->assertTrue($modal->isModal());
    $this->assertSame('Submit', $modal->buttonPair()->submitLabel);
    $this->assertSame('Cancel', $modal->buttonPair()->cancelLabel);
  }

  public function testLayoutFlowsToTheTreeAndItsPanels(): void {
    $form = Form::create('Demo')
      ->layout(1, 2)
      ->panel('A', 'a', function (PanelBuilder $p): void {
        $p->layout(2);
        $p->panel('A1', 'a1', fn(PanelBuilder $sp): FieldBuilder => $sp->text('One', 'one'));
        $p->panel('A2', 'a2', fn(PanelBuilder $sp): FieldBuilder => $sp->text('Two', 'two'));
      })
      ->panel('B', 'b', fn(PanelBuilder $p): FieldBuilder => $p->text('Three', 'three'))
      ->panel('C', 'c', fn(PanelBuilder $p): FieldBuilder => $p->text('Four', 'four'))
      ->root();

    // The counts are the arrangement, so what they declare is the layout the
    // panel is arranged by rather than something the panel carries itself.
    $this->assertInstanceOf(GridLayout::class, $form->regionLayout());
    $this->assertSame([['above'], ['window-1'], ['window-2', 'window-3'], ['below']], $form->regionLayout()->lines());
    $this->assertSame([['above'], ['window-1', 'window-2'], ['below']], $form->children()[0]->regionLayout()->lines());
    // A panel without a declaration keeps the default row list.
    $this->assertSame([['content']], $form->children()[1]->regionLayout()->lines());
  }

  #[DataProvider('dataProviderBuildThrows')]
  public function testBuildThrows(\Closure $declare, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    $declare();
  }

  /**
   * Data provider for testBuildThrows().
   *
   * @return \Iterator<string, array{\Closure, string}>
   *   A declaration the builder refuses, and the message it refuses it with.
   */
  public static function dataProviderBuildThrows(): \Iterator {
    yield 'template without a pattern' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->template('Crate', 'crate'))
          ->root();
      },
      'Field "crate" is a template field but declares no pattern',
    ];

    yield 'rating with a step' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->rating('r')->step(2))
          ->root();
      },
      'Field "r" declares a step of 2 on a scale whose points are its steps',
    ];

    yield 'unparseable date bound' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->calendar('d')->minDate('2026-13-01'))
          ->root();
      },
      'Field "d" declares an invalid date "2026-13-01".',
    ];

    yield 'min date after max date' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->calendar('d')->minDate('2026-12-31')->maxDate('2026-01-01');
          })
          ->root();
      },
      'Field "d" declares min date 2026-12-31 after max date 2026-01-01.',
    ];

    yield 'number min above max' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->number('n')->min(10)->max(1))
          ->root();
      },
      'Field "n" declares min 10 greater than max 1.',
    ];

    yield 'non-positive number step' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->number('n')->step(0))
          ->root();
      },
      'Field "n" declares a non-positive step 0.',
    ];

    yield 'non-positive file size' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->filePicker('f')->maxSize(0))
          ->root();
      },
      'Field "f" declares a maximum file size of 0 below one byte.',
    ];

    yield 'non-positive page size' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->search('n')->pageSize(0))
          ->root();
      },
      'Field "n" declares a non-positive page size 0.',
    ];

    yield 'multiple on a single-value type' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->text('t')->multiple())
          ->root();
      },
      'Field "t" of type "text" does not collect several values',
    ];

    yield 'selection limits without multiple' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->select('s')->minSelections(2)->option('a');
          })
          ->root();
      },
      'Field "s" declares selection limits but is not multiple',
    ];

    yield 'selection min above max' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->select('s')->multiple()->minSelections(5)->maxSelections(2);
          })
          ->root();
      },
      'Field "s" declares min 5 selections greater than max 2.',
    ];

    yield 'hotkey claimed twice' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->select('s')->hotkeys()->options(['apple' => '[A]pple', 'apricot' => '[a]pricot']);
          })
          ->root();
      },
      'Field "s" has options "[A]pple" and "[a]pricot" both claiming the hotkey "a".',
    ];

    yield 'selection min below one' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->select('s')->multiple()->minSelections(0);
          })
          ->root();
      },
      'Selection bounds declare a minimum of 0 below one.',
    ];

    yield 'field id used twice' => [
      static function (): void {
        Form::create('T')
          ->panel('A', 'a', fn(PanelBuilder $p): FieldBuilder => $p->text('x'))
          ->panel('B', 'b', fn(PanelBuilder $p): FieldBuilder => $p->text('x'))
          ->root();
      },
      'Duplicate field id "x".',
    ];

    yield 'toggle without two options' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->toggle('t')->option('only'))
          ->root();
      },
      'Toggle field "t" must have exactly two options, 1 given.',
    ];

    yield 'toggle with a heading' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->toggle('t')->heading('Fruit')->option('a')->option('b');
          })
          ->root();
      },
      'Toggle field "t" allows only plain options - no headings, separators or disabled rows.',
    ];

    yield 'toggle with a separator' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->toggle('t')->option('a')->separator()->option('b');
          })
          ->root();
      },
      'Toggle field "t" allows only plain options - no headings, separators or disabled rows.',
    ];

    yield 'toggle with a disabled option' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->toggle('t')->option('a')->option('b', disabled: TRUE);
          })
          ->root();
      },
      'Toggle field "t" allows only plain options - no headings, separators or disabled rows.',
    ];

    yield 'toggle with one option and a heading' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->toggle('t')->heading('Fruit')->option('a');
          })
          ->root();
      },
      'Toggle field "t" allows only plain options - no headings, separators or disabled rows.',
    ];

    yield 'reorder with a single option' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->reorder('r')->option('only'))
          ->root();
      },
      'Reorder field "r" must have at least two options, 1 given.',
    ];

    yield 'reorder with a structural option' => [
      static function (): void {
        Form::create('T')
          ->panel('P', 'p', function (PanelBuilder $p): void {
            $p->reorder('r')->option('a')->separator()->option('b');
          })
          ->root();
      },
      'Reorder field "r" allows only plain options - no headings, separators or disabled rows.',
    ];

    yield 'modal panel holding a sub-panel' => [
      static function (): void {
        Form::create('T')
          ->panel('Confirm', 'confirm', function (PanelBuilder $m): void {
            $m->modal();
            $m->panel('Nested', 'nested', fn(PanelBuilder $n): FieldBuilder => $n->text('x'));
          })
          ->root();
      },
      'Modal panel "confirm" cannot contain sub-panels.',
    ];

    yield 'form slots below the panels' => [
      static function (): void {
        Form::create('Demo')
          ->layout(1)
          ->panel('A', 'a', fn(PanelBuilder $p): FieldBuilder => $p->text('One', 'one'))
          ->panel('B', 'b', fn(PanelBuilder $p): FieldBuilder => $p->text('Two', 'two'))
          ->root();
      },
      'The grid of "Demo" declares 1 window(s) for 2 panel(s).',
    ];

    yield 'form slots above the panels' => [
      static function (): void {
        Form::create('Demo')
          ->layout(2, 2)
          ->panel('A', 'a', fn(PanelBuilder $p): FieldBuilder => $p->text('One', 'one'))
          ->panel('B', 'b', fn(PanelBuilder $p): FieldBuilder => $p->text('Two', 'two'))
          ->root();
      },
      'The grid of "Demo" declares 4 window(s) for 2 panel(s).',
    ];

    yield 'panel slots mismatch its children' => [
      static function (): void {
        Form::create('Demo')
          ->panel('A', 'a', function (PanelBuilder $p): void {
            $p->layout(2);
            $p->panel('A1', 'a1', fn(PanelBuilder $sp): FieldBuilder => $sp->text('One', 'one'));
          })
          ->root();
      },
      'The grid of "a" declares 2 window(s) for 1 panel(s).',
    ];

    yield 'zero-width row' => [
      static function (): void {
        Form::create('Demo')
          ->layout(0, 2)
          ->panel('A', 'a', fn(PanelBuilder $p): FieldBuilder => $p->text('One', 'one'))
          ->panel('B', 'b', fn(PanelBuilder $p): FieldBuilder => $p->text('Two', 'two'))
          ->root();
      },
      'Every visual row of a grid holds at least one window.',
    ];
  }

  #[DataProvider('dataProviderMistakeIsRefusedWhereItIsMade')]
  public function testMistakeIsRefusedWhereItIsMade(\Closure $declare, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    // Nothing is sealed here: a mistake needing no more than the argument it
    // was given is refused at the call that made it.
    $declare(new PanelBuilder('p', 'P'));
  }

  /**
   * Data provider for testMistakeIsRefusedWhereItIsMade().
   *
   * @return \Iterator<string, array{\Closure, string}>
   *   A declaration refused at the call, and the message it is refused with.
   */
  public static function dataProviderMistakeIsRefusedWhereItIsMade(): \Iterator {
    yield 'non-positive number step' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->number('n')->step(0),
      'Field "n" declares a non-positive step 0.',
    ];

    yield 'step on a rating scale' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->rating('r')->step(2),
      'Field "r" declares a step of 2 on a scale whose points are its steps',
    ];

    yield 'unparseable earliest date' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->calendar('d')->minDate('2026-13-01'),
      'Field "d" declares an invalid date "2026-13-01".',
    ];

    yield 'unparseable latest date' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->calendar('d')->maxDate('the-first'),
      'Field "d" declares an invalid date "the-first".',
    ];

  }

  public function testProgressRowStillTakesTheStepsItRuns(): void {
    $root = Form::create('T')
      ->panel('P', 'p', fn(PanelBuilder $p): Progress => $p->progress('Packing crates', 'packing')->steps(4))
      ->root();

    $packing = $root->children()[0]->in(RegionName::Content)->blocks()[0];

    $this->assertInstanceOf(Progress::class, $packing);
    $this->assertSame(4, $packing->total());
  }

  /**
   * Tests that a kind-scoped setter refuses the kinds it does not apply to.
   *
   * @param \Closure $declare
   *   The declaration, given a panel builder.
   * @param string $message
   *   The message it is refused with.
   */
  #[DataProvider('dataProviderKindScopedSetterRefusesTheWrongKind')]
  public function testKindScopedSetterRefusesTheWrongKind(\Closure $declare, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    $declare(new PanelBuilder('p', 'P'));
  }

  /**
   * Data provider for testKindScopedSetterRefusesTheWrongKind().
   *
   * Every setter the builder scopes to particular kinds appears once, called on
   * a kind it does not apply to, so a setter that stops refusing is caught.
   *
   * @return \Iterator<string, array{\Closure, string}>
   *   The declaration and the message refusing it.
   */
  public static function dataProviderKindScopedSetterRefusesTheWrongKind(): \Iterator {
    yield 'placeholder' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->confirm('f')->placeholder('E.g. Pear'),
      'Field "f" of type "confirm" draws no input buffer to ghost; ->placeholder() applies to text, suggest, number, textarea, password, search.',
    ];
    yield 'multiple' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->multiple(),
      'Field "f" of type "text" does not collect several values; ->multiple() applies to select, search, filepicker.',
    ];
    yield 'revealable' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->revealable(),
      'Field "f" of type "text" masks nothing to reveal; ->revealable() applies to password.',
    ];
    yield 'confirmation' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->confirmation(),
      'Field "f" of type "text" keeps no secret to confirm; ->confirmation() applies to password.',
    ];
    yield 'externalEditor' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->externalEditor(),
      'Field "f" of type "text" composes no long-form text to hand off; ->externalEditor() applies to textarea.',
    ];
    yield 'hotkeys' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->search('f')->hotkeys(),
      'Field "f" of type "search" takes no option hotkeys; ->hotkeys() applies to select.',
    ];
    yield 'min' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->min(1),
      'Field "f" of type "text" counts through no numbers; ->min() applies to number, rating.',
    ];
    yield 'max' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->max(9),
      'Field "f" of type "text" counts through no numbers; ->max() applies to number, rating.',
    ];
    yield 'step' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->step(2),
      'Field "f" of type "text" counts through no numbers; ->step() applies to number.',
    ];
    yield 'captions' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->captions([1 => 'Poor']),
      'Field "f" of type "text" draws no scale to caption; ->captions() applies to rating.',
    ];
    yield 'minSelections' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->minSelections(2),
      'Field "f" of type "text" does not collect several values; ->minSelections() applies to select, search, filepicker.',
    ];
    yield 'maxSelections' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->maxSelections(3),
      'Field "f" of type "text" does not collect several values; ->maxSelections() applies to select, search, filepicker.',
    ];
    yield 'startIn' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->startIn('/orchard'),
      'Field "f" of type "text" browses no filesystem; ->startIn() applies to filepicker.',
    ];
    yield 'filesOnly' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->filesOnly(),
      'Field "f" of type "text" browses no filesystem; ->filesOnly() applies to filepicker.',
    ];
    yield 'directoriesOnly' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->directoriesOnly(),
      'Field "f" of type "text" browses no filesystem; ->directoriesOnly() applies to filepicker.',
    ];
    yield 'extensions' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->extensions(['csv']),
      'Field "f" of type "text" browses no filesystem; ->extensions() applies to filepicker.',
    ];
    yield 'showHidden' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->showHidden(),
      'Field "f" of type "text" browses no filesystem; ->showHidden() applies to filepicker.',
    ];
    yield 'maxSize' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->maxSize(64),
      'Field "f" of type "text" browses no filesystem; ->maxSize() applies to filepicker.',
    ];
    yield 'pageSize' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->pageSize(5),
      'Field "f" of type "text" draws no list to page; ->pageSize() applies to select, toggle, suggest, search, reorder, filepicker.',
    ];
    yield 'minDate' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->minDate('2026-01-01'),
      'Field "f" of type "text" picks no date; ->minDate() applies to calendar.',
    ];
    yield 'maxDate' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->maxDate('2026-12-31'),
      'Field "f" of type "text" picks no date; ->maxDate() applies to calendar.',
    ];
    yield 'weekStart' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->weekStart(Weekday::Sunday),
      'Field "f" of type "text" picks no date; ->weekStart() applies to calendar.',
    ];
    yield 'complete' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->number('f')->complete(['Pear']),
      'Field "f" of type "number" completes no typed text; ->complete() applies to text.',
    ];
    yield 'ghost' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->ghost(),
      'Field "f" of type "text" ranks no options to preview; ->ghost() applies to suggest.',
    ];
    yield 'pattern' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->pattern('{{a}}-{{b}}'),
      'Field "f" of type "text" fills in no fixed shape; ->pattern() applies to template.',
    ];
    yield 'slot' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->slot('a', 'A'),
      'Field "f" of type "text" fills in no fixed shape; ->slot() applies to template.',
    ];
    yield 'option' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->option('apple', 'Apple'),
      'Field "f" of type "text" shows no options; ->option() applies to select, toggle, suggest, search, reorder.',
    ];
    yield 'separator' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->separator(),
      'Field "f" of type "text" shows no options; ->separator() applies to select, toggle, suggest, search, reorder.',
    ];
    yield 'heading' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->heading('Fruit'),
      'Field "f" of type "text" shows no options; ->heading() applies to select, toggle, suggest, search, reorder.',
    ];
    yield 'options' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->text('f')->options(['apple' => 'Apple']),
      'Field "f" of type "text" shows no options; ->options() applies to select, toggle, suggest, search, reorder.',
    ];
    yield 'optionsFrom' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->select('f')->optionsFrom(static fn(string $query, array $answers): array => []),
      'Field "f" of type "select" runs no query; ->optionsFrom() applies to suggest, search.',
    ];
    yield 'minQuery' => [
      static fn(PanelBuilder $p): FieldBuilder => $p->select('f')->minQuery(2),
      'Field "f" of type "select" runs no query; ->minQuery() applies to suggest, search.',
    ];
  }

  #[DataProvider('dataProviderEveryRefusalIsTheSameFamily')]
  public function testEveryRefusalIsTheSameFamily(\Closure $declare): void {
    try {
      $declare();
    }
    catch (\Throwable $exception) {
      // One catch covers the lot, whichever surface refused - and it is the
      // widest one, so a refusal that left the family fails the assertion
      // rather than escaping as an error nobody reads.
      $this->assertInstanceOf(FormException::class, $exception);

      return;
    }

    $this->fail('The declaration was taken rather than refused.');
  }

  /**
   * Data provider for testEveryRefusalIsTheSameFamily().
   *
   * @return \Iterator<string, array{\Closure}>
   *   A declaration refused by one of the surfaces that refuse one.
   */
  public static function dataProviderEveryRefusalIsTheSameFamily(): \Iterator {
    yield 'the builder, at the call' => [static fn(): FieldBuilder => (new PanelBuilder('p', 'P'))->number('n')->step(0)];
    yield 'the builder, at the seal' => [
      static fn(): Panel => Form::create('T')
        ->panel('P', 'p', fn(PanelBuilder $p): FieldBuilder => $p->number('n')->min(10)->max(1))
        ->root(),
    ];
    yield 'a block guard' => [static fn(): Field => (new Field('n', 'N'))->env('ORCHARD-BASKET')];
    yield 'a limit' => [static fn(): NumberBounds => new NumberBounds(10, 1)];
    yield 'the form, once its tree is built' => [
      static function (): Form {
        $form = Form::create('T');
        $form->root();

        return $form->panel('Late', 'late', fn(PanelBuilder $p): FieldBuilder => $p->text('x'));
      },
    ];
  }

  #[DataProvider('dataProviderDeclarationAfterTheTreeIsBuiltIsRefused')]
  public function testDeclarationAfterTheTreeIsBuiltIsRefused(\Closure $declare, string $message): void {
    $form = Form::create('Orchard')->panel('Basket', 'basket', fn(PanelBuilder $p): FieldBuilder => $p->text('Fruit', 'fruit'));
    $form->root();

    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    $declare($form);
  }

  /**
   * Data provider for testDeclarationAfterTheTreeIsBuiltIsRefused().
   *
   * @return \Iterator<string, array{\Closure, string}>
   *   A declaration arriving too late, and the message it is refused with.
   */
  public static function dataProviderDeclarationAfterTheTreeIsBuiltIsRefused(): \Iterator {
    yield 'a panel' => [
      static fn(Form $form): Form => $form->panel('Late', 'late', fn(PanelBuilder $p): FieldBuilder => $p->text('x')),
      'Form "Orchard" declares a panel after its tree was built; declare every panel before the form is collected or its tree is read.',
    ];

    yield 'a layout' => [
      static fn(Form $form): Form => $form->layout(1),
      'Form "Orchard" declares a layout after its tree was built',
    ];

    yield 'its buttons' => [
      static fn(Form $form): Form => $form->buttons(FALSE),
      'Form "Orchard" declares its buttons after its tree was built',
    ];
  }

  public function testTreeIsBuiltOnceAndHandedBackAsItStands(): void {
    $form = Form::create('Orchard')->panel('Basket', 'basket', fn(PanelBuilder $p): FieldBuilder => $p->text('Fruit', 'fruit'));

    $this->assertSame($form->root(), $form->root());
  }

  /**
   * The field of a given id, anywhere in the declared tree.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The panel every declared panel hangs from.
   * @param string $id
   *   The field id.
   *
   * @return \DrevOps\PhpTui\Block\Field|null
   *   The field, or NULL when the tree holds none of that id.
   */
  protected static function fieldOf(Panel $root, string $id): ?Field {
    foreach (Tree::fields($root) as $field) {
      if ($field->id() === $id) {
        return $field;
      }
    }

    return NULL;
  }

  /**
   * The markup block of a given id, anywhere in the declared tree.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The panel every declared panel hangs from.
   * @param string $id
   *   The block id.
   *
   * @return \DrevOps\PhpTui\Block\Markup|null
   *   The block, or NULL when the tree holds none of that id.
   */
  protected static function markupOf(Panel $root, string $id): ?Markup {
    foreach (Tree::panels($root) as $panel) {
      foreach ($panel->blocks() as $block) {
        if ($block instanceof Markup && $block->id() === $id) {
          return $block;
        }
      }
    }

    return NULL;
  }

}
