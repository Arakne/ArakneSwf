<?php

namespace Arakne\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use Stringable;

use function array_map;
use function implode;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_nan;
use function is_null;
use function is_numeric;
use function is_scalar;
use function is_string;
use function iterator_to_array;

/**
 * Utilities for type conversion
 */
final class TypeUtils
{
    /**
     * Implements the ECMAScript "toPrimitive" directive
     *
     * @param mixed $value
     * @return int|string|bool|null|float
     *
     * @see https://262.ecma-international.org/6.0/#sec-toprimitive
     */
    public static function toPrimitive(mixed $value): int|string|bool|null|float
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return implode(',', array_map(self::toString(...), $value));
            } else {
                $value = new ScriptObject($value);
            }
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        // @todo handle valueOf and number hint
        return '[object Object]';
    }

    /**
     * Get the ECMAScript string representation of a value
     */
    public static function toString(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            is_float($value) && is_nan($value) => 'NaN',
            $value === INF => 'Infinity',
            $value === -INF => '-Infinity',
            $value === 0.0 => '0',
            is_scalar($value), $value instanceof ScriptString => (string) $value,
            is_array($value) && array_is_list($value) => implode(',', array_map(self::toString(...), $value)),
            default => (string) self::toPrimitive($value),
        };
    }

    /**
     * Get the numeric representation of a value
     * If the value is not a valid numeric value, NaN will be used.
     */
    public static function toNumeric(mixed $value): int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return (int) $value;
        }

        $value = self::toPrimitive($value);

        return is_numeric($value) ? (float) $value : NAN;
    }

    /**
     * Convert the value to a boolean
     *
     * Note: this is the SWF7 algorithm, on previous versions,
     * the string value is converted to number before converting to boolean,
     * instead of checking its length.
     */
    public static function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return (bool) $value;
        }

        if (is_float($value)) {
            return !is_nan($value) && (bool) $value;
        }

        if (is_string($value) || $value instanceof ScriptString) {
            return (string) $value !== '';
        }

        if (is_object($value) || is_array($value)) {
            return true;
        }

        return false;
    }

    /**
     * Convert plain PHP value to there corresponding AVM1 value
     *
     * @param mixed $value
     * @return mixed
     */
    public static function toScript(mixed $value): mixed
    {
        if (is_string($value)) {
            return new ScriptString($value);
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return ScriptArray::fromArray($value);
            } else {
                return new ScriptObject($value);
            }
        }

        return $value;
    }

    /**
     * Convert internal AVM1 value representation to plain PHP
     *
     * @param mixed $value AVM1 internal value to convert
     * @param bool $convertScriptObjectToArray If true, will convert ScriptObject instances to associative array
     *
     * @return mixed
     */
    public static function toPhp(mixed $value, bool $convertScriptObjectToArray = false): mixed
    {
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if ($value instanceof ScriptString) {
            return (string) $value;
        }

        if ($value instanceof ScriptArray) {
            $value = $value->jsonSerialize();
        }

        if ($value instanceof ScriptObject && $convertScriptObjectToArray) {
            $value = $value->jsonSerialize();
        }

        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $key => $item) {
                $normalized[$key] = self::toPhp($item, $convertScriptObjectToArray);
            }

            return $normalized;
        }

        return $value;
    }
}
