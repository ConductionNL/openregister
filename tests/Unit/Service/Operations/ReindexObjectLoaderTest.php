<?php

/**
 * ReindexObjectLoader: a register/schema selection loads its batch through one scoped search.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use OCA\OpenRegister\Service\Operations\ObjectReextraction;
use OCA\OpenRegister\Service\Operations\ReindexRunStore;
use OCA\OpenRegister\Service\Operations\ReindexObjectLoader;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexObjectLoader::class)]
#[UsesClass(ReindexSelection::class)]
#[UsesClass(ReindexScope::class)]
#[UsesClass(SearchOptions::class)]
#[UsesClass(ReindexRunStore::class)]
#[UsesClass(ObjectReextraction::class)]
#[UsesClass(ObjectSelection::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
final class ReindexObjectLoaderTest extends TestCase {

	/**
	 * A schema selection searches its register and schema for the batch's uuids and keys the hits by uuid.
	 *
	 * @return void
	 */
	public function testSchemaSelectionLoadsTheBatchThroughAScopedSearch(): void {
		$hit = new ObjectEntity();
		$hit->setUuid('u-1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('findSilent');
		$objects->expects($this->once())->method('searchObjects')
			->with(
				['@self' => ['register' => 3, 'schema' => 4]],
				true,
				true,
				$this->callback(static fn (SearchOptions $options): bool => $options->selection->ids === ['u-1', 'u-2'])
			)
			->willReturn([$hit, 'not-an-entity']);

		$loader = new ReindexObjectLoader($objects);

		$loaded = $loader->load(
			['u-1', 'u-2'],
			new ReindexSelection(kind: ReindexSelection::KIND_SCHEMA, scope: new ReindexScope(registerId: 3, schemaId: 4))
		);

		$this->assertSame(['u-1' => $hit], $loaded);
	}//end testSchemaSelectionLoadsTheBatchThroughAScopedSearch()

	/**
	 * A search answering a count instead of rows loads nothing.
	 *
	 * @return void
	 */
	public function testACountAnswerLoadsNothing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjects')->willReturn(2);

		$loader = new ReindexObjectLoader($objects);

		$loaded = $loader->load(
			['u-1'],
			new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 4), filters: ['a' => 1])
		);

		$this->assertSame([], $loaded);
	}//end testACountAnswerLoadsNothing()

	/**
	 * A batch lists every uuid, with null where the object could not be read.
	 *
	 * @return void
	 */
	public function testABatchListsAnUnreadableObjectAsNull(): void {
		$hit = new ObjectEntity();
		$hit->setUuid('u-1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn([$hit]);

		$batch = (new ReindexObjectLoader($objects))->batch(
			['u-1', 'u-2'],
			new ReindexSelection(kind: ReindexSelection::KIND_SCHEMA, scope: new ReindexScope(registerId: 3, schemaId: 4))
		);

		$this->assertSame(['u-1', 'u-2'], array_keys($batch));
		$this->assertSame($hit, $batch['u-1']);
		$this->assertNull($batch['u-2']);
	}//end testABatchListsAnUnreadableObjectAsNull()

	/**
	 * An id selection reads each uuid on its own and leaves out the ones that throw.
	 *
	 * @return void
	 */
	public function testAnIdSelectionSkipsAnObjectThatCannotBeFound(): void {
		$hit = new ObjectEntity();
		$hit->setUuid('u-1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjects');
		$objects->method('findSilent')->willReturnCallback(
			static fn (string $id): ObjectEntity => ($id === 'u-1') ? $hit : throw new \RuntimeException('gone')
		);

		$loaded = (new ReindexObjectLoader($objects))->load(
			['u-1', 'u-2'],
			new ReindexSelection(kind: ReindexSelection::KIND_IDS, ids: ['u-1', 'u-2'])
		);

		$this->assertSame(['u-1' => $hit], $loaded);
	}//end testAnIdSelectionSkipsAnObjectThatCannotBeFound()

	/**
	 * An id selection resolves to its own ids without a search.
	 *
	 * @return void
	 */
	public function testAnIdSelectionResolvesToItsIds(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		$uuids = (new ReindexObjectLoader($objects))->uuidsOf(new ReindexSelection(kind: ReindexSelection::KIND_IDS, ids: ['a', 'b']));

		$this->assertSame(['a', 'b'], $uuids);
	}//end testAnIdSelectionResolvesToItsIds()
}//end class
