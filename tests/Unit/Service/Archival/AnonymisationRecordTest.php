<?php

/**
 * Tests for AnonymisationRecord: the uuid and properties of the record an anonymisation reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Archival\AnonymisationRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AnonymisationRecord::class)]
final class AnonymisationRecordTest extends TestCase {

	/**
	 * The record keeps the uuid and the properties it was given, unchanged.
	 *
	 * @return void
	 */
	public function testItHoldsTheUuidAndThePayload(): void {
		$payload = ['zaaknummer' => 'ZK-1', 'naam' => 'Fatima El-Amrani'];

		$record = new AnonymisationRecord(objectUuid: 'obj-1', payload: $payload);

		$this->assertSame('obj-1', $record->objectUuid);
		$this->assertSame($payload, $record->payload);
	}//end testItHoldsTheUuidAndThePayload()
}//end class
