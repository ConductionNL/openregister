<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowImportRequest;
use PHPUnit\Framework\TestCase;

/**
 * FlowImportRequest: the stamp of a newly imported flow and the force flag.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class FlowImportRequestTest extends TestCase {

	public function testANewFlowCarriesTheUuidOwnerOrganisationAndCreationTime(): void {
		$before = new DateTime();
		$flow = FlowImportRequest::import(owner: 'noor', organisation: 'org-zuiddrecht')->newFlow(uuid: 'f-1');

		self::assertSame('f-1', $flow->getUuid());
		self::assertSame('noor', $flow->getOwner());
		self::assertSame('org-zuiddrecht', $flow->getOrganisation());
		self::assertInstanceOf(DateTime::class, $flow->getCreated());
		self::assertGreaterThanOrEqual($before->getTimestamp(), $flow->getCreated()->getTimestamp());
		self::assertNull($flow->getId(), 'the flow is not stored yet');
	}//end testANewFlowCarriesTheUuidOwnerOrganisationAndCreationTime()

	public function testAnImportWithoutOwnerLeavesTheStampEmpty(): void {
		$flow = FlowImportRequest::reimport(owner: null, organisation: null)->newFlow(uuid: 'f-2');

		self::assertNull($flow->getOwner());
		self::assertNull($flow->getOrganisation());
	}//end testAnImportWithoutOwnerLeavesTheStampEmpty()

	public function testOnlyAReimportIsForced(): void {
		self::assertFalse(FlowImportRequest::import(owner: 'noor', organisation: null)->force);
		self::assertTrue(FlowImportRequest::reimport(owner: 'noor', organisation: null)->force);
	}//end testOnlyAReimportIsForced()
}//end class
