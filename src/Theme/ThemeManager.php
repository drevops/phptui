<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The theme registry and factory.
 *
 * Themes are self-contained classes; this manager resolves a theme name to an
 * instance. The 6 shipped themes are pre-registered ("default", "midnight",
 * "frost", "ember", "mono" and "dos"), and a consumer registers its own under a
 * short name with {@see register()}.
 *
 * {@see create()} also accepts a fully-qualified theme class name, so a
 * one-off theme needs no registration. Terminal-capability detection (colour,
 * Unicode, dark/light background) lives on
 * {@see \DrevOps\PhpTui\Terminal\Terminal}.
 *
 * A theme must be a {@see ThemeInterface} that meets 2 requirements. Its
 * constructor takes a frame width and the consumer's options, and it
 * implements every element interface {@see AbstractTheme} implements.
 *
 * Both are checked when a theme is selected, so a theme that cannot draw the
 * form fails there and not partway through a frame.
 *
 * A border, spacing, a background wash and a patch are optional capabilities.
 * A theme that declares none is still built and still runs a session.
 *
 * @package DrevOps\PhpTui\Theme
 */
final class ThemeManager {

  /**
   * The name => theme-class registry.
   *
   * @var array<string,class-string<\DrevOps\PhpTui\Theme\ThemeInterface>>
   */
  protected static array $registry = [
    'default' => DefaultTheme::class,
    'midnight' => MidnightTheme::class,
    'frost' => FrostTheme::class,
    'ember' => EmberTheme::class,
    'mono' => MonoTheme::class,
    'dos' => DosTheme::class,
  ];

  /**
   * Register a theme class under a name so an appearance can select it.
   *
   * @param string $name
   *   The theme name.
   * @param string $class
   *   The theme class name.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the class is not a theme, cannot be built or cannot draw a form.
   *   Registration fails early, not at the later create() call.
   */
  public static function register(string $name, string $class): void {
    self::$registry[$name] = self::vouch($class);
  }

  /**
   * Create a theme by name.
   *
   * The name is looked up in the registry first (a shipped theme or a name
   * passed to {@see register()}). Otherwise a fully-qualified theme class name
   * is instantiated directly, so a consumer's own theme class needs no
   * registration.
   *
   * An unknown name throws, so a typo does not silently render the default
   * theme. Colour, Unicode and the dark/light mode are display options carried
   * in $options.
   *
   * @param string $name
   *   A registered name, a theme class name, or "" for the default theme.
   * @param int $width
   *   The frame width.
   * @param array<string,mixed> $options
   *   Display options passed to the theme (e.g. "mode", "color", "unicode",
   *   "spacing", "border").
   *
   * @return \DrevOps\PhpTui\Theme\ThemeInterface
   *   The theme instance.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the name is neither registered nor a theme class name, or names a
   *   theme class that cannot be built or cannot draw a form.
   */
  public static function create(string $name = 'default', int $width = ThemeInterface::DEFAULT_WIDTH, array $options = []): ThemeInterface {
    $name = $name === '' ? 'default' : $name;

    $class = self::$registry[$name] ?? NULL;

    if ($class === NULL) {
      if (!is_a($name, ThemeInterface::class, TRUE)) {
        throw new FormException(Translator::t('Unknown theme "@name". Use a registered name (@names), register one with ThemeManager::register(), or pass a theme class name.', [
          '@name' => $name,
          '@names' => implode(', ', array_keys(self::$registry)),
        ]));
      }

      $class = self::vouch($name);
    }

    return new $class($width, $options);
  }

