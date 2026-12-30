<?php

/**
 * Direct test of a new automation record, not yet written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AutomationRecord;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\AutomationRecordDraft;
use OCA\OpenRegister\Service\AutomationRecordWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins AutomationRecordDraft::of and that AutomationRecordWriter::draft delegates.
 */
#[CoversClass(\OCA\OpenRegister\Service\AutomationRecordDraft::class)]
#[CoversClass(\OCA\OpenRegister\Service\AutomationRecordWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class AutomationRecordDraftTest extends TestCase {

	/**
	 * The object the run was for.
	 *
	 * @return ObjectEntity
	 */
	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setRegister('5');
		$object->setSchema('9');

		return $object;
	}//end object()

	/**
	 * The record carries the kind, the trimmed key, the name and the object's ids, and is unsaved.
	 *
	 * @return void
	 */
	public function testStampsTheRunAndItsObject(): void {
		$record = AutomationRecordDraft::of(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: '  close-case  ', name: 'close', object: self::object());

		$this->assertSame(AutomationRecord::KIND_LIFECYCLE_ACTION, $record->getKind());
		$this->assertSame('close-case', $record->getAutomationKey());
		$this->assertSame('close', $record->getName());
		$this->assertSame('9', $record->getSchemaId());
		$this->assertSame('5', $record->getRegisterId());
		$this->assertSame('uuid-1', $record->getObjectUuid());
		$this->assertNull($record->getId());
	}//end testStampsTheRunAndItsObject()

	/**
	 * A key that is not text counts as none, a long key is cut to 191 characters, and no object leaves the ids empty.
	 *
	 * @return void
	 */
	public function testKeyAndObjectEdges(): void {
		$none = AutomationRecordDraft::of(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: ['k'], name: 'x', object: null);
		$this->assertSame('', $none->getAutomationKey());
		$this->assertNull($none->getSchemaId());
		$this->assertNull($none->getRegisterId());
		$this->assertNull($none->getObjectUuid());

		$long = AutomationRecordDraft::of(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: str_repeat('é', 200), name: 'x', object: null);
		$this->assertSame(191, mb_strlen($long->getAutomationKey()));

		$blank = new ObjectEntity();
		$blank->setSchema('');
		$this->assertNull(AutomationRecordDraft::of(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: 'k', name: 'x', object: $blank)->getSchemaId());
	}//end testKeyAndObjectEdges()

	/**
	 * AutomationRecordWriter::draft delegates, so old callers get the same record.
	 *
	 * @return void
	 */
	public function testWriterDraftAnswersTheSame(): void {
		$this->assertEquals(
			AutomationRecordDraft::of(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: 'k', name: 'x', object: self::object()),
			AutomationRecordWriter::draft(kind: AutomationRecord::KIND_LIFECYCLE_ACTION, key: 'k', name: 'x', object: self::object())
		);
	}//end testWriterDraftAnswersTheSame()
}//end class
