<?php

/**
 * ExportValues reads a list from an import source and turns a value into a reference string.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Service\UserMigration\ExportValues;
use OCP\UserMigration\IImportSource;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The trait is exercised through a class that exposes its two private static helpers.
 */
#[CoversNothing]
class ExportValuesTest extends TestCase
{
    /**
     * An import source holding the given files.
     *
     * @param array<string, string> $files File contents by path.
     *
     * @return IImportSource
     */
    private function source(array $files): IImportSource
    {
        $source = $this->createMock(originalClassName: IImportSource::class);
        $source->method('pathExists')->willReturnCallback(static fn (string $path): bool => isset($files[$path]));
        $source->method('getFileContents')->willReturnCallback(static fn (string $path): string => $files[$path]);

        return $source;
    }//end source()

    /**
     * The trait's helpers, reachable from the test.
     *
     * @return object
     */
    private function helpers(): object
    {
        return new class {
            use ExportValues;

            /**
             * Reads the list at the path.
             *
             * @param IImportSource $source The source.
             * @param string        $path   The file.
             *
             * @return array
             */
            public function list(IImportSource $source, string $path): array
            {
                return self::listIn(source: $source, path: $path);
            }

            /**
             * Turns the value into a reference.
             *
             * @param mixed $value The value.
             *
             * @return string
             */
            public function ref(mixed $value): string
            {
                return self::reference(value: $value);
            }
        };
    }//end helpers()

    /**
     * A missing file is an empty list.
     *
     * @return void
     */
    public function testAMissingFileIsAnEmptyList(): void
    {
        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $this->source(files: []), path: 'a.json'));
    }//end testAMissingFileIsAnEmptyList()

    /**
     * Content that is not a JSON array is an empty list.
     *
     * @return void
     */
    public function testContentThatIsNotAnArrayIsAnEmptyList(): void
    {
        $source = $this->source(files: ['a.json' => 'not json', 'b.json' => '"text"']);

        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $source, path: 'a.json'));
        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $source, path: 'b.json'));
    }//end testContentThatIsNotAnArrayIsAnEmptyList()

    /**
     * Only the array entries are kept, and they are reindexed.
     *
     * @return void
     */
    public function testOnlyArrayEntriesAreKeptAndReindexed(): void
    {
        $source = $this->source(files: ['a.json' => '[{"id":1}, "skip", 3, {"id":2}]']);

        $this->assertSame(
            expected: [['id' => 1], ['id' => 2]],
            actual: $this->helpers()->list(source: $source, path: 'a.json')
        );
    }//end testOnlyArrayEntriesAreKeptAndReindexed()

    /**
     * Scalars become strings and anything else becomes an empty reference.
     *
     * @return void
     */
    public function testReferenceIsTheScalarAsAStringOrEmpty(): void
    {
        $this->assertSame(expected: '12', actual: $this->helpers()->ref(value: 12));
        $this->assertSame(expected: 'abc', actual: $this->helpers()->ref(value: 'abc'));
        $this->assertSame(expected: '', actual: $this->helpers()->ref(value: ['x']));
        $this->assertSame(expected: '', actual: $this->helpers()->ref(value: null));
    }//end testReferenceIsTheScalarAsAStringOrEmpty()

    /**
     * A file only at another path is no list, and so are a number and empty content.
     *
     * @return void
     */
    public function testAFileElsewhereANumberAndEmptyContentAreEmptyLists(): void
    {
        $source = $this->source(files: ['other.json' => '[{"id":1}]', 'n.json' => '7', 'e.json' => '']);

        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $source, path: 'a.json'));
        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $source, path: 'n.json'));
        $this->assertSame(expected: [], actual: $this->helpers()->list(source: $source, path: 'e.json'));
    }//end testAFileElsewhereANumberAndEmptyContentAreEmptyLists()

    /**
     * A keyed object is read as its values, with the keys dropped.
     *
     * @return void
     */
    public function testAKeyedObjectIsReadAsItsValues(): void
    {
        $source = $this->source(files: ['a.json' => '{"x":{"id":1},"y":{"id":2}}']);

        $this->assertSame(
            expected: [['id' => 1], ['id' => 2]],
            actual: $this->helpers()->list(source: $source, path: 'a.json')
        );
    }//end testAKeyedObjectIsReadAsItsValues()

    /**
     * Floats and booleans are scalars too; an object is no reference.
     *
     * @return void
     */
    public function testFloatsAndBooleansAreReferencesAndAnObjectIsNot(): void
    {
        $this->assertSame(expected: '1.5', actual: $this->helpers()->ref(value: 1.5));
        $this->assertSame(expected: '1', actual: $this->helpers()->ref(value: true));
        $this->assertSame(expected: '', actual: $this->helpers()->ref(value: false));
        $this->assertSame(expected: '', actual: $this->helpers()->ref(value: new \stdClass()));
    }//end testFloatsAndBooleansAreReferencesAndAnObjectIsNot()
}//end class
