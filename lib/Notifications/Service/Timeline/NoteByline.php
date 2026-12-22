<?php
/**
 * NoteByline: the record payload, author and time of a stored note.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use DateTime;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use Throwable;

/**
 * What a stored note's timeline record carries: its text and audience, its author and its time.
 *
 * The author is the note's account for a user note, `external:<name>` for an author without an
 * account (a colon never occurs in a Nextcloud user id, so it cannot be mistaken for one), and
 * null for any other actor, as for a record the system wrote. The time is the note's own
 * creation time, which a synced note takes from its source.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final class NoteByline {

	/**
	 * The longest author the record keeps.
	 */
	private const AUTHOR_LENGTH = 64;

	/**
	 * Constructor.
	 *
	 * @param string              $objectUuid The object the note is on.
	 * @param array<string,mixed> $note       The note as the notes service returns it.
	 */
	public function __construct(
		public readonly string $objectUuid,
		private readonly array $note,
	) {
	}//end __construct()

	/**
	 * The note's comment id.
	 *
	 * @return integer The id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function commentId(): int {
		return (int)($this->note['id'] ?? 0);
	}//end commentId()

	/**
	 * The record payload: text, comment id, visibility and audience.
	 *
	 * @return array<string,mixed> The payload.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function data(): array {
		$data = [
			'message' => (string)($this->note['message'] ?? ''),
			'commentId' => $this->commentId(),
			'visibility' => ($this->note['visibility'] ?? null),
		];
		if (($this->note['audienceGroups'] ?? []) !== []) {
			$data['audienceGroups'] = $this->note['audienceGroups'];
		}

		return $data;
	}//end data()

	/**
	 * The record's author: the account, the external name with its prefix, or null.
	 *
	 * @return string|null The author.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function author(): ?string {
		$type = (string)($this->note['actorType'] ?? '');
		if ($type === 'users') {
			return (string)($this->note['actorId'] ?? '');
		}

		if ($type !== 'external') {
			return null;
		}

		$name = (string)($this->note['actorDisplayName'] ?? $this->note['actorId'] ?? '');

		return mb_substr(TimelineEntry::EXTERNAL_AUTHOR_PREFIX.$name, 0, self::AUTHOR_LENGTH);
	}//end author()

	/**
	 * The note's creation time, or now when the note carries none that reads.
	 *
	 * @return DateTime The time.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function created(): DateTime {
		try {
			return new DateTime((string)($this->note['createdAt'] ?? 'now'));
		} catch (Throwable) {
			return new DateTime();
		}
	}//end created()
	/**
	 * A record with the note's author and time written onto it.
	 *
	 * @param TimelineEntry $entry The record.
	 *
	 * @return TimelineEntry The same record.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function stamp(TimelineEntry $entry): TimelineEntry {
		$entry->setAuthor($this->author());
		$entry->setCreated($this->created());
		$entry->setUpdated(new DateTime());

		return $entry;
	}//end stamp()
}//end class
