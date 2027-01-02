<?php

/**
 * The note payload a flow reads when a note is added.
 *
 * A flow acts on the visibility, the audience groups and the text this event carries,
 * so a constructor that drops or swaps one of them hands the flow the wrong note.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\AddedNote;
use PHPUnit\Framework\TestCase;

/**
 * Coverage metadata is deliberately absent, as in ActionEvaluatedEventTest.
 */
class AddedNoteTest extends TestCase {

	/**
	 * A note keeps every value it was built with, each in its own field.
	 *
	 * @return void
	 */
	public function testKeepsEveryValueInItsOwnField(): void {
		$note = new AddedNote(
			noteId: 'note-1',
			visibility: 'internal',
			audienceGroups: ['admin', 'finance'],
			message: 'Check the invoice',
		);

		$this->assertSame(expected: 'note-1', actual: $note->noteId);
		$this->assertSame(expected: 'internal', actual: $note->visibility);
		$this->assertSame(expected: ['admin', 'finance'], actual: $note->audienceGroups);
		$this->assertSame(expected: 'Check the invoice', actual: $note->message);
	}//end testKeepsEveryValueInItsOwnField()

	/**
	 * A note built with only an id and a visibility has no audience and no text.
	 *
	 * @return void
	 */
	public function testDefaultsToNoAudienceAndNoMessage(): void {
		$note = new AddedNote(noteId: 'note-2', visibility: 'public');

		$this->assertSame(expected: [], actual: $note->audienceGroups);
		$this->assertSame(expected: '', actual: $note->message);
	}//end testDefaultsToNoAudienceAndNoMessage()
}//end class
