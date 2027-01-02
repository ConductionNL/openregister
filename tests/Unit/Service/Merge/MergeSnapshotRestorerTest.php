<?php

/**
 * MergeSnapshotRestorer writes a merge's pre-merge snapshot back, best-effort.
 *
 * A moved reference still holding what the merge wrote is put back; one edited
 * since is kept and reported. A reverse-FK back-reference gets its prior master.
 * Each object's state is written with the engine's fields stamped, and a record
 * that cannot be saved is logged and skipped instead of stopping the restore.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeObjectStore;
use OCA\OpenRegister\Service\Merge\MergeSnapshotRestorer;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeSnapshotRestorerTest extends TestCase {

	private array $saved = [];

	private array $warnings = [];

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('organisations');
		$entity->setSchema('organisation');
		$entity->setObject($data);

		return $entity;
	}//end entity()

	private function restorer(array $byId, array $refuses = []): MergeSnapshotRestorer {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(static fn ($id) => ($byId[(string)$id] ?? null));
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options) use ($refuses) {
				if (in_array((string)$options->uuid, $refuses, true) === true) {
					throw new RuntimeException('save refused');
				}

				$this->saved[(string)$options->uuid] = $object->getObject();
				return $object;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		return new MergeSnapshotRestorer(new MergeObjectStore($objectService), $logger, static fn (ObjectEntity $o): array => ['mergeStatus']);
	}//end restorer()

	public function testAMovedReferenceIsPutBackUnlessItWasEditedSince(): void {
		$restorer = $this->restorer(
			[
				'order-1' => $this->entity('order-1', ['customer' => 'into-uuid']),
				'order-2' => $this->entity('order-2', ['customer' => 'someone-else']),
			]
		);

		$kept = $restorer->restoreSnapshot(
			[
				'objects' => [],
				'referenceMoves' => [
					['object' => 'order-1', 'path' => 'customer', 'before' => 'from-uuid', 'after' => 'into-uuid'],
					['object' => 'order-2', 'path' => 'customer', 'before' => 'from-uuid', 'after' => 'into-uuid'],
				],
			]
		);

		$this->assertSame('from-uuid', $this->saved['order-1']['customer']);
		$this->assertArrayNotHasKey('order-2', $this->saved);
		$this->assertSame([['object' => 'order-2', 'path' => 'customer']], $kept);
	}//end testAMovedReferenceIsPutBackUnlessItWasEditedSince()

	public function testAReverseFkSourceGetsItsPriorMasterAndObjectStateIsWritten(): void {
		$restorer = $this->restorer(
			[
				'source-1' => $this->entity('source-1', ['master' => 'into-uuid']),
				'from-uuid' => $this->entity('from-uuid', ['name' => 'After']),
			]
		);

		$restorer->restoreSnapshot(
			[
				'objects' => ['from-uuid' => ['name' => 'Before']],
				'reverseFkMoves' => [['sourceUuid' => 'source-1', 'referenceField' => 'master', 'prior' => 'from-uuid']],
			]
		);

		$this->assertSame('from-uuid', $this->saved['source-1']['master']);
		$this->assertSame('Before', $this->saved['from-uuid']['name']);
	}//end testAReverseFkSourceGetsItsPriorMasterAndObjectStateIsWritten()

	public function testAnObjectThatCannotBeSavedIsLoggedAndTheRestoreGoesOn(): void {
		$restorer = $this->restorer(
			[
				'from-uuid' => $this->entity('from-uuid', ['name' => 'After']),
				'into-uuid' => $this->entity('into-uuid', ['name' => 'Survivor']),
			],
			['from-uuid']
		);

		$restorer->restoreSnapshot(['objects' => ['from-uuid' => ['name' => 'Before'], 'into-uuid' => ['name' => 'Kept']]]);

		$this->assertArrayNotHasKey('from-uuid', $this->saved);
		$this->assertSame('Kept', $this->saved['into-uuid']['name']);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('from-uuid', $this->warnings[0]);
	}//end testAnObjectThatCannotBeSavedIsLoggedAndTheRestoreGoesOn()
}//end class
