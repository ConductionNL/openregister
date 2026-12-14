<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SchemaObjectTally::tableName directly: the magic table of a register and
 * schema pair, and an empty result to start from.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\SchemaObjectTally;
use PHPUnit\Framework\TestCase;

class SchemaObjectTallyTest extends TestCase
{
    public function testTableNameJoinsRegisterAndSchema(): void
    {
        $tally = new SchemaObjectTally(registerId: 6);

        $this->assertSame('openregister_table_6_12', $tally->tableName(12));
        $this->assertSame('openregister_table_6_12', $tally->tableName('12'));
        $this->assertSame([], $tally->result);
    }
}
