<?php

/**
 * Unit tests for MergeRefusalAudit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeRefusalAudit;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeRefusalAudit
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 */
final class MergeRefusalAuditTest extends TestCase {

	private function reporting(?LoggerInterface $logger = null, ?AuditTrailMapperInterface $audit = null, ?IEventDispatcher $dispatcher = null): MergeReportingServices {
		return new MergeReportingServices($dispatcher ?? $this->createMock(IEventDispatcher::class), $audit ?? $this->createMock(AuditTrailMapperInterface::class), $logger ?? $this->createMock(LoggerInterface::class));
	}//end reporting()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	public function testBothObjectsGetARefusalEvent(): void {
		$events = [];
		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->expects($this->exactly(2))->method('recordObjectEvent')->willReturnCallback(function (ObjectAuditEvent $event) use (&$events) {
			$events[] = $event;
			return null;
		});
		$pair = new MergePair($this->entity('a', []), $this->entity('b', []), null, []);
		(new MergeRefusalAudit($this->reporting(null, $audit)))->auditAttemptedMerge($pair, ['secret']);
		$this->assertCount(2, $events);
		$this->assertSame(MergeRefusalAudit::ACTION, 'merge.refused');
	}//end testBothObjectsGetARefusalEvent()

	public function testAFailingAuditWriteIsLoggedPerObjectAndNotThrown(): void {
		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->method('recordObjectEvent')->willThrowException(new RuntimeException('audit down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with('[MergeService] attempted-merge audit failed: audit down');
		$pair = new MergePair($this->entity('a', []), $this->entity('b', []), null, []);
		(new MergeRefusalAudit($this->reporting($logger, $audit)))->auditAttemptedMerge($pair, ['secret']);
	}//end testAFailingAuditWriteIsLoggedPerObjectAndNotThrown()
}//end class
