<?php

/**
 * NoteJournalExporter — an object's notes as a Markdown or PDF journal sheet.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

/**
 * Writes the notes of one object, oldest first, with author, time and lock state.
 *
 * The notes are the rows NoteService lists (already filtered to what the
 * caller may see). A note's body is Markdown and is written as it is stored;
 * the lines this exporter writes itself (title, author, lock) are flattened to
 * one line so a name cannot open a heading or a list.
 *
 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
 */
class NoteJournalExporter {

	/**
	 * The journal of the notes as Markdown.
	 *
	 * @param string                           $title The object's title for the heading.
	 * @param array<int, array<string, mixed>> $notes The notes as NoteService lists them.
	 *
	 * @return string The Markdown document.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	public function markdown(string $title, array $notes): string {
		$lines = ['# Journal: ' . $this->inline(value: $title), ''];
		$ordered = $this->chronological(notes: $notes);
		if ($ordered === []) {
			$lines[] = '_No notes._';
			$lines[] = '';
		}

		foreach ($ordered as $note) {
			array_push($lines, ...$this->noteLines(note: $note));
		}

		return implode("\n", $lines);
	}//end markdown()

	/**
	 * One note's Markdown lines: its heading, its lock line when locked, and its body.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return array<int, string>
	 */
	private function noteLines(array $note): array {
		$lines = ['## ' . $this->inline(value: (string)($note['createdAt'] ?? '')) . ' — ' . $this->author(note: $note)];
		if (($note['locked'] ?? false) === true) {
			$lines[] = '';
			$lines[] = '_Locked by ' . $this->inline(value: $this->locker(note: $note))
				. ' on ' . $this->inline(value: (string)($note['lockedAt'] ?? '')) . '_';
		}

		$lines[] = '';
		$lines[] = rtrim((string)($note['message'] ?? ''));
		$lines[] = '';
		return $lines;
	}//end noteLines()

	/**
	 * The journal of the notes as a table for the PDF journal sheet.
	 *
	 * One row per note, oldest first: when, by whom, its lock state and its
	 * body. The body is printed whole, as the plain Markdown it is stored as;
	 * the PDF section escapes every cell.
	 *
	 * @param string                           $title The object's title for the heading.
	 * @param array<int, array<string, mixed>> $notes The notes as NoteService lists them.
	 *
	 * @return array{title: string, columns: array<string, string>, rows: array<int, array<string, string>>, wholeCells: bool} The sheet's table,
	 *                      as the PDF table renderer takes it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	public function table(string $title, array $notes): array {
		return [
			'title'      => 'Journal: ' . trim($title),
			'columns'    => ['time' => 'Time', 'author' => 'Author', 'lock' => 'Lock', 'message' => 'Note'],
			'rows'       => array_map(fn (array $note): array => $this->row(note: $note), $this->chronological(notes: $notes)),
			'wholeCells' => true,
		];
	}//end table()

	/**
	 * One note as a journal row.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return array{time: string, author: string, lock: string, message: string}
	 */
	private function row(array $note): array {
		return [
			'time'    => (string)($note['createdAt'] ?? ''),
			'author'  => $this->plainAuthor(note: $note),
			'lock'    => $this->lockState(note: $note),
			'message' => rtrim((string)($note['message'] ?? '')),
		];
	}//end row()

	/**
	 * Who locked a note and when, or an empty string for an open note.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return string The lock state.
	 */
	private function lockState(array $note): string {
		if (($note['locked'] ?? false) !== true) {
			return '';
		}

		return 'Locked by ' . $this->locker(note: $note) . ' on ' . (string)($note['lockedAt'] ?? '');
	}//end lockState()

	/**
	 * The author's display name, else the user id, unescaped.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return string The name.
	 */
	private function plainAuthor(array $note): string {
		$name = trim((string)($note['actorDisplayName'] ?? ''));
		if ($name === '') {
			$name = (string)($note['actorId'] ?? '');
		}

		return $name;
	}//end plainAuthor()

	/**
	 * The notes oldest first; notes created at the same time keep their id order.
	 *
	 * @param array<int, array<string, mixed>> $notes The notes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function chronological(array $notes): array {
		$notes = array_values(array_filter($notes, 'is_array'));
		usort(
			$notes,
			static function (array $left, array $right): int {
				$byTime = strtotime((string)($left['createdAt'] ?? '')) <=> strtotime((string)($right['createdAt'] ?? ''));
				if ($byTime !== 0) {
					return $byTime;
				}

				return (int)($left['id'] ?? 0) <=> (int)($right['id'] ?? 0);
			}
		);

		return $notes;
	}//end chronological()

	/**
	 * The author's display name, else their id.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return string
	 */
	private function author(array $note): string {
		return $this->inline(value: $this->plainAuthor(note: $note));
	}//end author()

	/**
	 * Who locked the note: their display name, else their id.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return string
	 */
	private function locker(array $note): string {
		$name = trim((string)($note['lockedByDisplayName'] ?? ''));
		if ($name === '') {
			$name = (string)($note['lockedBy'] ?? '');
		}

		return $name;
	}//end locker()

	/**
	 * A value on one line, with the characters that would start Markdown structure escaped.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function inline(string $value): string {
		$value = trim((string)preg_replace('/\s+/u', ' ', $value));

		return (string)preg_replace('/([\\\\`*_\[\]#<>|])/', '\\\\$1', $value);
	}//end inline()
}//end class
