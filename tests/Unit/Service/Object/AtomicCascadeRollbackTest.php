<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A cascade delete that fails part-way is rolled back whole: the transaction is
 * rolled back, never committed, the error reaches the caller and is logged
 * with the uuid and the message.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class AtomicCascadeRollbackTest extends TestCase
{
    private function integrity(IDBConnection $db): DeletionIntegrity
    {
        return new DeletionIntegrity($this->createMock(ReferentialIntegrityService::class), $db);
    }

    public function testFailingCascadeIsRolledBackAndRethrown(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('rollBack');
        $db->expects($this->never())->method('commit');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('order 4 failed');
        $this->integrity($db)->atomically(function (): bool {
            throw new Exception('order 4 failed');
        });
    }

    public function testWorkThatReturnsFalseIsRolledBack(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('rollBack');
        $db->expects($this->never())->method('commit');

        $this->assertFalse($this->integrity($db)->atomically(fn (): bool => false));
    }

    public function testSuccessfulCascadeIsCommitted(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('commit');
        $db->expects($this->never())->method('rollBack');

        $this->assertTrue($this->integrity($db)->atomically(fn (): bool => true));
    }
}
