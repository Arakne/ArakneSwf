<?php

namespace Arakne\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptString;

use function is_bool;
use function is_float;
use function is_int;
use function is_nan;
use function is_object;
use function is_string;
use function strcmp;

/**
 * Utility class to perform AMV1 comparisons
 */
final readonly class Comparator
{
    /**
     * Implements lossy equality of AVM1
     */
    public static function equals(mixed $a, mixed $b): bool
    {
        $a = $a instanceof ScriptString ? (string) $a : $a;
        $b = $b instanceof ScriptString ? (string) $b : $b;

        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            // Flash Player 7+ differs from ECMAScript: NaN == NaN is true.
            return $a == $b || (is_nan((float) $a) && is_nan((float) $b));
        }

        if (is_string($a) && is_string($b)) {
            return $a === $b;
        }

        if ($a === null && $b === null) {
            return true;
        }

        if (is_bool($a)) {
            return self::equals((int) $a, $b);
        }

        if (is_bool($b)) {
            return self::equals($a, (int) $b);
        }

        if (is_object($a) && is_object($b)) {
            return $a === $b;
        }

        if (is_object($a) || is_object($b)) {
            return self::equals(TypeUtils::toPrimitive($a), TypeUtils::toPrimitive($b));
        }

        if ((is_string($a) && (is_int($b) || is_float($b)))
            || (is_string($b) && (is_int($a) || is_float($a)))) {
            return TypeUtils::toNumeric($a) == TypeUtils::toNumeric($b);
        }

        return false;
    }

    /**
     * Implements "less than" (i.e. $a < $b) of the AVM1
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/less2/#adobe-documentation
     * @see https://262.ecma-international.org/5.1/#sec-11.8.5
     */
    public static function lessThan(mixed $a, mixed $b): ?bool
    {
        // On SWF >= 7, comparison with null returns `undefined`
        if ($a === null || $b === null) {
            return null;
        }

        $a = TypeUtils::toPrimitive($a);
        $b = TypeUtils::toPrimitive($b);

        if (is_string($a) && is_string($b)) {
            return strcmp($a, $b) < 0;
        }

        $a = TypeUtils::toNumeric($a);
        $b = TypeUtils::toNumeric($b);

        // Comparison with NaN returns `undefined`
        if ((is_float($a) && is_nan($a)) || (is_float($b) && is_nan($b))) {
            return null;
        }

        return $a < $b;
    }
}
