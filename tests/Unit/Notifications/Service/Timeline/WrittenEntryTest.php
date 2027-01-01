<?php

/**
 * WrittenEntryTest: a written entry names its own uuid and hands the reference index its source.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
class WrittenEntryTest extends TestCase {

	/**
	 * Build a written entry for a known object and entry uuid.
	 *
	 * @return WrittenEntry
	 */
	private function writtenEntry(): WrittenEntry {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid-1');
		$entry = new TimelineEntry();
		$entry->setUuid('entry-uuid-1');

		return new WrittenEntry(object: $object, entry: $entry, message: 'Called the client');
	}//end writtenEntry()

	/**
	 * The uuid is the entry's, not the object's.
	 *
	 * @return void
	 */
	public function testTheUuidIsTheEntrys(): void {
		$this->assertSame('entry-uuid-1', $this->writtenEntry()->uuid());
	}//end testTheUuidIsTheEntrys()

	/**
	 * The reference source joins the entry, its object and its text.
	 *
	 * @return void
	 */
	public function testTheReferenceSourceJoinsEntryObjectAndText(): void {
		$source = $this->writtenEntry()->referenceSource();

		$this->assertSame('entry-uuid-1', $source->entryUuid);
		$this->assertSame('object-uuid-1', $source->sourceUuid);
		$this->assertSame('Called the client', $source->text);
	}//end testTheReferenceSourceJoinsEntryObjectAndText()

	/**
	 * An entry without a uuid answers an empty string, not null.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutUuidAnswersAnEmptyString(): void {
		$written = new WrittenEntry(object: new ObjectEntity(), entry: new TimelineEntry(), message: 'x');

		$this->assertSame('', $written->uuid());
	}//end testAnEntryWithoutUuidAnswersAnEmptyString()
}//end class
