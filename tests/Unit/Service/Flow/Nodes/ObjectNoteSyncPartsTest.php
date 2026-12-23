<?php

/**
 * The synced-note step's parts: ObjectNoteRecorder (timeline) and ObjectNoteRetirement (source deleted), plus NoteTriggerFiring.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\SyncedNoteTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Listener\NoteTriggerFiring;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNotePosting;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteRecorder;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteRetirement;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
 */
class ObjectNoteSyncPartsTest extends TestCase {

	/**
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function testAWrittenCreatedUpdatedOrAdoptedNoteIsRecordedOnTheTimeline(): void {
		$timeline = $this->createMock(SyncedNoteTimelineInterface::class);
		$timeline->expects($this->exactly(3))->method('recordSyncedNote')->with('obj-1', 42);
		$recorder = new ObjectNoteRecorder($timeline, ObjectNotePosting::WRITE);

		foreach (['created', 'updated', 'adopted'] as $outcome) {
			$this->assertSame(['outcome' => $outcome, 'noteId' => '42'], $recorder->recorded('obj-1', ['outcome' => $outcome, 'noteId' => '42']));
		}
	}

	public function testNothingIsRecordedWhenSimulatingWithoutATimelineOrForAnotherOutcome(): void {
		$timeline = $this->createMock(SyncedNoteTimelineInterface::class);
		$timeline->expects($this->never())->method('recordSyncedNote');

		(new ObjectNoteRecorder($timeline, ObjectNotePosting::SIMULATE))->recorded('obj-1', ['outcome' => 'created', 'noteId' => 1]);
		(new ObjectNoteRecorder($timeline, ObjectNotePosting::WRITE))->recorded('obj-1', ['outcome' => 'unchanged', 'noteId' => 1]);
		(new ObjectNoteRecorder($timeline, ObjectNotePosting::WRITE))->recorded('obj-1', []);
		$this->assertSame(['outcome' => 'created'], (new ObjectNoteRecorder(null, ObjectNotePosting::WRITE))->recorded('obj-1', ['outcome' => 'created']));
	}

	public function testAGoneSourceMarksTheSyncedNoteOnce(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->once())->method('linkNote')->with(7, $this->callback(
			static fn (NoteSource $source): bool => $source->toArray() === ['externalId' => 'ext-1', 'metadata' => [ObjectNoteRetirement::SOURCE_DELETED => 'true']]
		))->willReturn([]);
		$retirement = new ObjectNoteRetirement($notes, false);
		$note       = ['externalId' => 'ext-1', 'sync' => true];

		$this->assertSame(['outcome' => 'deleted', 'noteId' => 7], $retirement->retire($note, ['ext-1' => 7]));
		$this->assertSame(['outcome' => 'present', 'noteId' => 7], $retirement->retire($note, ['ext-1' => 7]));
	}

	public function testTheMarkKeepsTheNotesOwnSourceAndMetadata(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->once())->method('linkNote')->with(7, $this->callback(
			static fn (NoteSource $source): bool => ($source->toArray()['metadata'] ?? null) === [ObjectNoteRetirement::SOURCE_DELETED => 'true', 'board' => 'b1']
				&& ($source->toArray()['system'] ?? null) === 'jira'
		))->willReturn([]);
		$source = NoteSource::fromArray(['system' => 'jira', 'externalId' => 'ext-1', 'metadata' => ['board' => 'b1']]);

		(new ObjectNoteRetirement($notes, false))->retire(['externalId' => 'ext-1', 'sync' => true, 'source' => $source], ['ext-1' => 7]);
	}

	public function testASimulationMarksNothingButAnswersDeleted(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->never())->method('linkNote');

		$this->assertSame(
			['outcome' => 'deleted', 'noteId' => 7],
			(new ObjectNoteRetirement($notes, true))->retire(['externalId' => 'ext-1', 'sync' => true], ['ext-1' => 7])
		);
	}

	public function testAnUnknownNoteIsAbsentAndAnUnsyncedOrAlreadyMarkedOneIsPresent(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->never())->method('linkNote');
		$retirement = new ObjectNoteRetirement($notes, false);
		$retirement->remember(['id' => 9, 'sourceLink' => ['metadata' => [ObjectNoteRetirement::SOURCE_DELETED => 'true']]]);
		$retirement->remember(['id' => 8, 'sourceLink' => ['metadata' => [ObjectNoteRetirement::SOURCE_DELETED => 'false']]]);

		$this->assertSame(['outcome' => 'absent', 'noteId' => null], $retirement->retire(['externalId' => 'x', 'sync' => true], ['ext-1' => 7]));
		$this->assertSame(['outcome' => 'absent', 'noteId' => null], $retirement->retire(['externalId' => 'ext-1', 'sync' => true], ['ext-1' => '7']));
		$this->assertSame(['outcome' => 'absent', 'noteId' => null], $retirement->retire(['sync' => true], ['ext-1' => 0]));
		$this->assertSame(['outcome' => 'present', 'noteId' => 7], $retirement->retire(['externalId' => 'ext-1'], ['ext-1' => 7]));
		$this->assertSame(['outcome' => 'present', 'noteId' => 9], $retirement->retire(['externalId' => 'ext-9', 'sync' => true], ['ext-9' => 9]));
	}

	/**
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function testATriggerFiringHoldsItsEventAndContext(): void {
		$firing = new NoteTriggerFiring(event: 'note.edited', context: ['noteId' => '3']);

		$this->assertSame('note.edited', $firing->event);
		$this->assertSame(['noteId' => '3'], $firing->context);
	}
}
