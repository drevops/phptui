<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use AlexSkrypnyk\Str2Name\Str2Name;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The layouts a form can pick from, by name.
 *
 * Unlike a region, a layout is named and reusable: the same one serves a
 * screen and a panel. The shipped layouts are the layout classes beside this
 * one, read from the directory and not listed here, so no list can differ from
 * what is shipped.
 *
 * 3 routes reach a layout: a shipped {@see LayoutName}, a name a consumer
 * registered, or the class itself. Each call builds a new instance, because 2
 * forms picking the same layout must not share its regions.
 *
 * The last registration under a name wins, and a layout registered under a
 * shipped name replaces the shipped one until {@see reset()}.
 *
 * All 3 routes pass a name and nothing else, so none of them reaches an
 * arrangement that needs more than a name. Such an arrangement is built where
 * that input is written.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class LayoutManager {

  /**
   * The suffix a layout class name carries.
   */
  protected const string SUFFIX = 'Layout';

  /**
   * The shipped layouts, keyed by name, once the directory has been read.
   *
   * @var array<string,class-string<\DrevOps\PhpTui\Screen\Layout\LayoutInterface>>|null
   */
  protected static ?array $shipped = NULL;

  /**
   * The layouts a consumer registered, keyed by name.
   *
   * @var array<string,class-string<\DrevOps\PhpTui\Screen\Layout\LayoutInterface>>
   */
  protected static array $registry = [];

  /**
   * Register a layout under a name.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface $name
   *   The name a form picks it by.
   * @param string $class
   *   The layout class.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the class is not a layout, is not instantiable, or declares a
   *   constructor parameter, optional ones included.
   */
  public static function register(LayoutNameInterface $name, string $class): void {
    self::$registry[(string) $name->value] = self::vouch($class);
  }

  /**
   * Build a layout by name, or by class name.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface|string $name
   *   A shipped name, a registered name, or a layout class name.
   *
   * @return \DrevOps\PhpTui\Screen\Layout\LayoutInterface
   *   The layout.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the name is neither shipped nor registered and is not a layout class
   *   that is instantiable and declares no constructor parameter.
   */
  public static function create(LayoutNameInterface|string $name = LayoutName::Default): LayoutInterface {
    if ($name instanceof LayoutNameInterface) {
      $class = self::$registry[$name->value] ?? self::shipped()[$name->value] ?? NULL;

      if ($class !== NULL) {
        return new $class();
      }
    }

    if (!is_string($name) || !is_a($name, LayoutInterface::class, TRUE)) {
      throw new FormException(Translator::t('Unknown layout "@name". Registered: @names.', [
        '@name' => $name instanceof LayoutNameInterface ? $name->value : $name,
        '@names' => implode(', ', self::names()),
      ]));
    }

    $class = self::vouch($name);

    return new $class();
  }

  /**
   * The names a layout can be reached by, the shipped ones first.
   *
   * @return list<string>
   *   The names.
   */
  public static function names(): array {
    return array_keys(self::shipped() + self::$registry);
  }

  /**
   * Remove every registration a consumer made.
   *
   * A shipped name that a registration replaced picks the shipped layout again.
   */
  public static function reset(): void {
    self::$registry = [];
  }

  /**
   * The layouts that ship, keyed by the name a form picks them by.
   *
   * @return array<string,class-string<\DrevOps\PhpTui\Screen\Layout\LayoutInterface>>
   *   The classes, keyed by name.
   */
  protected static function shipped(): array {
    if (self::$shipped !== NULL) {
      return self::$shipped;
    }

    $shipped = [];

    foreach (self::files(__DIR__) as $short) {
      $class = __NAMESPACE__ . '\\' . $short;

      // The directory holds this manager too.
      if (!is_a($class, LayoutInterface::class, TRUE)) {
        continue;
      }

      // A class that cannot be built from a name alone cannot be picked by
      // name, so the interface and any abstract base are skipped here.
      if (!self::admits($class)) {
        continue;
      }

      $shipped[self::name($short)] = $class;
    }

    return self::$shipped = $shipped;
  }

  /**
   * The class names a directory's PHP files carry.
   *
   * Reading with glob() does not go through the stream wrapper layer, so it
   * matches nothing on a phar:// path and a packaged library finds no layouts
   * at all. scandir() goes through the wrapper, and sorts ascending as glob()
   * does.
   *
   * @param string $dir
   *   The directory to read.
   *
   * @return list<string>
   *   The class names, without their namespace, in ascending order.
   */
  protected static function files(string $dir): array {
    $entries = scandir($dir);
    // @codeCoverageIgnoreStart
    if ($entries === FALSE) {
      return [];
    }
    // @codeCoverageIgnoreEnd
    $names = [];

    foreach ($entries as $entry) {
      if (!str_ends_with($entry, '.php')) {
        continue;
      }

      $names[] = basename($entry, '.php');
    }

    return $names;
  }

  /**
   * The name a shipped class is picked by.
   *
   * @param string $short
   *   The class name, without its namespace.
   *
   * @return string
   *   The name.
   */
  protected static function name(string $short): string {
    if (str_ends_with($short, self::SUFFIX)) {
      $short = substr($short, 0, -strlen(self::SUFFIX));
    }

    return Str2Name::pascal2kebab($short);
  }

  /**
   * Vouch for a layout class, or say why it is not one.
   *
   * @param string $class
   *   The class name.
   *
   * @return class-string<\DrevOps\PhpTui\Screen\Layout\LayoutInterface>
   *   The class.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the class is not a layout, is not instantiable, or declares a
   *   constructor parameter, optional ones included.
   */
  protected static function vouch(string $class): string {
    if (!is_a($class, LayoutInterface::class, TRUE)) {
      throw new FormException(Translator::t('Layout class "@class" must implement @interface.', [
        '@class' => $class,
        '@interface' => LayoutInterface::class,
      ]));
    }

    // An abstract layout, or one built from something a name cannot carry,
    // passes the type check and then fatals on the first create(): refusing it
    // here names the class rather than the call site.
    if (!self::admits($class)) {
      throw new FormException(Translator::t('Layout class "@class" cannot be built from a name alone.', [
        '@class' => $class,
      ]));
    }

    return $class;
  }

  /**
   * Whether a layout class is one a name is enough to build.
   *
   * All 3 routes pass a name and nothing else, so a class they can build
   * requires nothing else either.
   *
   * A grid is an example of a class this excludes: its shape is what it
   * arranges, 2 grids of different shapes are different arrangements, and no
   * name states the shape.
   *
   * @param class-string $class
   *   The class name.
   *
   * @return bool
   *   TRUE when the class is instantiable and its constructor declares no
   *   parameter. An optional parameter still makes it FALSE.
   */
  protected static function admits(string $class): bool {
    $reflection = new \ReflectionClass($class);

    return $reflection->isInstantiable() && ($reflection->getConstructor()?->getNumberOfParameters() ?? 0) === 0;
  }

}
