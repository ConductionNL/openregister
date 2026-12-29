<?php

/**
 * CopyObject edge tests: degenerate `used` rows, lookups and checks that
 * throw, a save refused as not authorised, and a copy without a numeric
 * register or schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\CopyObject;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge tests for CopyObject.
 *
 * @covers \OCA\OpenRegister\Service\Object\CopyObject
 * @uses   \OCA\OpenRegister\Service\Object\ObjectCopyIncoming
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\ObjectRelation
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\HydrationKey
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SaveActor
 * @uses   \OCA\OpenRegister\Exception\NotAuthorizedException
 * @uses   \OCA\OpenRegister\Contract\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Contract\SaveActor
 * @uses   \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Service\Object\ObjectCopyLinks
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
class CopyObjectEdgeTest extends TestCase {

	private function entity(string $uuid, array $data = [], ?string $register = '1', ?string $schema = '10'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister($register);
		$entity->setSchema($schema);
		$entity->setOwner('anna');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * @param PermissionHandlerInterface|null    $permissions The permission handler (default: may update).
	 * @param LoggerInterface|null               $logger      The logger.
	 * @param ObjectRelationMapperInterface|null $relations   The relation mapper.
	 */
	private function service(?PermissionHandlerInterface $permissions = null, ?LoggerInterface $logger = null, ?ObjectRelationMapperInterface $relations = null): CopyObject {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		return new CopyObject(
			($relations ?? $this->createMock(ObjectRelationMapperInterface::class)),
			($permissions ?? $this->createMock(PermissionHandlerInterface::class)),
			$schemas,
			($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end service()

	/**
	 * @param list<mixed> $usedBy What `used` answers.
	 */
	private function objects(array $usedBy): ObjectOperationsInterface&\PHPUnit\Framework\MockObject\MockObject {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObjectUsedBy')->willReturn(['results' => $usedBy]);
		return $objects;
	}//end objects()

	public function testLinksIncomingSkipsMalformedSelfAndNamelessReferrers(): void {
		$objects = $this->objects(['not-an-array', ['applications' => ['src']], ['applications' => ['src'], '@self' => ['id' => 'src']]]);
		$objects->expects($this->never())->method('find');
		$objects->expects($this->never())->method('saveObject');

		$links = $this->service()->links(pair: new ObjectCopyLinks($this->entity('src'), $this->entity('copy'), $objects), include: ['incoming']);

		$this->assertSame(['relationRows' => [], 'incoming' => []], $links);
	}//end testLinksIncomingSkipsMalformedSelfAndNamelessReferrers()

	public function testAReferrerWhoseLookupThrowsIsUnreadable(): void {
		$objects = $this->objects([['applications' => ['src'], 'id' => 'suite']]);
		$objects->method('find')->willThrowException(new RuntimeException('db'));
		$objects->expects($this->never())->method('saveObject');

		$outcomes = $this->service()->incoming(pair: new ObjectCopyLinks($this->entity('src'), $this->entity('copy'), $objects));

		$this->assertSame([['id' => 'suite', 'title' => 'suite', 'outcome' => 'skipped', 'reason' => 'You may not read this object.']], $outcomes);
	}//end testAReferrerWhoseLookupThrowsIsUnreadable()

	public function testASaveRefusedAsNotAuthorisedIsMayNotUpdate(): void {
		$objects = $this->objects([['applications' => ['src'], '@self' => ['id' => 'suite']]]);
		$objects->method('find')->willReturn($this->entity('suite', ['applications' => ['src', 'copy']]));
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				// The copy is already present, so it is not added twice.
				$this->assertSame(['src', 'copy'], $object['applications']);
				throw new NotAuthorizedException('no');
			}
		);

		$outcomes = $this->service()->incoming(pair: new ObjectCopyLinks($this->entity('src'), $this->entity('copy'), $objects));

		$this->assertSame('You may not update this object.', $outcomes[0]['reason']);
	}//end testASaveRefusedAsNotAuthorisedIsMayNotUpdate()

	public function testAPermissionCheckThatCannotRunFailsClosedWithAWarning(): void {
		$objects = $this->objects([['applications' => ['src'], '@self' => ['id' => 'suite']]]);
		$objects->method('find')->willReturn($this->entity('suite', ['applications' => ['src']]));
		$objects->expects($this->never())->method('saveObject');
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('checkPermission')->willThrowException(new RuntimeException('rbac down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[CopyObject] The update right on a referring object could not be checked',
			$this->callback(static fn (array $context): bool => $context['object'] === 'suite' && $context['exception'] === 'rbac down')
		);

		$outcomes = $this->service(permissions: $permissions, logger: $logger)->incoming(pair: new ObjectCopyLinks($this->entity('src'), $this->entity('copy'), $objects));

		$this->assertSame('You may not update this object.', $outcomes[0]['reason']);
	}//end testAPermissionCheckThatCannotRunFailsClosedWithAWarning()

	private function row(string $uuid, string $target): ObjectRelation {
		$row = new ObjectRelation();
		$row->hydrate(['uuid' => $uuid, 'sourceUuid' => 'src', 'kind' => ObjectRelation::KIND_OBJECT, 'origin' => ObjectRelation::ORIGIN_MANUAL, 'targetUuid' => $target]);
		return $row;
	}//end row()

	public function testARowWhoseTargetLookupThrowsIsSkippedAndACopyWithoutIdsGetsNulls(): void {
		$written = [];
		$relations = $this->createMock(ObjectRelationMapperInterface::class);
		$relations->method('findBySource')->willReturn([$this->row('r1', 'broken'), $this->row('r2', 'ok')]);
		$relations->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$written): ObjectRelation {
				$written[] = $data;
				return new ObjectRelation();
			}
		);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			fn (int|string $id): ObjectEntity => ((string) $id === 'broken' ? throw new RuntimeException('db') : $this->entity('ok'))
		);

		$outcomes = $this->service(relations: $relations)->relationRows(
			pair: new ObjectCopyLinks($this->entity('src'), $this->entity('copy', [], 'not-a-number', null), $objects)
		);

		$this->assertSame(['skipped', 'copied'], array_column($outcomes, 'outcome'));
		$this->assertSame('You may not read the linked object.', $outcomes[0]['reason']);
		$this->assertCount(1, $written);
		$this->assertNull($written[0]['sourceRegister']);
		$this->assertNull($written[0]['sourceSchema']);
		$this->assertSame('ok', $written[0]['targetUuid']);
	}//end testARowWhoseTargetLookupThrowsIsSkippedAndACopyWithoutIdsGetsNulls()
}//end class
