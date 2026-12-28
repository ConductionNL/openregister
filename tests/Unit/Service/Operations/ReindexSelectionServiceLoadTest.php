<?php

/**
 * ReindexSelectionService: a register/schema selection loads its batch through one scoped search.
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
use OCA\OpenRegister\Service\Operations\ReindexSelectionService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexSelectionService::class)]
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
final class ReindexSelectionServiceLoadTest extends TestCase {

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

		$service = new ReindexSelectionService(
			$objects,
			new ReindexRunStore($this->createMock(IAppConfig::class), $this->createMock(IJobList::class)),
			new ObjectReextraction($this->createMock(TextExtractionServiceInterface::class), $this->createMock(ObjectFileRecordsInterface::class)),
			$this->createMock(IUserManager::class)
		);

		$loaded = (new \ReflectionMethod(ReindexSelectionService::class, 'load'))->invoke(
			$service,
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

		$service = new ReindexSelectionService(
			$objects,
			new ReindexRunStore($this->createMock(IAppConfig::class), $this->createMock(IJobList::class)),
			new ObjectReextraction($this->createMock(TextExtractionServiceInterface::class), $this->createMock(ObjectFileRecordsInterface::class)),
			$this->createMock(IUserManager::class)
		);

		$loaded = (new \ReflectionMethod(ReindexSelectionService::class, 'load'))->invoke(
			$service,
			['u-1'],
			new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 4), filters: ['a' => 1])
		);

		$this->assertSame([], $loaded);
	}//end testACountAnswerLoadsNothing()
}//end class
