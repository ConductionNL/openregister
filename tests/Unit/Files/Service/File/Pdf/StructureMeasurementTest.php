<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of StructureMeasurement: whether tag-structure preservation was
 * requested (explicit option, else only for tagged input) and the attested
 * outcome with its loss reason after a redaction pass.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
final class StructureMeasurementTest extends TestCase {

	public function testRequestedFollowsTheOptionElseTheInput(): void {
		$this->assertTrue((new StructureMeasurement(null, 3, 3, true))->requested());
		$this->assertFalse((new StructureMeasurement(null, 0, 0, true))->requested());
		$this->assertFalse((new StructureMeasurement(false, 3, 3, true))->requested());
		$this->assertTrue((new StructureMeasurement(true, 0, 0, true))->requested());
	}//end testRequestedFollowsTheOptionElseTheInput()

	public function testOptedOutIsNotRequestedAndNotPreserved(): void {
		$result = (new StructureMeasurement(false, 3, 3, true))->attest(0);

		$this->assertFalse($result->requested);
		$this->assertFalse($result->preserved);
		$this->assertSame([], $result->lossReasons);
		$this->assertSame(3, $result->tagCountBefore);
	}//end testOptedOutIsNotRequestedAndNotPreserved()

	public function testUntaggedInputCannotBePreserved(): void {
		$implicit = (new StructureMeasurement(null, 0, 0, true))->attest(0);
		$asked    = (new StructureMeasurement(true, 0, 0, true))->attest(0);

		$this->assertFalse($implicit->requested);
		$this->assertTrue($asked->requested);
		$this->assertFalse($asked->preserved);
		$this->assertSame([StructurePreservation::LOSS_REASON_INPUT_NOT_TAGGED], $asked->lossReasons);
		$this->assertSame([StructurePreservation::LOSS_REASON_INPUT_NOT_TAGGED], $implicit->lossReasons);
	}//end testUntaggedInputCannotBePreserved()

	public function testIntactStructureWithoutRewrittenStreamsIsPreserved(): void {
		$result = (new StructureMeasurement(null, 5, 5, true))->attest(0);

		$this->assertTrue($result->requested);
		$this->assertTrue($result->preserved);
		$this->assertSame([], $result->lossReasons);
		$this->assertSame(5, $result->tagCountAfter);
	}//end testIntactStructureWithoutRewrittenStreamsIsPreserved()

	public function testLossReasons(): void {
		$this->assertSame(
			[StructurePreservation::LOSS_REASON_STRUCTTREEROOT_DROPPED],
			(new StructureMeasurement(true, 5, 4, true))->attest(0)->lossReasons
		);
		$this->assertSame(
			[StructurePreservation::LOSS_REASON_STRUCTTREEROOT_DROPPED],
			(new StructureMeasurement(true, 5, 5, false))->attest(2)->lossReasons
		);
		$modified = (new StructureMeasurement(true, 5, 5, true))->attest(1);
		$this->assertSame([StructurePreservation::LOSS_REASON_MARKED_CONTENT_BROKEN], $modified->lossReasons);
		$this->assertFalse($modified->preserved);
	}//end testLossReasons()
}//end class
