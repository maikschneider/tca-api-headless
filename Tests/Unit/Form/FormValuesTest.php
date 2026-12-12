<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\FieldShape;
use MaikSchneider\TcaApiHeadless\Form\FormValues;
use MaikSchneider\TcaApiHeadless\Form\InvalidFormValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormValuesTest extends UnitTestCase
{
    #[Test]
    public function valuesFollowTheValuePathsOfTheFields(): void
    {
        $values = self::json('{"name":"Jane","address":{"city":"Dresden","line":{"0":"Main Street 1"}},"topics":["a","b"],"contact":"mail"}');

        self::assertSame(
            ['name' => 'Jane', 'address' => ['city' => 'Dresden', 'line' => [0 => 'Main Street 1']], 'topics' => ['a', 'b'], 'contact' => 'mail'],
            FormValues::arguments($values, self::fields()),
        );
        self::assertSame(['topics' => ['01', 'a']], FormValues::arguments(self::json('{"topics":["01","a"]}'), self::fields()), 'options are strings, in the order sent');
    }

    #[Test]
    public function missingEmptyAndClearedValuesStayDistinct(): void
    {
        self::assertSame([], FormValues::arguments(self::json('{}'), self::fields()), 'a field left out has no value');
        self::assertSame(['name' => '', 'topics' => '', 'contact' => ''], FormValues::arguments(self::json('{"name":"","topics":[],"contact":""}'), self::fields()), 'an empty list is the empty string of the native inputs');
        self::assertSame(['address' => []], FormValues::arguments(self::json('{"address":{}}'), self::fields()), 'an empty group has no values');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function mismatches(): iterable
    {
        yield 'an unknown field' => ['{"email":"jane@example.com"}', true];
        yield 'a dotted key for a nested field' => ['{"address.city":"Dresden"}', true];
        yield 'a key below a field' => ['{"address":{"city":{"name":"Dresden"}}}', false];
        yield 'an unknown key in a group' => ['{"address":{"zip":"01099"}}', true];
        yield 'an argument of EXT:form' => ['{"__state":"forged"}', true];
        yield 'null' => ['{"name":null}', false];
        yield 'a number' => ['{"name":1}', false];
        yield 'a list for a string' => ['{"name":["Jane"]}', false];
        yield 'a string for a list' => ['{"topics":"a"}', false];
        yield 'an object for a list' => ['{"topics":{"0":"a"}}', false];
        yield 'a list of numbers' => ['{"topics":[1]}', false];
        yield 'no option' => ['{"contact":"fax"}', false];
        yield 'a label instead of an option' => ['{"contact":"Mail"}', false];
        yield 'an option twice' => ['{"topics":["a","a"]}', false];
        yield 'no option in a list' => ['{"topics":["a","c"]}', false];
        yield 'an empty string in a list' => ['{"topics":[""]}', false];
        yield 'a string for a group' => ['{"address":"Dresden"}', false];
        yield 'a list for a group of numeric keys' => ['{"address":{"line":["Main Street 1"]}}', false];
    }

    #[Test]
    #[DataProvider('mismatches')]
    public function valuesThatDoNotFitTheFieldsAreRejected(string $json, bool $unknown): void
    {
        try {
            FormValues::arguments(self::json($json), self::fields());
            self::fail('The values are accepted.');
        } catch (InvalidFormValues $exception) {
            self::assertSame($unknown, $exception->unknown);
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function dates(): iterable
    {
        yield 'a full date' => ['2026-03-29', 'Y-m-d', true];
        yield 'a leap day' => ['2028-02-29', 'Y-m-d', true];
        yield 'a date with a time' => ['28.03.2026 02:30', 'd.m.Y H:i', true];
        yield 'no leap day' => ['2026-02-29', 'Y-m-d', false];
        yield 'a day that does not exist' => ['2026-04-31', 'Y-m-d', false];
        yield 'a 13th month' => ['2026-13-01', 'Y-m-d', false];
        yield 'no leading zeros' => ['2026-3-9', 'Y-m-d', false];
        yield 'another format' => ['29.03.2026', 'Y-m-d', false];
        yield 'a time zone' => ['2026-03-29T00:00:00Z', 'Y-m-d', false];
        yield 'trailing text' => ['2026-03-29 ', 'Y-m-d', false];
        yield 'a date without its time' => ['29.03.2026', 'd.m.Y H:i', false];
        yield 'the 24th hour' => ['29.03.2026 24:00', 'd.m.Y H:i', false];
        yield 'a NUL byte' => ["2026-03-29\0", 'Y-m-d', false];
    }

    #[Test]
    #[DataProvider('dates')]
    public function aDateFieldTakesExistingDatesInItsFormatOnly(string $value, string $format, bool $accepted): void
    {
        self::assertSame($accepted, FieldShape::date($format, false)->accepts($value));
        self::assertTrue(FieldShape::date($format, false)->accepts(''), 'the empty string clears it');
    }

    #[Test]
    public function aDatePickerSendsItsFormatAlongLikeItsNativeInputs(): void
    {
        $fields = ['date' => FieldShape::date('Y-m-d', false), 'picker' => FieldShape::date('d.m.Y', true)];

        self::assertSame(
            ['date' => '2026-03-29', 'picker' => ['date' => '29.03.2026', 'dateFormat' => 'd.m.Y']],
            FormValues::arguments(self::json('{"date":"2026-03-29","picker":"29.03.2026"}'), $fields),
        );
        self::assertSame(['picker' => ['date' => '', 'dateFormat' => 'd.m.Y']], FormValues::arguments(self::json('{"picker":""}'), $fields));
    }

    #[Test]
    public function anAdvancedPasswordIsAPasswordWithItsConfirmation(): void
    {
        $fields = ['account.password' => FieldShape::confirmedPassword(), 'name' => FieldShape::string()];

        self::assertSame(
            ['account' => ['password' => ['password' => 'a', 'confirmation' => 'b']]],
            FormValues::arguments(self::json('{"account":{"password":{"confirmation":"b","password":"a"}}}'), $fields),
        );
        self::assertSame(['name' => 'x', 'account' => ['password' => ['password' => '', 'confirmation' => '']]], FormValues::arguments(self::json('{"name":"x"}'), $fields), 'left out like two empty inputs');
        foreach (['"a"', '{"password":"a"}', '{"password":"a","confirmation":"a","x":""}', '{"password":"a","confirmation":null}', '["a","a"]'] as $value) {
            self::assertFalse(FieldShape::confirmedPassword()->accepts(json_decode($value, false)), $value);
        }
    }

    #[Test]
    public function submissionsAreBoundedInDepthAndSize(): void
    {
        $nested = static fn (int $depth): \stdClass => self::json(str_repeat('{"a":', $depth) . '"x"' . str_repeat('}', $depth));

        self::assertTrue(FormValues::isBounded($nested(FormValues::MAX_DEPTH)));
        self::assertFalse(FormValues::isBounded($nested(FormValues::MAX_DEPTH + 1)));
        self::assertTrue(FormValues::isBounded((object)array_fill_keys(range(1, FormValues::MAX_ENTRIES), 'x')));
        self::assertFalse(FormValues::isBounded((object)array_fill_keys(range(1, FormValues::MAX_ENTRIES + 1), 'x')));
        self::assertFalse(FormValues::isBounded((object)['topics' => array_fill(0, FormValues::MAX_ENTRIES, 'x')]), 'list items count');
        self::assertFalse(FormValues::isBounded((object)['topics' => [(object)array_fill_keys(range(1, FormValues::MAX_ENTRIES), 'x')]]), 'objects in lists count');
        self::assertFalse(FormValues::isBounded((object)['topics' => [$nested(FormValues::MAX_DEPTH)]]), 'objects in lists are levels');
        self::assertFalse(FormValues::isBounded([]), 'a list is no object');
        self::assertFalse(FormValues::isBounded('x'));
    }

    #[Test]
    public function theCanonicalFormSortsObjectsOnly(): void
    {
        $canonical = static fn (string $json): string => json_encode(FormValues::canonical(self::json($json)), JSON_THROW_ON_ERROR);

        self::assertSame($canonical('{"b":"1","a":{"d":"2","c":"3"}}'), $canonical('{"a":{"c":"3","d":"2"},"b":"1"}'));
        self::assertSame('{"t":["b","a"]}', $canonical('{"t":["b","a"]}'), 'list order counts');
        self::assertNotSame($canonical('{"t":{"0":"a"}}'), $canonical('{"t":["a"]}'));
        self::assertNotSame($canonical('{"t":""}'), $canonical('{}'));
        self::assertSame('{"10":"x","9":"y"}', $canonical('{"9":"y","10":"x"}'), 'keys sort as strings');
    }

    #[Test]
    public function valuesByIdentifierBecomeTheirTree(): void
    {
        self::assertSame(
            '{"name":null,"address":{"city":"Dresden","line":{"0":""}}}',
            json_encode(FormValues::tree(['name' => null, 'address.city' => 'Dresden', 'address.line.0' => '']), JSON_THROW_ON_ERROR),
        );
        self::assertSame('{}', json_encode(FormValues::tree([]), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, FieldShape>
     */
    private static function fields(): array
    {
        return [
            'name' => FieldShape::string(),
            'address.city' => FieldShape::string(),
            'address.line.0' => FieldShape::string(),
            'topics' => FieldShape::list(['a', 'b', '01']),
            'contact' => FieldShape::string(['mail', 'phone']),
        ];
    }

    private static function json(string $json): \stdClass
    {
        $values = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $values);

        return $values;
    }
}
