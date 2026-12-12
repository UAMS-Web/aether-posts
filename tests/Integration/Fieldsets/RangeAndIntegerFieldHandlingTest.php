<?php

declare(strict_types=1);

use Illuminate\Validation\Validator as LaravelValidator;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Validator as FieldsValidator;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Integer as AetherInteger;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Range as AetherRange;
use UAMSWebAetherPosts\Tests\TestCase;

/**
 * How the News block's `count` and `offset` fields, and the audio blueprint's `episode_number` and
 * `season_number` fields, store and validate a value in a host, where `uams-web/aether-fieldtypes`
 * replaces core's `range` and `integer` fieldtypes (UAMS-Web/aether-posts#165).
 *
 * @command  vendor/bin/pest tests/Integration/Fieldsets/RangeAndIntegerFieldHandlingTest.php
 */
beforeAll(function (): void {
    TestCase::$bootFieldtypes = true;
});

afterAll(function (): void {
    TestCase::$bootFieldtypes = false;
});

/**
 * Every field entry (`handle` plus `field`) at any depth of a parsed YAML document.
 *
 * @param  array<array-key, mixed>  $document  The parsed document.
 * @return array<string, array<array-key, mixed>> The inline field definitions, by handle.
 */
function inlineFieldDefinitions(array $document): array
{
    $definitions = [];
    foreach ($document as $value) {
        if (! is_array($value)) {
            continue;
        }

        if (is_string($value['handle'] ?? null) && is_array($value['field'] ?? null)) {
            $definitions[$value['handle']] = $value['field'];
        }

        $definitions += inlineFieldDefinitions($value);
    }

    return $definitions;
}

/**
 * A field as the add-on's own YAML defines it.
 *
 * @param  string  $handle  The field handle.
 * @return Field The field, on whichever fieldtype the booted add-ons register.
 */
function shippedNumberField(string $handle): Field
{
    $document = \in_array($handle, ['count', 'offset'], true)
        ? mustBeArray(Fieldset::find('aether-posts::uamsweb_block_news')?->contents(), 'the News block fieldset')
        : mustBeArray(Yaml::parseFile(__DIR__.'/../../../resources/collection-blueprints/posts/audio.yaml'), 'the audio blueprint');

    return new Field($handle, mustBeArray(inlineFieldDefinitions($document)[$handle] ?? null, "the {$handle} field"));
}

/**
 * The value the field would store for a submitted one.
 *
 * @param  string  $handle  The field handle.
 * @param  ?string  $value  The submitted value.
 * @return mixed The processed value.
 */
function storedNumber(string $handle, ?string $value): mixed
{
    // `setValue()` and `process()` declare no return type, so each step is narrowed back to the field
    $submitted = mustBe(Field::class, shippedNumberField($handle)->setValue($value), 'the field with its value');

    return mustBe(Field::class, $submitted->process(), 'the processed field')->value();
}

/**
 * Whether the field's own rules refuse a submitted value.
 *
 * @param  string  $handle  The field handle.
 * @param  int  $value  The submitted value.
 * @return bool Whether validation fails.
 */
function refusesNumber(string $handle, int $value): bool
{
    $fields = mustBe(Fields::class, (new Fields)->setFields(collect([$handle => shippedNumberField($handle)])), 'the fields');
    $valued = mustBe(Fields::class, $fields->addValues([$handle => $value]), 'the fields with their values');
    $validator = mustBe(FieldsValidator::class, $valued->validator(), 'the fields validator');

    return mustBe(LaravelValidator::class, $validator->validator(), 'the validator')->fails();
}

it('resolves the number fields on the fieldtype add-on', function (string $handle, string $fieldtype): void {
    expect(mustBe(Fieldtype::class, shippedNumberField($handle)->fieldtype(), 'the fieldtype')::class)->toBe($fieldtype);
})->with([
    ['count', AetherRange::class],
    ['offset', AetherRange::class],
    ['episode_number', AetherInteger::class],
    ['season_number', AetherInteger::class],
]);

it('stores a submitted whole number as an int', function (string $handle): void {
    expect(storedNumber($handle, '4'))->toBe(4);
})->with(['count', 'offset', 'episode_number', 'season_number']);

it('stores an empty value as null', function (string $handle): void {
    expect(storedNumber($handle, null))->toBeNull()
        ->and(storedNumber($handle, ''))->toBeNull();
})->with(['count', 'offset', 'episode_number', 'season_number']);

it('accepts the ends of the News block ranges', function (string $handle, int $value): void {
    expect(refusesNumber($handle, $value))->toBeFalse();
})->with([['count', 1], ['count', 9], ['offset', 0], ['offset', 8]]);

it('refuses a value outside the News block ranges', function (string $handle, int $value): void {
    expect(refusesNumber($handle, $value))->toBeTrue();
})->with([['count', 0], ['count', 10], ['offset', -1], ['offset', 9]]);
