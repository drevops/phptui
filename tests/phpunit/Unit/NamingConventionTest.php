<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Theme\Border;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Guards the naming and return type conventions across the source.
 */
#[CoversNothing]
final class NamingConventionTest extends TestCase {

  /**
   * Members that keep their name because a consumer's subclass can use them.
   */
  protected const array EXCEPTIONS = ['KeyParser::isPartialCharacter()', 'BorderCapableTrait::$borderStyle'];

  public function testPredicateTakesNoArgument(): void {
    $found = [];

    foreach ($this->methods() as $name => $method) {
      if (preg_match('/^is[A-Z]/', $method->getName()) === 1 && $method->getNumberOfParameters() > 0) {
        $found[] = $name;
      }
    }

    $this->assertSame([], array_values(array_diff($found, self::EXCEPTIONS)), 'Name a method that takes an argument with a verb.');
  }

  public function testMethodReturningThisDeclaresStatic(): void {
    $found = [];

    foreach ($this->methods() as $name => $method) {
      $lines = (array) file((string) $method->getFileName());
      $body = implode('', array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));

      if (str_contains($body, 'return $this;') && (string) $method->getReturnType() !== 'static') {
        $found[] = $name;
      }
    }

    $this->assertSame([], $found, 'Declare ": static" on a method that returns $this.');
  }

  public function testBorderPropertyIsNamedBorder(): void {
    $found = [];

    foreach ($this->classes() as $class) {
      foreach ($class->getProperties() as $property) {
        if (ltrim((string) $property->getType(), '?') === Border::class && $property->getName() !== 'border') {
          $found[] = sprintf('%s::$%s', $this->declaringName($class, $property->getName()), $property->getName());
        }
      }
    }

    $this->assertSame([], array_values(array_diff($found, self::EXCEPTIONS)), 'Name a property that holds a Border "$border".');
  }

  /**
   * The methods each source file declares, keyed by class and method name.
   *
   * @return array<string,\ReflectionMethod>
   *   The methods.
   */
  protected function methods(): array {
    $methods = [];

    foreach ($this->classes() as $class) {
      foreach ($class->getMethods() as $method) {
        // A method from a trait or a parent is declared in another file.
        if ($method->getFileName() === $class->getFileName()) {
          $methods[sprintf('%s::%s()', $class->getShortName(), $method->getName())] = $method;
        }
      }
    }

    return $methods;
  }

  /**
   * The short name of the trait a property comes from, or of the class.
   *
   * @param \ReflectionClass<object> $class
   *   The class holding the property.
   * @param string $property
   *   The property name.
   *
   * @return string
   *   The short name.
   */
  protected function declaringName(\ReflectionClass $class, string $property): string {
    $declaring = $class->getProperty($property)->getDeclaringClass();

    foreach ($declaring->getTraits() as $trait) {
      if ($trait->hasProperty($property)) {
        return $trait->getShortName();
      }
    }

    return $declaring->getShortName();
  }

  /**
   * Every class, interface, trait and enum of the source.
   *
   * @return list<\ReflectionClass<object>>
   *   The reflections.
   */
  protected function classes(): array {
    $root = dirname(__DIR__, 3) . '/src/';
    $classes = [];

    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $entry) {
      if (!$entry instanceof \SplFileInfo || $entry->getExtension() !== 'php') {
        continue;
      }

      $name = 'DrevOps\\PhpTui\\' . str_replace('/', '\\', substr($entry->getPathname(), strlen($root), -4));

      if (class_exists($name) || interface_exists($name) || trait_exists($name)) {
        $classes[] = new \ReflectionClass($name);
      }
    }

    $this->assertNotEmpty($classes);

    return $classes;
  }

}
