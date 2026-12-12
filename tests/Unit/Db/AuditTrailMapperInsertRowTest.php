<?php

/**
 * insertRow stores a caller-built row through insert(), the one single-row path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditEventsInterface;
use PHPUnit\Framework\TestCase;

final class AuditTrailMapperInsertRowTest extends TestCase {

	public function testTheMapperIsTheAuditEventsPort(): void {
		$this->assertTrue(is_subclass_of(AuditTrailMapper::class, AuditEventsInterface::class));
	}//end testTheMapperIsTheAuditEventsPort()

	public function testInsertRowGoesThroughInsertOnceAndHandsBackTheStoredRow(): void {
		$row    = new AuditTrail();
		$mapper = $this->getMockBuilder(AuditTrailMapper::class)->disableOriginalConstructor()->onlyMethods(['insert'])->getMock();
		$mapper->expects($this->once())->method('insert')->with($this->identicalTo($row))->willReturnCallback(
			static function (AuditTrail $stored): AuditTrail {
				$stored->setId(42);

				return $stored;
			}
		);

		$stored = $mapper->insertRow($row);

		$this->assertSame($row, $stored);
		$this->assertSame(42, $stored->getId());
	}//end testInsertRowGoesThroughInsertOnceAndHandsBackTheStoredRow()

	public function testAnInsertFailureIsNotSwallowed(): void {
		$mapper = $this->getMockBuilder(AuditTrailMapper::class)->disableOriginalConstructor()->onlyMethods(['insert'])->getMock();
		$mapper->method('insert')->willThrowException(new \RuntimeException('database down'));

		$this->expectException(\RuntimeException::class);
		$mapper->insertRow(new AuditTrail());
	}//end testAnInsertFailureIsNotSwallowed()
}//end class
