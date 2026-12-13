<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\FieldShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FieldShapeTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{FieldShape, string, bool}>
     */
    public static function uploads(): iterable
    {
        $one = FieldShape::upload(['held'], false, false);
        $several = FieldShape::upload(['a', 'b'], true, false);
        $removable = FieldShape::upload(['a', 'b'], true, true);

        yield 'no file' => [FieldShape::upload([], false, false), '[]', true];
        yield 'a new file' => [FieldShape::upload([], false, false), '[{"part":"file"}]', true];
        yield 'the file it holds' => [$one, '[{"id":"held"}]', true];
        yield 'a new file instead of the one it holds' => [$one, '[{"part":"file"}]', true];
        yield 'no file instead of the one it holds' => [$one, '[]', false];
        yield 'two files for a field of one' => [FieldShape::upload([], false, false), '[{"part":"a"},{"part":"b"}]', false];
        yield 'a file it does not hold' => [$one, '[{"id":"other"}]', false];
        yield 'a file and a part in one' => [$one, '[{"id":"held","part":"file"}]', false];
        yield 'an empty part' => [$one, '[{"part":""}]', false];
        yield 'a part twice' => [$several, '[{"id":"a"},{"id":"b"},{"part":"x"},{"part":"x"}]', false];
        yield 'a file twice' => [$several, '[{"id":"a"},{"id":"a"},{"id":"b"}]', false];
        yield 'a file as a string' => [$one, '["held"]', false];
        yield 'an object' => [$one, '{"id":"held"}', false];
        yield 'several files kept and added' => [$several, '[{"id":"a"},{"id":"b"},{"part":"x"}]', true];
        yield 'a file removed from a field without removal' => [$several, '[{"id":"a"},{"part":"x"}]', false];
        yield 'a file removed from a field with removal' => [$removable, '[{"id":"b"}]', true];
    }

    #[Test]
    #[DataProvider('uploads')]
    public function anUploadFieldTakesTheFilesItMayHold(FieldShape $shape, string $json, bool $accepted): void
    {
        self::assertSame($accepted, $shape->accepts(json_decode($json, false, 512, JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function anUploadFieldLeftOutKeepsItsFiles(): void
    {
        self::assertSame([['id' => 'a'], ['id' => 'b']], FieldShape::upload(['a', 'b'], true, true)->leftOut());
        self::assertNull(FieldShape::upload([], true, true)->leftOut());
        self::assertSame([['id' => 'a'], ['part' => 'x']], FieldShape::upload(['a'], true, false)->argument(json_decode('[{"id":"a"},{"part":"x"}]', false, 512, JSON_THROW_ON_ERROR)));
    }
}
