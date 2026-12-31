<?php

/**
 * Tests for the harvested write of a sync record's local object.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and Entity magic setters use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\DecisionTableEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Sync\HarvestedWrite;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncLocalObjects;
use OCA\OpenRegister\Service\Sync\SyncObjectRights;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A harvested write saves the payload into the source's target, over the local object when there is one,
 * and answers the uuid of the object written.
 */
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncObjectRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SyncLocalObjects::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestedWrite::class)]
final class SyncLocalObjectsWriteTest extends TestCase {

	/**
	 * The object store the write saves through.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * The local objects under test.
	 *
	 * @var SyncLocalObjects
	 */
	private SyncLocalObjects $locals;

	/**
	 * The local objects over a mocked object store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$import        = new HarvestImportServices(
			mappingMapper: $this->createMock(MappingMapperInterface::class),
			mappingService: $this->createMock(MappingService::class),
			objectService: $this->objects,
			conflictResolver: new SyncConflictResolver(evaluator: $this->createMock(DecisionTableEvaluatorInterface::class))
		);
		$this->locals  = new SyncLocalObjects(
			import: $import,
			rights: new SyncObjectRights(
				permissions: $this->createMock(PermissionHandlerInterface::class),
				schemas: $this->createMock(SchemaMapperInterface::class)
			)
		);
	}//end setUp()

	/**
	 * A source writing into register 1, schema 6.
	 *
	 * @return Source
	 */
	private function source(): Source {
		$source = new Source();
		$source->setTargetRegister('1');
		$source->setTargetSchema('6');

		return $source;
	}//end source()

	/**
	 * An object with this uuid, or none.
	 *
	 * @param string|null $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * The write carries the payload and the local object it overwrites, unchanged.
	 *
	 * @return void
	 */
	public function testAHarvestedWriteCarriesThePayloadAndTheLocalObject(): void {
		$local = $this->object('obj-1');
		$write = new HarvestedWrite(payload: ['title' => 'Harvested'], local: $local);

		$this->assertSame(['title' => 'Harvested'], $write->payload);
		$this->assertSame($local, $write->local);
		$this->assertNull((new HarvestedWrite(payload: [], local: null))->local);
	}//end testAHarvestedWriteCarriesThePayloadAndTheLocalObject()

	/**
	 * Over a local object, the payload is saved into the source's target under that object's uuid.
	 *
	 * @return void
	 */
	public function testAWriteOverALocalObjectSavesUnderItsUuidInTheSourcesTarget(): void {
		$this->objects->expects($this->once())->method('saveObject')
			->with(
				['title' => 'Harvested'],
				$this->callback(
					static fn (ObjectSaveOptions $o): bool => $o->uuid === 'obj-1'
						&& $o->target->register === '1'
						&& $o->target->schema === '6'
				)
			)
			->willReturn($this->object('obj-1'));

		$uuid = $this->locals->write(source: $this->source(), write: new HarvestedWrite(payload: ['title' => 'Harvested'], local: $this->object('obj-1')));

		$this->assertSame('obj-1', $uuid);
	}//end testAWriteOverALocalObjectSavesUnderItsUuidInTheSourcesTarget()

	/**
	 * Without a local object a new one is created, and its own uuid is the answer.
	 *
	 * @return void
	 */
	public function testAWriteWithoutALocalObjectCreatesOneAndAnswersItsUuid(): void {
		$this->objects->expects($this->once())->method('saveObject')
			->with(['title' => 'New'], $this->callback(static fn (ObjectSaveOptions $o): bool => $o->uuid === null))
			->willReturn($this->object('obj-new'));

		$this->assertSame('obj-new', $this->locals->write(source: $this->source(), write: new HarvestedWrite(payload: ['title' => 'New'], local: null)));
	}//end testAWriteWithoutALocalObjectCreatesOneAndAnswersItsUuid()

	/**
	 * A saved object without a uuid answers the local object's uuid, and an empty string when there is neither.
	 *
	 * @return void
	 */
	public function testASavedObjectWithoutAUuidAnswersTheLocalUuidOrNothing(): void {
		$this->objects->method('saveObject')->willReturn($this->object(null));

		$this->assertSame('obj-1', $this->locals->write(source: $this->source(), write: new HarvestedWrite(payload: [], local: $this->object('obj-1'))));
		$this->assertSame('', $this->locals->write(source: $this->source(), write: new HarvestedWrite(payload: [], local: null)));
	}//end testASavedObjectWithoutAUuidAnswersTheLocalUuidOrNothing()
}//end class
