<?php

/**
 * Tests for CommentNoteRow: one `nc-note` row from a comment and its object.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectSource\CommentNoteRow;
use PHPUnit\Framework\TestCase;

/**
 * A note row carries the comment's text and moment and the noted object's title and location.
 */
class CommentNoteRowTest extends TestCase {

	/**
	 * A note on a found object carries its title, register and schema; the moment is ISO-8601 UTC.
	 *
	 * @return void
	 */
	public function testANoteOnAFoundObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setName('MVZ-2026-1187 Woo-verzoek');
		$object->setRegister('28');
		$object->setSchema('50');

		$row = (new CommentNoteRow())->project(
			comment: ['id' => 7, 'message' => 'Bellen met Esther', 'object_id' => 'case-1', 'creation_timestamp' => '2026-12-04 09:30:00'],
			object: $object
		);

		$this->assertSame(
			[
				'id' => '7',
				'message' => 'Bellen met Esther',
				'objectId' => 'case-1',
				'objectTitle' => 'MVZ-2026-1187 Woo-verzoek',
				'registerId' => 28,
				'schemaId' => 50,
				'created' => '2026-12-04T09:30:00+00:00',
			],
			$row
		);
	}//end testANoteOnAFoundObject()

	/**
	 * A note on an object that is gone has no title or location; an unreadable moment is null.
	 *
	 * @return void
	 */
	public function testANoteOnAMissingObject(): void {
		$row = (new CommentNoteRow())->project(comment: ['id' => 8, 'object_id' => 'gone', 'creation_timestamp' => 'not a date'], object: null);

		$this->assertSame('', $row['objectTitle']);
		$this->assertSame('', $row['message']);
		$this->assertNull($row['registerId']);
		$this->assertNull($row['schemaId']);
		$this->assertNull($row['created']);
	}//end testANoteOnAMissingObject()

	public function testATimestampGivenAsADateIsWrittenAsIso(): void {
		$row = (new CommentNoteRow())->project(
			comment: ['id' => 8, 'message' => 'x', 'object_id' => 'case-1', 'creation_timestamp' => new \DateTimeImmutable('2026-12-04T09:30:00+00:00')],
			object: null
		);

		$this->assertSame('2026-12-04T09:30:00+00:00', $row['created']);
	}

	public function testAnUnreadableTimestampHasNoMoment(): void {
		foreach (['', '   ', 12345, null] as $value) {
			$row = (new CommentNoteRow())->project(
				comment: ['id' => 9, 'message' => 'x', 'object_id' => 'case-1', 'creation_timestamp' => $value],
				object: null
			);

			$this->assertNull($row['created'], var_export($value, true));
		}
	}
}
