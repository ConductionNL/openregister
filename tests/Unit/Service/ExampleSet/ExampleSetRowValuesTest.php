<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The row helpers an example set reads its stored rows with: a row as a plain
 * array, its id from @self or the row itself, a where-filter that compares
 * scalars by their text, and one row per id.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use JsonSerializable;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class ExampleSetRowValuesTest extends TestCase
{
    /** @var ExampleSetRowValues The helpers under test. */
    private ExampleSetRowValues $values;

    protected function setUp(): void
    {
        $this->values = new ExampleSetRowValues();
    }

    public function testPlainReadsAnArrayOrASerialisableObjectAndNothingElse(): void
    {
        $entity = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['id' => 'e-1'];
            }
        };

        self::assertSame(['a' => 1], $this->values->plain(['a' => 1]));
        self::assertSame(['id' => 'e-1'], $this->values->plain($entity));
        self::assertNull($this->values->plain(new stdClass()));
        self::assertNull($this->values->plain('row'));
        self::assertNull($this->values->plain(null));
    }

    public static function ids(): array
    {
        return [
            '@self id first'           => [['@self' => ['id' => 'a', 'uuid' => 'b'], 'id' => 'c'], 'a'],
            'then @self uuid'          => [['@self' => ['uuid' => 'b'], 'id' => 'c', 'uuid' => 'd'], 'b'],
            'then the row id'          => [['@self' => ['id' => ''], 'id' => 'c', 'uuid' => 'd'], 'c'],
            'then the row uuid'        => [['id' => 7, 'uuid' => 'd'], 'd'],
            'a non-array @self is skipped' => [['@self' => 'x', 'uuid' => 'd'], 'd'],
            'none is empty'            => [['name' => 'n'], ''],
        ];
    }

    #[DataProvider('ids')]
    public function testTheRowIdIsReadFromTheRow(array $row, string $id): void
    {
        self::assertSame($id, $this->values->idOf($row));
    }

    public function testRowMatchesComparesEveryFieldAndScalarsByTheirText(): void
    {
        $row = ['status' => 'open', 'year' => 2026, 'tags' => ['a'], 'flag' => null];

        self::assertTrue($this->values->rowMatches($row, []), 'no condition matches every row');
        self::assertTrue($this->values->rowMatches($row, ['status' => 'open', 'year' => '2026']));
        self::assertTrue($this->values->rowMatches($row, ['tags' => ['a']]));
        self::assertTrue($this->values->rowMatches($row, ['missing' => null]));
        self::assertFalse($this->values->rowMatches($row, ['status' => 'open', 'year' => 2025]));
        self::assertFalse($this->values->rowMatches($row, ['tags' => 'a']), 'an array is not its text');
        self::assertFalse($this->values->rowMatches($row, ['flag' => '']), 'null is not the empty string');
    }

    public function testOnePerIdKeepsTheLastRowOfAnIdAndEveryRowWithoutOne(): void
    {
        $rows = [
            ['id' => 'a', 'v' => 1],
            ['name' => 'no id'],
            ['id' => 'a', 'v' => 2],
            ['name' => 'no id either'],
            ['id' => 'b', 'v' => 3],
        ];

        self::assertSame(
            [['id' => 'a', 'v' => 2], ['name' => 'no id'], ['name' => 'no id either'], ['id' => 'b', 'v' => 3]],
            $this->values->onePerId($rows)
        );
    }
}
