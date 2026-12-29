<?php

/**
 * Tail test for DeferredEventSnapshots: a stored object body that is not an object rebuilds as empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeferredEventSnapshots::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmptyJsonHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
final class DeferredEventSnapshotsTailTest extends TestCase {

	public function testAStoredBodyThatIsNotAnObjectRebuildsAsEmpty(): void {
		$object = DeferredEventSnapshots::objectOf(['uuid' => 'obj-1', 'object' => 'kapot']);

		$this->assertSame('obj-1', $object->getUuid());
		$this->assertSame(['id' => 'obj-1'], $object->getObject(), 'Only the id getObject() always adds; nothing from the body.');
	}

	public function testAKeyOrMetadataBlockOfTheWrongTypeIsLeftOut(): void {
		$object = DeferredEventSnapshots::objectOf(['self' => 'kapot', 'uuid' => 42, 'id' => '7', 'object' => ['title' => 'Kept']]);

		$this->assertNull($object->getUuid(), 'A uuid that is not a string is not restored.');
		$this->assertNull($object->getId(), 'A row id that is not an integer is not restored.');
		$this->assertSame('Kept', $object->getObject()['title']);
	}

	public function testTheMetadataBlockNeverSetsTheRowId(): void {
		$object = DeferredEventSnapshots::objectOf(['self' => ['id' => 99, 'name' => 'Snapshot'], 'uuid' => 'obj-2']);

		$this->assertNull($object->getId(), 'The row id comes from the payload, never from the metadata block.');
		$this->assertSame('obj-2', $object->getUuid());
		$this->assertSame('Snapshot', $object->getName());
	}
}
