<?php

/**
 * Unit tests for MergeUnreadableProperties.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeUnreadableProperties;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeUnreadableProperties
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\PropertyAccessRequest
 * @uses   \OCA\OpenRegister\Service\SchemaProperty
 * @uses   \OCA\OpenRegister\Service\WriteCause
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 */
final class MergeUnreadablePropertiesTest extends TestCase {

	private function reporting(?LoggerInterface $logger = null, ?AuditTrailMapperInterface $audit = null, ?IEventDispatcher $dispatcher = null): MergeReportingServices {
		return new MergeReportingServices($dispatcher ?? $this->createMock(IEventDispatcher::class), $audit ?? $this->createMock(AuditTrailMapperInterface::class), $logger ?? $this->createMock(LoggerInterface::class));
	}//end reporting()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	public function testPropertiesTheCallerMayNotReadAreNamedAndListKeysSkipped(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity('a', ['first', 'secret' => 's', 'open' => 'o']));
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturnCallback(static fn ($property): bool => $property->name !== 'secret');
		$unreadable = new MergeUnreadableProperties(new MergeObjectWrites($objects, $this->reporting()), $rbac);
		$this->assertSame(['secret'], $unreadable->unreadablePropertiesOf($this->entity('a', []), new Schema()));
	}//end testPropertiesTheCallerMayNotReadAreNamedAndListKeysSkipped()

	public function testAMissingObjectHasNoUnreadableProperties(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->expects($this->never())->method('canReadProperty');
		$unreadable = new MergeUnreadableProperties(new MergeObjectWrites($objects, $this->reporting()), $rbac);
		$this->assertSame([], $unreadable->unreadablePropertiesOf($this->entity('a', ['x' => 1]), new Schema()));
	}//end testAMissingObjectHasNoUnreadableProperties()

	public function testAFailingReadIsLoggedAndTreatedAsNothingRead(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MergeService] unrendered read failed: db down');
		$unreadable = new MergeUnreadableProperties(new MergeObjectWrites($objects, $this->reporting($logger)), $this->createMock(PropertyRbacHandler::class));
		$this->assertSame([], $unreadable->unreadablePropertiesOf($this->entity('a', ['x' => 1]), new Schema()));
	}//end testAFailingReadIsLoggedAndTreatedAsNothingRead()
}//end class
