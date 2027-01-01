<?php

/**
 * Unit tests for ReadableTrailBatchReader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and mocks.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableTrailBatchReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A caller reads only the rows of objects that are located and fully redacted; anything else is hidden.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */
#[CoversClass(ReadableTrailBatchReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ReadableTrailBatchReaderTest extends TestCase {

	/**
	 * An audit row pointing at an object.
	 *
	 * @param string|null $uuid The object uuid.
	 *
	 * @return AuditTrail
	 */
	private function entry(?string $uuid): AuditTrail {
		$entry = new AuditTrail();
		$entry->setObjectUuid($uuid);

		return $entry;
	}//end entry()

	/**
	 * A located object.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * Two rows of one object are redacted in one call and come back under their own batch indices.
	 *
	 * @return void
	 */
	public function testRowsOfALocatedObjectAreRedactedOnceAndKeptByIndex(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->with(['u1'])->willReturn([$this->object(uuid: 'u1')]);
		$history = $this->createMock(ObjectHistoryForReaders::class);
		$history->expects($this->once())->method('readerEntries')->willReturn([['id' => 'first'], ['id' => 'second']]);

		$batch = (new ReadableTrailBatchReader($objects, $history))->readerBatch(
			batch: [0 => $this->entry(uuid: 'u1'), 1 => $this->entry(uuid: null), 2 => $this->entry(uuid: 'u1')]
		);

		$this->assertSame(['id' => 'first'], $batch->row(index: 0));
		$this->assertNull($batch->row(index: 1));
		$this->assertSame(['id' => 'second'], $batch->row(index: 2));
	}//end testRowsOfALocatedObjectAreRedactedOnceAndKeptByIndex()

	/**
	 * A row whose object is not located is not readable, and its history is never asked.
	 *
	 * @return void
	 */
	public function testARowWhoseObjectIsGoneIsHidden(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn([]);
		$history = $this->createMock(ObjectHistoryForReaders::class);
		$history->expects($this->never())->method('readerEntries');

		$batch = (new ReadableTrailBatchReader($objects, $history))->readerBatch(batch: [$this->entry(uuid: 'gone')]);

		$this->assertNull($batch->row(index: 0));
	}//end testARowWhoseObjectIsGoneIsHidden()

	/**
	 * A failing lookup hides the whole batch rather than showing it.
	 *
	 * @return void
	 */
	public function testAFailingLookupFailsClosed(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new RuntimeException('table missing'));
		$history = $this->createMock(ObjectHistoryForReaders::class);
		$history->expects($this->never())->method('readerEntries');

		$batch = (new ReadableTrailBatchReader($objects, $history))->readerBatch(batch: [$this->entry(uuid: 'u1')]);

		$this->assertNull($batch->row(index: 0));
	}//end testAFailingLookupFailsClosed()

	/**
	 * When the history redacts fewer rows than asked, or refuses, none of the object's rows is shown.
	 *
	 * @return void
	 */
	public function testAnIncompleteOrFailedRedactionHidesTheObjectsRows(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn(
			[$this->object(uuid: 'short'), $this->object(uuid: 'broken'), $this->object(uuid: 'denied')]
		);
		$history = $this->createMock(ObjectHistoryForReaders::class);
		$history->method('readerEntries')->willReturnCallback(
			static function (ObjectEntity $located, array $rows): ?array {
				return match ($located->getUuid()) {
					'short' => [['id' => 'only-one']],
					'broken' => throw new RuntimeException('cannot read'),
					default => null,
				};
			}
		);

		$batch = (new ReadableTrailBatchReader($objects, $history))->readerBatch(
			batch: [$this->entry(uuid: 'short'), $this->entry(uuid: 'short'), $this->entry(uuid: 'broken'), $this->entry(uuid: 'denied')]
		);

		foreach ([0, 1, 2, 3] as $index) {
			$this->assertNull($batch->row(index: $index));
		}
	}//end testAnIncompleteOrFailedRedactionHidesTheObjectsRows()

	/**
	 * A batch with no object uuids looks nothing up.
	 *
	 * @return void
	 */
	public function testABatchWithoutObjectsLooksNothingUp(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');

		$reader = new ReadableTrailBatchReader($objects, $this->createMock(ObjectHistoryForReaders::class));
		$batch  = $reader->readerBatch(batch: [$this->entry(uuid: ''), $this->entry(uuid: null)]);

		$this->assertNull($batch->row(index: 0));
		$this->assertNull($batch->row(index: 1));
	}//end testABatchWithoutObjectsLooksNothingUp()
}//end class
