<?php

/**
 * Unit tests for MergeReadabilityGuard.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReadabilityGuard;
use OCA\OpenRegister\Service\Merge\MergeRefusalAudit;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeUnreadableProperties;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeReadabilityGuard
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions
 * @uses   \OCA\OpenRegister\Exception\MergeNotFullyReadableException
 * @uses   \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeRefusalAudit
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeUnreadableProperties
 * @uses   \OCA\OpenRegister\Service\PropertyAccessRequest
 * @uses   \OCA\OpenRegister\Service\SchemaProperty
 * @uses   \OCA\OpenRegister\Service\WriteCause
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 */
final class MergeReadabilityGuardTest extends TestCase {

	private function reporting(?LoggerInterface $logger = null, ?AuditTrailMapperInterface $audit = null, ?IEventDispatcher $dispatcher = null): MergeReportingServices {
		return new MergeReportingServices($dispatcher ?? $this->createMock(IEventDispatcher::class), $audit ?? $this->createMock(AuditTrailMapperInterface::class), $logger ?? $this->createMock(LoggerInterface::class));
	}//end reporting()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	private function guard(array $unreadable, ?AuditTrailMapperInterface $audit = null): MergeReadabilityGuard {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(fn (string $id) => $this->entity($id, ['secret' => 's', 'open' => 'o']));
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturnCallback(static fn ($property): bool => in_array($property->name, $unreadable, true) === false);
		$reporting = $this->reporting(null, $audit);
		return new MergeReadabilityGuard(
			new MergeUnreadableProperties(new MergeObjectWrites($objects, $reporting), $rbac),
			new MergeRefusalAudit($reporting)
		);
	}//end guard()

	private function schema(bool $restricted): Schema {
		$schema = new Schema();
		$schema->setProperties(['secret' => $restricted ? ['authorization' => ['read' => ['admin']]] : ['type' => 'string'], 'open' => ['type' => 'string']]);
		return $schema;
	}//end schema()

	public function testASchemaWithoutRestrictedPropertiesIsNeverChecked(): void {
		$pair = new MergePair($this->entity('a', []), $this->entity('b', []), $this->schema(false), []);
		$this->guard(['secret'])->guardFullyReadable($pair);
		$this->assertNull((new MergePair($this->entity('a', []), $this->entity('b', []), null, []))->schema);
		$this->guard(['secret'])->guardFullyReadable(new MergePair($this->entity('a', []), $this->entity('b', []), null, []));
	}//end testASchemaWithoutRestrictedPropertiesIsNeverChecked()

	public function testAPairWhereEverythingIsReadablePasses(): void {
		$pair = new MergePair($this->entity('a', []), $this->entity('b', []), $this->schema(true), []);
		$this->guard([])->guardFullyReadable($pair);
		$this->addToAssertionCount(1);
	}//end testAPairWhereEverythingIsReadablePasses()

	public function testAnUnreadablePropertyRefusesTheMergeNamesItOnceAndAudits(): void {
		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->expects($this->exactly(2))->method('recordObjectEvent');
		$pair = new MergePair($this->entity('a', []), $this->entity('b', []), $this->schema(true), []);
		try {
			$this->guard(['secret'], $audit)->guardFullyReadable($pair);
			$this->fail('expected a refusal');
		} catch (MergeNotFullyReadableException $e) {
			$this->assertSame('This merge touches properties you may not read: secret.', $e->getMessage());
		}
	}//end testAnUnreadablePropertyRefusesTheMergeNamesItOnceAndAudits()
}//end class
