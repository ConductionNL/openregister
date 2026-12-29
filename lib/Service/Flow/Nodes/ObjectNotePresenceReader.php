<?php

/**
 * Reads the notes an object already has into the record the posting dedupes against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;

/**
 * Lists every note of an object, page by page, and records its text, source id or, for a
 * note without a source id, the id and text that adoption needs.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNotePresenceReader {

	/**
	 * Notes read per page when the existing notes are listed.
	 *
	 * @var integer
	 */
	private const PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $notes      Lists the notes an object has.
	 * @param ObjectNoteRetirement $retirement Told about every note that carries a source id.
	 */
	public function __construct(
		private readonly NoteServiceInterface $notes,
		private readonly ObjectNoteRetirement $retirement,
	) {
	}//end __construct()

	/**
	 * Read every note on an object, page by page, into the dedupe record.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return array{ids: array<string, int>, messages: array<string, int>, unlinked: array<int, string>,
	 *     texts: array<int, string>} What the object already carries.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function read(string $uuid): array {
		$present = ['ids' => [], 'messages' => [], 'unlinked' => [], 'texts' => []];
		$offset  = 0;
		do {
			$query = new ObjectNotesQuery(objectUuid: $uuid, page: new ListQuery(limit: self::PAGE, offset: $offset));
			$page  = array_values($this->notes->listNotes(query: $query));
			foreach ($page as $existing) {
				$present = $this->recorded(present: $present, existing: $existing);
			}

			$offset += self::PAGE;
			$full    = (count($page) === self::PAGE);
		} while ($full === true);

		return $present;
	}//end read()

	/**
	 * What is there, with one more existing note counted.
	 *
	 * @param array<string, array<array-key, mixed>> $present  What is there so far: ids, messages, unlinked and texts.
	 * @param array<string, mixed>                  $existing The existing note.
	 *
	 * @return array{ids: array<string, int>, messages: array<string, int>, unlinked: array<int, string>, texts: array<int, string>} What is there.
	 */
	private function recorded(array $present, array $existing): array {
		$message = (string)($existing['message'] ?? '');
		$noteId  = (int)($existing['id'] ?? 0);
		$present['messages'][$message] = (($present['messages'][$message] ?? 0) + 1);
		$present['texts'][$noteId]     = $message;
		if (is_string($existing['externalId'] ?? null) === true) {
			$present['ids'][$existing['externalId']] = $noteId;
			$this->retirement->remember(existing: $existing);
			return $present;
		}

		$present['unlinked'][$noteId] = $message;

		return $present;
	}//end recorded()
}//end class
