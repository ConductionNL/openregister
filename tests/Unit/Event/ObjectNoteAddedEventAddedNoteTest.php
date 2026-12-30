<?php

/**
 * Tests that ObjectNoteAddedEvent reads the note's fields from its AddedNote.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\AddedNote;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Every getter returns the value it was given, and none is swapped.
 *
 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
 */
class ObjectNoteAddedEventAddedNoteTest extends TestCase {
	/**
	 * The getters read the object, the note and the author.
	 *
	 * @return void
	 */
	public function testGettersReadTheNoteAndTheAuthor(): void {
		$event = new ObjectNoteAddedEvent(
			objectUuid: 'obj-1',
			note: new AddedNote(noteId: '12', visibility: 'internal', audienceGroups: ['team'], message: 'Please check'),
			actorType: 'openregister_links',
			actorId: 'link-7'
		);

		self::assertSame('obj-1', $event->getObjectUuid());
		self::assertSame('12', $event->getNoteId());
		self::assertSame('internal', $event->getVisibility());
		self::assertSame(['team'], $event->getAudienceGroups());
		self::assertSame('Please check', $event->getMessage());
		self::assertSame('openregister_links', $event->getActorType());
		self::assertSame('link-7', $event->getActorId());
	}//end testGettersReadTheNoteAndTheAuthor()

	/**
	 * A note without audience groups or text has none.
	 *
	 * @return void
	 */
	public function testAddedNoteDefaultsToNoAudienceAndNoText(): void {
		$note = new AddedNote(noteId: '1', visibility: 'public');

		self::assertSame([], $note->audienceGroups);
		self::assertSame('', $note->message);
	}//end testAddedNoteDefaultsToNoAudienceAndNoText()
}//end class