  /**
   * Validate a theme class, or throw with the reason it cannot be used.
   *
   * @param string $class
   *   The class name.
   *
   * @return class-string<\DrevOps\PhpTui\Theme\ThemeInterface>
   *   The class.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the class is not a theme, cannot be instantiated, cannot be built
   *   from a width and options, or cannot draw a form.
   */
  protected static function vouch(string $class): string {
    if (!is_a($class, ThemeInterface::class, TRUE)) {
      throw new FormException(Translator::t('Theme class "@class" must implement @interface.', [
        '@class' => $class,
        '@interface' => ThemeInterface::class,
      ]));
    }

    $reflection = new \ReflectionClass($class);

    // An abstract theme passes the type check and then fatals on the first
    // create(). Throwing here names the class and not the call site.
    if (!$reflection->isInstantiable()) {
      throw new FormException(Translator::t('Theme class "@class" cannot be instantiated.', [
        '@class' => $class,
      ]));
    }

    if (!self::builds($reflection->getConstructor())) {
      throw new FormException(Translator::t('Theme class "@class" must take a frame width and an options array.', [
        '@class' => $class,
      ]));
    }

    $missing = array_diff(self::drawn(), class_implements($class) ?: []);

    if ($missing !== []) {
      throw new FormException(Translator::t('Theme class "@class" cannot draw a form: it does not implement @missing.', [
        '@class' => $class,
        '@missing' => implode(', ', $missing),
      ]));
    }

    return $class;
  }

  /**
   * Whether a constructor takes the 2 arguments create() passes it.
   *
   * @param \ReflectionMethod|null $constructor
   *   The constructor, or NULL when the class declares none.
   *
   * @return bool
   *   TRUE when it takes a width and an options array.
   */
  protected static function builds(?\ReflectionMethod $constructor): bool {
    $parameters = $constructor instanceof \ReflectionMethod ? $constructor->getParameters() : [];

    if (count($parameters) < 2) {
      return FALSE;
    }

    // create() passes only 2 arguments, so every further parameter must be
    // optional.
    foreach (array_slice($parameters, 2) as $extra) {
      if (!$extra->isOptional()) {
        return FALSE;
      }
    }

    return self::takes($parameters[0], ArgumentType::Width) && self::takes($parameters[1], ArgumentType::Options);
  }

  /**
   * Whether a parameter accepts a value of the given type.
   *
   * @param \ReflectionParameter $parameter
   *   The parameter.
   * @param \DrevOps\PhpTui\Theme\ArgumentType $type
   *   The type a caller hands it.
   *
   * @return bool
   *   TRUE when it accepts one.
   */
  protected static function takes(\ReflectionParameter $parameter, ArgumentType $type): bool {
    $declared = $parameter->getType();

    // A parameter with no declared type accepts any value.
    if (!$declared instanceof \ReflectionType) {
      return TRUE;
    }

    // A union accepts the argument when any 1 member does. Any other compound
    // type is a set of interfaces to satisfy at once, which neither a width
    // nor an options array satisfies.
    $alternatives = $declared instanceof \ReflectionUnionType ? $declared->getTypes() : [$declared];

    foreach ($alternatives as $alternative) {
      if (self::named($alternative, $type)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether one declared type accepts the argument a caller hands it.
   *
   * @param \ReflectionType $declared
   *   The declared type.
   * @param \DrevOps\PhpTui\Theme\ArgumentType $type
   *   The argument a caller hands it.
   *
   * @return bool
   *   TRUE when it does.
   */
  protected static function named(\ReflectionType $declared, ArgumentType $type): bool {
    if (!$declared instanceof \ReflectionNamedType) {
      return FALSE;
    }

    $accepted = array_map(static fn(DeclaredType $accepts): string => $accepts->value, $type->accepted());

    return in_array($declared->getName(), $accepted, TRUE);
  }

  /**
   * The element interfaces a theme has to implement to draw a form.
   *
   * The set is read from {@see AbstractTheme} and not listed here.
   * AbstractTheme implements every element interface the blocks and the frame
   * declare, so an interface added there extends this set.
   *
   * @return array<string,class-string>
   *   The interfaces.
   */
  protected static function drawn(): array {
    return array_diff(class_implements(AbstractTheme::class) ?: [], [ThemeInterface::class]);
  }

}
