<?php

declare(strict_types=1);

/**
 * Control-flow type narrowing for the test suite.
 *
 * These narrow a value by control flow instead of `assert()`, so PHPStan verifies the declared
 * type, nothing depends on assertions being compiled in, and a failure names the subject.
 */
if (! function_exists('mustBe')) {
    /**
     * Narrow a value to an expected class, failing by name when it is something else.
     *
     * @template TExpected of object
     *
     * @param  class-string<TExpected>  $expected  The class or interface required.
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return TExpected The value, typed as the expected class.
     */
    function mustBe(string $expected, mixed $value, string $subject): object
    {
        if (! $value instanceof $expected) {
            throw new RuntimeException(sprintf(
                'Expected %s to be a %s, got %s.',
                $subject,
                $expected,
                get_debug_type($value),
            ));
        }

        return $value;
    }
}

if (! function_exists('mustBeString')) {
    /**
     * Narrow a value to a string, failing by name when it is not one.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return string The value, typed as a string.
     */
    function mustBeString(mixed $value, string $subject): string
    {
        if (! is_string($value)) {
            throw new RuntimeException(sprintf(
                'Expected %s to be a string, got %s.',
                $subject,
                get_debug_type($value),
            ));
        }

        return $value;
    }
}

if (! function_exists('mustBeArray')) {
    /**
     * Narrow a value to an array, failing by name when it is not one.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return array<array-key, mixed> The value, typed as an array.
     */
    function mustBeArray(mixed $value, string $subject): array
    {
        if (! is_array($value)) {
            throw new RuntimeException(sprintf(
                'Expected %s to be an array, got %s.',
                $subject,
                get_debug_type($value),
            ));
        }

        return $value;
    }
}
