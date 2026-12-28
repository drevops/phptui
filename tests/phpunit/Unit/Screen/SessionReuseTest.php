<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Mode;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\KeyRouter;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Testing\KeyEncoder;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests what a session leaves on the form, and what its queries read.
 */
#[CoversClass(ScreenController::class)]
#[CoversClass(Collector::class)]
#[CoversClass(Field::class)]
#[CoversClass(KeyRouter::class)]
#[Group('screen')]
final class SessionReuseTest extends TestCase {

  public function testAnswersOfOneSessionAreNotTheNextDefaults(): void {
    $form = $this->form();
    $enter = Key::named(KeyName::Enter);

    $answers = (new TuiTester($form))->run($enter, $enter, ' Runs', $enter);
    $this->assertSame('Coast Runs', $answers->value('courier'));

    $tui = new Tui($form);
    $this->assertSame('Coast', $tui->collect()->value('courier'));
    $this->assertStringNotContainsString('Runs', json_encode($tui->schema(), JSON_THROW_ON_ERROR) . $tui->agentHelp());
  }

  public function testInterruptedSessionLeavesNoFieldOpen(): void {
    $form = $this->form();
    $enter = Key::named(KeyName::Enter);

    try {
      (new TuiTester($form))->run($enter, $enter, ' Runs', Key::named(KeyName::Interrupt));
    }
    catch (InterruptException) {
      // The tester reports the interrupt as the session does.
    }

    $field = Tree::fields($form->root())[0];

    $this->assertSame(Mode::View, $field->mode());
    $this->assertNull($field->editor());
    $this->assertSame('Coast', (new TuiTester($form))->run()->value('courier'));
  }

  public function testNewSessionClosesTheFieldsLeftOpen(): void {
    $root = $this->form()->root();
    $field = Tree::fields($root)[0];
    $field->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such courier.' : NULL);
    $field->open();
    $field->accept('plum');
    $this->assertSame('No such courier.', $field->refusal());

    new KeyRouter($root);

    $this->assertSame(Mode::View, $field->mode());
    $this->assertNull($field->refusal());
  }

  public function testQuerySourceReadsNoHiddenAnswer(): void {
    $read = [];
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use (&$read): void {
      $p->search('Crate', 'crate')->optionsFrom(static function (string $query, array $answers) use (&$read): array {
        $read = array_keys($answers);

        return ['apple' => 'Apple'];
      });
      $p->confirm('Organic only?', 'organic')->default(FALSE);
      $p->text('Grower', 'grower')->default('Valley')->when(Condition::eq('organic', TRUE));
    });

    (new TuiTester($form))->run(Key::named(KeyName::Enter), Key::named(KeyName::Enter));

    $this->assertSame(['crate', 'organic'], $read);
  }

  public function testKeyAfterTypedTextMeetsTheRowsOfThatText(): void {
    $queries = [];
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use (&$queries): void {
      $p->search('Crate', 'crate')->optionsFrom(static function (string $query) use (&$queries): array {
        $queries[] = $query;

        return $query === 'pe' ? ['pear' => 'Pear'] : ['apple' => 'Apple'];
      });
    });
    $enter = Key::named(KeyName::Enter);

    $answers = (new TuiTester($form))->run($enter, $enter, 'pe' . KeyEncoder::encode($enter));

    $this->assertSame('pear', $answers->value('crate'));
    $this->assertSame(['', 'pe'], $queries);
  }

  /**
   * A form of 1 text field.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(): Form {
    return Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Coast');
    });
  }

}
