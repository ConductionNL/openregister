<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicNameTable names the magic table the name warm-up reads, from the register id and the
 * schema id as the register lists it, and keeps both ids for the name source.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\MagicNameTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\MagicNameTable::class)]
class MagicNameTableTest extends TestCase
{
    public function testTableNameJoinsRegisterAndSchemaIds(): void
    {
        $table = new MagicNameTable(registerId: 4, schemaId: 9);

        $this->assertSame('*PREFIX*openregister_table_4_9', $table->tableName());
        $this->assertSame(4, $table->registerId);
        $this->assertSame(9, $table->schemaId);
    }

    public function testSchemaIdIsKeptAsTheRegisterListsIt(): void
    {
        $table = new MagicNameTable(registerId: 1, schemaId: '12');

        $this->assertSame('*PREFIX*openregister_table_1_12', $table->tableName());
        $this->assertSame('12', $table->schemaId);
        $this->assertSame('1:12', CacheHandler::objectNameSource(register: $table->registerId, schema: $table->schemaId));
    }

    public function testRegisterWithoutIdLeavesTheIdEmptyAndHasNoSource(): void
    {
        $table = new MagicNameTable(registerId: null, schemaId: 2);

        $this->assertSame('*PREFIX*openregister_table__2', $table->tableName());
        $this->assertNull(CacheHandler::objectNameSource(register: $table->registerId, schema: $table->schemaId));
    }
}
