<?php

/**
 * Direct tests for ObjectHistoryForReaders::readEvents and AuditTrailCollaborators::actingAgentAttribution.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Audit\ActingAgentAttribution;
use OCA\OpenRegister\Service\Audit\ActingAgentContext;
use OCA\OpenRegister\Service\Audit\AuditTrailCollaborators;
use OCA\OpenRegister\Service\Audit\HistoryEntryRedactor;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose;
use OCA\OpenRegister\Service\Audit\ObjectHistoryServices;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
final class AuditReaderAndAgentAttributionDirectTest extends TestCase {

	/**
	 * The history reader hands out the read-event visibility it was built with, so the controller asks the same one.
	 *
	 * @return void
	 */
	public function testReadEventsIsTheVisibilityTheReaderWasBuiltWith(): void {
		$readEvents = $this->createMock(ReadEventVisibility::class);

		$history = new ObjectHistoryForReaders(
			access: $this->createMock(ObjectReadAccessInterface::class),
			services: new ObjectHistoryServices(
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				redactor: $this->createMock(HistoryEntryRedactor::class),
				purpose: new ObjectHistoryPurpose(registerMapper: $this->createMock(RegisterMapperInterface::class), purposeGuard: $this->createMock(PurposeGuard::class))
			),
			readEvents: $readEvents
		);

		$this->assertSame($readEvents, $history->readEvents());
	}//end testReadEventsIsTheVisibilityTheReaderWasBuiltWith()

	/**
	 * The builder returns a fresh attribution that stamps the acting agent into the row's summary, keeping what is there.
	 *
	 * @return void
	 */
	public function testActingAgentAttributionStampsTheAgentInsideAFrame(): void {
		$attribution = AuditTrailCollaborators::actingAgentAttribution();
		$this->assertInstanceOf(ActingAgentAttribution::class, $attribution);
		$this->assertNotSame($attribution, AuditTrailCollaborators::actingAgentAttribution());

		$row = new AuditTrail();
		$row->setResultSummary(['purpose' => 'toezicht']);
		(new ActingAgentContext())->run('agent-7', static function () use ($attribution, $row): void {
			$attribution->apply(auditTrail: $row);
		});

		$this->assertSame(['purpose' => 'toezicht', 'agentId' => 'agent-7'], $row->getResultSummary());
	}//end testActingAgentAttributionStampsTheAgentInsideAFrame()

	/**
	 * Outside an agent frame the attribution leaves the row alone.
	 *
	 * @return void
	 */
	public function testActingAgentAttributionLeavesARowAloneOutsideAFrame(): void {
		$row = new AuditTrail();
		$row->setResultSummary(['purpose' => 'toezicht']);

		AuditTrailCollaborators::actingAgentAttribution()->apply(auditTrail: $row);

		$this->assertSame(['purpose' => 'toezicht'], $row->getResultSummary());
	}//end testActingAgentAttributionLeavesARowAloneOutsideAFrame()
}//end class
