<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DeletableRow;
use PHPUnit\Framework\TestCase;

/**
 * The row a delete check is asked about carries the row and its table unchanged.
 *
 * @covers \OCA\OpenRegister\Service\Object\DeletableRow
 */
final class DeletableRowTest extends TestCase
{
    public function testItCarriesTheRowAndItsTable(): void
    {
        $row   = new ObjectEntity();
        $table = new RegisterSchema(register: new Register(), schema: new Schema());

        $target = new DeletableRow(row: $row, table: $table);

        $this->assertSame($row, $target->row);
        $this->assertSame($table, $target->table);
    }
}
