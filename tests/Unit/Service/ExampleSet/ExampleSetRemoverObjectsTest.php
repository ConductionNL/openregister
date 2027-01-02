<?php

/**
 * Unit test for ExampleSetRemoverObjects: the collaborators it bundles for the remover.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ExampleSet\AttachedFile;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
class ExampleSetRemoverObjectsTest extends TestCase {
	/**
	 * Each collaborator is held as given.
	 *
	 * @return void
	 */
	public function testHoldsEachCollaborator(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$record = $this->createMock(ExampleSetRecord::class);
		$files = $this->createMock(ExampleSetFiles::class);
		$changes = $this->createMock(ExampleSetChanges::class);
		$bundle = new ExampleSetRemoverObjects(store: $store, record: $record, files: $files, changes: $changes);
		$this->assertSame($store, $bundle->store);
		$this->assertSame($record, $bundle->record);
		$this->assertSame($files, $bundle->files);
		$this->assertSame($changes, $bundle->changes);
	}//end testHoldsEachCollaborator()

	/**
	 * Build the bundle around a store and a files mock.
	 *
	 * @param ExampleSetStore $store The store mock.
	 * @param ExampleSetFiles $files The files mock.
	 *
	 * @return ExampleSetRemoverObjects
	 */
	private function bundle(ExampleSetStore $store, ExampleSetFiles $files): ExampleSetRemoverObjects {
		return new ExampleSetRemoverObjects(
			store: $store,
			record: $this->createMock(ExampleSetRecord::class),
			files: $files,
			changes: $this->createMock(ExampleSetChanges::class)
		);
	}//end bundle()

	/**
	 * A recorded entry is deleted through the store by its register, schema and id, and the store's answer is returned.
	 *
	 * @return void
	 */
	public function testDeleteRecordedPassesTheEntryAsARefAndReturnsTheStoreAnswer(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->once())
			->method('deleteRecorded')
			->with($this->callback(static fn (ObjectRef $ref): bool => $ref->register === 'r1' && $ref->schema === 's1' && $ref->id === 'o1'))
			->willReturn('locked');

		$why = $this->bundle(store: $store, files: $this->createMock(ExampleSetFiles::class))
			->deleteRecorded(entry: ['register' => 'r1', 'schema' => 's1', 'id' => 'o1']);

		$this->assertSame('locked', $why);
	}//end testDeleteRecordedPassesTheEntryAsARefAndReturnsTheStoreAnswer()

	/**
	 * Deleted files are counted; a file that stays is kept in `left` and its reason in `failed`.
	 *
	 * @return void
	 */
	public function testDeleteListedFilesCountsTheGoneAndKeepsTheFailed(): void {
		$files = $this->createMock(ExampleSetFiles::class);
		$files->expects($this->exactly(3))
			->method('deleteAttached')
			->willReturnCallback(static function (AttachedFile $file, string $objectId): string {
				self::assertSame('o1', $objectId);
				return $file->name === 'b.pdf' ? 'in use' : '';
			});

		$listed = [
			['id' => 1, 'name' => 'a.pdf'],
			['id' => 2, 'name' => 'b.pdf'],
			['id' => 3, 'name' => 'c.pdf'],
		];
		$result = $this->bundle(store: $this->createMock(ExampleSetStore::class), files: $files)
			->deleteListedFiles(files: $listed, objectId: 'o1');

		$this->assertSame(2, $result['removed']);
		$this->assertSame([['id' => 2, 'name' => 'b.pdf']], $result['left']);
		$this->assertSame([['name' => 'b.pdf', 'why' => 'in use']], $result['failed']);
	}//end testDeleteListedFilesCountsTheGoneAndKeepsTheFailed()

	/**
	 * No listed files means nothing is deleted and nothing is reported.
	 *
	 * @return void
	 */
	public function testDeleteListedFilesWithNoFilesDoesNothing(): void {
		$files = $this->createMock(ExampleSetFiles::class);
		$files->expects($this->never())->method('deleteAttached');

		$result = $this->bundle(store: $this->createMock(ExampleSetStore::class), files: $files)
			->deleteListedFiles(files: [], objectId: 'o1');

		$this->assertSame(['left' => [], 'failed' => [], 'removed' => 0], $result);
	}//end testDeleteListedFilesWithNoFilesDoesNothing()
}//end class
