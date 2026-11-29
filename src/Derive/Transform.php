<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Derive;

use AlexSkrypnyk\Str2Name\Str2Name;

/**
 * A value transform a derive rule normalizes its result with.
 *
 * Each case is an allowlisted str2name conversion, and its backing value is
 * the name of the {@see Str2Name} method that performs it.
 *
 * @package DrevOps\PhpTui\Derive
 */
enum Transform: string {

  case Machine = 'machine';
  case Kebab = 'kebab';
  case Pascal = 'pascal';
  case Snake = 'snake';
  case Camel = 'camel';
  case Cobol = 'cobol';
  case Train = 'train';
  case Flat = 'flat';
  case Constant = 'constant';
  case Label = 'label';
  case Sentence = 'sentence';
  case Abbreviation = 'abbreviation';
  case Domain = 'domain';
  case Filepath = 'filepath';
  case Id = 'id';
  case PhpClass = 'phpClass';
  case PhpFunction = 'phpFunction';
  case PhpMethod = 'phpMethod';
  case PhpNamespace = 'phpNamespace';
  case PhpPackage = 'phpPackage';
  case PhpPackageName = 'phpPackageName';
  case Host = 'host';
  case Lower = 'lower';
  case Upper = 'upper';
  case Initials = 'initials';

  /**
   * Apply the transform to a value.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The transformed value.
   */
  public function apply(string $value): string {
    $callable = [Str2Name::class, $this->value];

    // @codeCoverageIgnoreStart
    if (!is_callable($callable)) {
      return $value;
    }
    // @codeCoverageIgnoreEnd
    $result = $callable($value);

    return is_string($result) ? $result : $value;
  }

}
