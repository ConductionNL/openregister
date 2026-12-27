<?php

/**
 * ReindexSelectionPass: a register/schema selection loads its batch through one scoped search, and a selection resolves to its uuids.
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
use OCA\OpenRegister\Service\Operations\ReindexObjectExtraction;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use OCA\OpenRegister\Service\Operations\ReindexSelectionPass;
use OCA\OpenRegister\Service\Operations\ReindexSelectionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexSelectionPass::class)]
#[UsesClass(ReindexSelection::class)]
#[UsesClass(ReindexObjectExtraction::class)]
#[UsesClass(SearchOptions::class)]
#[UsesClass(ObjectSelection::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
final class ReindexSelectionPassLoadTest extends TestCase {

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

		$service = new ReindexSelectionPass(
			$objects,
			new ReindexObjectExtraction(
				$this->createMock(TextExtractionServiceInterface::class),
				$this->createMock(ObjectFileRecordsInterface::class)
			)
		);

		$loaded = (new \ReflectionMethod(ReindexSelectionPass::class, 'load'))->invoke(
			$service,
			['u-1', 'u-2'],
			new ReindexSelection(kind: ReindexSelection::KIND_SCHEMA, registerId: 3, schemaId: 4)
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

		$service = new ReindexSelectionPass(
			$objects,
			new ReindexObjectExtraction(
				$this->createMock(TextExtractionServiceInterface::class),
				$this->createMock(ObjectFileRecordsInterface::class)
			)
		);

		$loaded = (new \ReflectionMethod(ReindexSelectionPass::class, 'load'))->invoke(
			$service,
			['u-1'],
			new ReindexSelection(kind: ReindexSelection::KIND_FILTER, registerId: 3, schemaId: 4, filters: ['a' => 1])
		);

		$this->assertSame([], $loaded);
	}//end testACountAnswerLoadsNothing()

	/**
	 * An id selection resolves to its own ids without a search; a schema selection searches one past the ceiling.
	 *
	 * @return void
	 */
	public function testASelectionResolvesToItsUuids(): void {
		$hit = new ObjectEntity();
		$hit->setUuid('u-9');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjects')
			->with($this->callback(static fn (array $query): bool => $query['_limit'] === (ReindexSelectionServiceInterface::MAX_OBJECTS + 1)))
			->willReturn([$hit, 'not-an-entity']);
		$pass = new ReindexSelectionPass(
			$objects,
			new ReindexObjectExtraction(
				$this->createMock(TextExtractionServiceInterface::class),
				$this->createMock(ObjectFileRecordsInterface::class)
			)
		);

		$this->assertSame(['a', 'b'], $pass->uuidsOf(selection: new ReindexSelection(kind: ReindexSelection::KIND_IDS, ids: ['a', 'b'])));
		$this->assertSame(['u-9'], $pass->uuidsOf(selection: new ReindexSelection(kind: ReindexSelection::KIND_SCHEMA, registerId: 3, schemaId: 4)));
	}//end testASelectionResolvesToItsUuids()
}//end class
