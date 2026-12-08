<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ExtendedByReads directly, on the migrated schemas table in SQLite: which
 * schemas name a given schema in allOf/oneOf/anyOf (by id, uuid or slug), and
 * the reverse map from every extended schema id to the uuids extending it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\TestCase;

class ExtendedByReadsTest extends TestCase
{
    private const TABLE = 'openregister_schemas';

    /** @var MigratedSqliteDatabase The migrated schemas table. */
    private MigratedSqliteDatabase $database;

    protected function setUp(): void
    {
        $this->database = new MigratedSqliteDatabase($this, [self::TABLE]);
        $rows = [
            ['id' => 1, 'uuid' => 'u-base', 'slug' => 'base'],
            ['id' => 2, 'uuid' => 'u-person', 'slug' => 'person', 'all_of' => '["base"]'],
            ['id' => 3, 'uuid' => 'u-staff', 'slug' => 'staff', 'all_of' => '["u-person"]', 'any_of' => '[{"$ref":"#/components/schemas/base"}]'],
            ['id' => 4, 'uuid' => 'u-either', 'slug' => 'either', 'one_of' => '["1", "2", "missing"]'],
            ['id' => 5, 'uuid' => 'u-plain', 'slug' => 'plain'],
            ['id' => 6, 'uuid' => 'u-odd', 'slug' => 'odd', 'any_of' => 'not json'],
            ['id' => 7, 'uuid' => 'u-twice', 'slug' => 'twice', 'all_of' => '["base"]', 'one_of' => '["1"]'],
            ['id' => 8, 'uuid' => 'u-inline', 'slug' => 'inline', 'all_of' => '[{"properties": {"kind": {"default": "base"}}}]'],
            ['id' => 9, 'uuid' => 'u-numbered', 'slug' => 'numbered', 'all_of' => '[2]'],
        ];
        foreach ($rows as $row) {
            $this->database->insert(self::TABLE, $row);
        }
    }

    private function reads(): ExtendedByReads
    {
        return new ExtendedByReads($this->database->idbConnection(), self::TABLE);
    }

    public function testReferencingFindsSchemasNamingAnyIdentifierInAnyComposition(): void
    {
        $found = $this->reads()->referencing(['base', 'u-base', '1']);
        sort($found);

        // Schema u-staff names base only through a $ref path; u-inline only carries "base" as a default value.
        $this->assertSame(['u-either', 'u-person', 'u-staff', 'u-twice'], $found);
    }

    public function testReferencingReadsEntriesAsReverseMapDoes(): void
    {
        $this->assertSame(['u-staff', 'u-either', 'u-numbered'], $this->reads()->referencing(['person', 'u-person', '2']));
        $this->assertSame([], $this->reads()->referencing(['kind']));
        $this->assertSame([], $this->reads()->referencing(['schemas']), 'only the last $ref segment names a parent');
    }

    public function testReferencingMatchesWholeQuotedIdentifiersOnly(): void
    {
        $this->assertSame([], $this->reads()->referencing(['bas']));
        $this->assertSame(['u-staff'], $this->reads()->referencing(['u-person']));
    }

    public function testReferencingWithoutUsableIdentifiersReadsNothing(): void
    {
        $this->assertSame([], $this->reads()->referencing([]));
        $this->assertSame([], $this->reads()->referencing([null, '']));
    }

    public function testReverseMapResolvesSlugUuidIdAndRefToIds(): void
    {
        $map = $this->reads()->reverseMap();
        ksort($map);

        $this->assertSame(
            [
                1 => ['u-person', 'u-staff', 'u-either', 'u-twice'],
                2 => ['u-staff', 'u-either', 'u-numbered'],
            ],
            $map
        );
    }
}
