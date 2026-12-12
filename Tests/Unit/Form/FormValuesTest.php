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
