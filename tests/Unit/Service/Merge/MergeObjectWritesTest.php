<?php

/**
 * Unit tests for MergeObjectWrites.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
final class MergeObjectWritesTest extends TestCase {

	private function reporting(): MergeReportingServices {
		return new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapperInterface::class), $this->createMock(LoggerInterface::class));
	}//end reporting()

	public function testFindForWriteReadsByUuidWithRbacAndMultitenancy(): void {
		$entity = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with('u-1', $this->anything(), true, true)->willReturn($entity);
		$this->assertSame($entity, (new MergeObjectWrites($objects, $this->reporting()))->findForWrite('u-1'));
	}//end testFindForWriteReadsByUuidWithRbacAndMultitenancy()

	public function testFindForWriteGivesNullForAnUnknownUuid(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$this->assertNull((new MergeObjectWrites($objects, $this->reporting()))->findForWrite('nope'));
	}//end testFindForWriteGivesNullForAnUnknownUuid()

	public function testSaveInPlaceSavesUnderTheObjectsOwnUuid(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			$this->identicalTo($entity),
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'u-1')
		)->willReturn($entity);
		$this->assertSame($entity, (new MergeObjectWrites($objects, $this->reporting()))->saveInPlace($entity));
	}//end testSaveInPlaceSavesUnderTheObjectsOwnUuid()
}//end class
