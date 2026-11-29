<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Derive;

use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Derive\Deriver;
use DrevOps\PhpTui\Derive\Transform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the deriver's fixpoint settling.
 */
#[CoversClass(Deriver::class)]
#[Group('derive')]
final class DeriverTest extends TestCase {

  public function testInterpolationAndTransform(): void {
    $rules = ['machine' => new Derive('{{name}}', Transform::Machine)];

    $out = (new Deriver())->derive($rules, ['name' => 'Acme Site', 'machine' => ''], []);

    $this->assertSame('acme_site', $out['machine']);
  }

  public function testChainSettles(): void {
    $rules = [
      'machine' => new Derive('{{name}}', Transform::Machine),
      'domain' => new Derive('{{ machine }}.com', Transform::Host),
    ];

    $out = (new Deriver())->derive($rules, ['name' => 'Acme Site', 'machine' => '', 'domain' => ''], []);

    $this->assertSame('acme_site', $out['machine']);
    $this->assertSame('acme-site.com', $out['domain']);
  }

  public function testReversedChainSettles(): void {
    $rules = [
      'basket' => new Derive('{{ crate }}'),
      'crate' => new Derive('{{ fruit }}'),
      'fruit' => new Derive('{{ seed }}'),
    ];

    $out = (new Deriver())->derive($rules, ['seed' => 'apple', 'fruit' => '', 'crate' => '', 'basket' => ''], []);

    $this->assertSame('apple', $out['fruit']);
    $this->assertSame('apple', $out['crate']);
    $this->assertSame('apple', $out['basket']);
  }

  public function testCycleStopsAfterRuleCountPlusOnePasses(): void {
    $rules = [
      'pear' => new Derive('{{ plum }}'),
      'plum' => new Derive('{{ pear }}o'),
    ];

    $out = (new Deriver())->derive($rules, ['pear' => '', 'plum' => ''], []);

    $this->assertSame('oo', $out['pear']);
    $this->assertSame('ooo', $out['plum']);
  }

  public function testOverriddenNotRecomputed(): void {
    $rules = ['machine' => new Derive('{{name}}', Transform::Machine)];

    $out = (new Deriver())->derive($rules, ['name' => 'Acme', 'machine' => 'pinned'], ['machine' => TRUE]);

    $this->assertSame('pinned', $out['machine']);
  }

  public function testMissingTokenResolvesEmpty(): void {
    $rules = ['x' => new Derive('a-{{nope}}-b')];

    $out = (new Deriver())->derive($rules, ['x' => ''], []);

    $this->assertSame('a--b', $out['x']);
  }

}
