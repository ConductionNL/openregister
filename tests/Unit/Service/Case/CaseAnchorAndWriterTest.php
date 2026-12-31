<?php

/**
 * The two object-facing collaborators: the anchor reader (system read for
 * sentries, RBAC read for visibility, both fail-closed) and the business-state
 * writer (patches only when the plan maps a field, through the ordinary path).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CaseAnchorReader;
use OCA\OpenRegister\Service\Case\CaseBusinessStateWriter;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * Coverage of CaseAnchorReader and CaseBusinessStateWriter.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseAnchorReader::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseBusinessStateWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectPatch::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
class CaseAnchorAndWriterTest extends TestCase {

	/**
	 * read(): the object's data; [] on null; [] on failure. mayRead(): true
	 * only on a successful RBAC read.
	 *
	 * @return void
	 */
	public function testTheAnchorReaderFailsClosed(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setObject(['status' => 'open']);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id): ?ObjectEntity {
				if ($id === 'missing') {
					return null;
				}

				if ($id === 'broken') {
					throw new RuntimeException('no such table');
				}

				return new ObjectEntity();
			}
		);
		$reader = new CaseAnchorReader(objects: $objects, logger: new NullLogger());

		$this->assertSame([], $reader->read(anchor: new CaseAnchor(objectUuid: 'missing', registerId: 1, schemaId: 1)));
		$this->assertSame([], $reader->read(anchor: new CaseAnchor(objectUuid: 'broken', registerId: 1, schemaId: 1)));
		$this->assertIsArray($reader->read(anchor: new CaseAnchor(objectUuid: 'ok', registerId: null, schemaId: null)));
		$this->assertFalse($reader->mayRead(anchor: new CaseAnchor(objectUuid: 'missing', registerId: 1, schemaId: 1)));
		$this->assertFalse($reader->mayRead(anchor: new CaseAnchor(objectUuid: 'broken', registerId: 1, schemaId: 1)));
		$this->assertTrue($reader->mayRead(anchor: new CaseAnchor(objectUuid: 'ok', registerId: 1, schemaId: 1)));

		$loaded = $this->createMock(ObjectService::class);
		$loaded->method('find')->willReturn($entity);
		$this->assertSame(['id' => 'obj-1', 'status' => 'open'], (new CaseAnchorReader(objects: $loaded, logger: new NullLogger()))->read(anchor: new CaseAnchor(objectUuid: 'x', registerId: 1, schemaId: 1)));
	}//end testTheAnchorReaderFailsClosed()

	/**
	 * mirrorStatus() and mirrorResult() patch the mapped fields with a stamp;
	 * without a mapping nothing is written.
	 *
	 * @return void
	 */
	public function testTheWriterPatchesOnlyMappedFields(): void {
		$objects = $this->createMock(ObjectService::class);
		$patches = [];
		$objects->method('patchObject')->willReturnCallback(
			static function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true) use (&$patches): ObjectEntity {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$patches[] = [$objectId, $data];

				return new ObjectEntity();
			}
		);
		$writer = new CaseBusinessStateWriter(objects: $objects);

		$milestone = CaseFixtures::row(id: 1, key: 'application-complete', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_COMPLETED);
		$milestone->setName('Aanvraag volledig');
		$milestone->setPlanSettings(['writeThrough' => ['statusField' => 'status', 'statusAtField' => 'statusReachedAt', 'resultField' => 'resultaat']]);

		$this->assertTrue($writer->mirrorStatus(milestone: $milestone));
		$this->assertSame(CaseFixtures::OBJECT, $patches[0][0]);
		$this->assertSame('Aanvraag volledig', $patches[0][1]['status']);
		$this->assertArrayHasKey('statusReachedAt', $patches[0][1]);

		$this->assertTrue($writer->mirrorResult(anyRow: $milestone, result: 'verleend'));
		$this->assertSame(['resultaat' => 'verleend'], $patches[1][1], 'No resultAtField mapped: no stamp.');

		$unmapped = CaseFixtures::row(id: 2, key: 'm', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_COMPLETED);
		$unmapped->setPlanSettings(['writeThrough' => 'status']);
		$this->assertFalse($writer->mirrorStatus(milestone: $unmapped));
		$this->assertFalse($writer->mirrorResult(anyRow: $unmapped, result: 'x'));
		$unmapped->setPlanSettings(null);
		$this->assertFalse($writer->mirrorStatus(milestone: $unmapped));
		$this->assertCount(2, $patches);

		$keyed = CaseFixtures::row(id: 3, key: 'ontvangen', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_COMPLETED);
		$keyed->setName(null);
		$keyed->setPlanSettings(['writeThrough' => ['statusField' => 'status']]);
		$writer->mirrorStatus(milestone: $keyed);
		$this->assertSame(['status' => 'ontvangen'], $patches[2][1], 'Without a name the key is the status.');
	}//end testTheWriterPatchesOnlyMappedFields()

	/**
	 * Spec scenario: after two milestones the object itself holds the current status and when it was reached, in its own fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#scenario-the-object-carries-the-status-without-the-plan
	 */
	public function testTheObjectCarriesTheCurrentStatusAndItsMomentInItsOwnFields(): void {
		$object = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('patchObject')->willReturnCallback(
			static function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true) use (&$object): ObjectEntity {
				$object = array_merge($object, $patch->data);

				return new ObjectEntity();
			}
		);
		$writer = new CaseBusinessStateWriter(objects: $objects);
		$settings = ['writeThrough' => ['statusField' => 'status', 'statusAtField' => 'statusReachedAt']];

		$first = CaseFixtures::row(id: 1, key: 'ontvangen', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_COMPLETED);
		$first->setName('Ontvangen');
		$first->setPlanSettings($settings);
		$second = CaseFixtures::row(id: 2, key: 'besluit-genomen', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_COMPLETED);
		$second->setName('Besluit genomen');
		$second->setPlanSettings($settings);

		$before = new \DateTimeImmutable('-1 second');
		$writer->mirrorStatus(milestone: $first);
		$writer->mirrorStatus(milestone: $second);

		$this->assertSame(['status', 'statusReachedAt'], array_keys($object), 'plain object fields, no plan-item vocabulary');
		$this->assertSame('Besluit genomen', $object['status'], 'the current status is the last milestone reached');
		$this->assertGreaterThanOrEqual($before, new \DateTimeImmutable($object['statusReachedAt']), 'the moment it was reached');
	}//end testTheObjectCarriesTheCurrentStatusAndItsMomentInItsOwnFields()
}//end class
