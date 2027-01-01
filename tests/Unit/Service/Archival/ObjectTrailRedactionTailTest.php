<?php

/**
 * Tail tests for ObjectTrailRedaction: an object without a uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ObjectTrailRedaction;
use OCA\OpenRegister\Service\Archival\TrailRedactionRequest;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An object with no uuid has no trail to read or rewrite.
 */
#[CoversClass(ObjectTrailRedaction::class)]
#[UsesClass(ObjectEntity::class)]
#[CoversClass(TrailRedactionRequest::class)]
final class ObjectTrailRedactionTailTest extends TestCase {

	/**
	 * No uuid: the store and the chain are never touched.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAUuidReadsNoTrail(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->expects($this->never())->method($this->anything());
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->never())->method($this->anything());

		(new ObjectTrailRedaction($store, $chain, $this->createMock(LoggerInterface::class)))->redactTrail(new ObjectEntity(), new TrailRedactionRequest(profile: 'profile'));

	}//end testAnObjectWithoutAUuidReadsNoTrail()
}//end class
