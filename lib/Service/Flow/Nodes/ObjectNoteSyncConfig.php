<?php

/**
 * OpenRegister ObjectNoteSyncConfig
 *
 * The sync settings of an object-note step: visibility, its map, adoption, author handling
 * and metadata, checked before the step runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Checks and reads the sync settings of an object-note step.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteSyncConfig {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the refusals.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Refuse sync settings the run could not act on.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a sync setting cannot be run.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function validate(array $config): void {
		if (isset($config['visibility']) === true && in_array($config['visibility'], ObjectNoteNode::VISIBILITIES, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"visibility" is one of: %s.', [implode(', ', ObjectNoteNode::VISIBILITIES)]));
		}

		if (in_array(($config['unknownAuthor'] ?? 'refuse'), ObjectNoteNode::UNKNOWN_AUTHOR, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"unknownAuthor" is one of: %s.', [implode(', ', ObjectNoteNode::UNKNOWN_AUTHOR)]));
		}

		$this->validateVisibilityMap(map: (array) ($config['visibilityMap'] ?? []));
		$this->validateAdopt(config: $config);
		$this->validateSync(config: $config);
		$this->validateNoteId(config: $config);
		if (is_array($config['metadata'] ?? []) === false) {
			throw new UnexpectedValueException($this->l10n->t('"metadata" is a map of names to templates.'));
		}
	}//end validate()

	/**
	 * Refuse a visibility map entry that names no note visibility.
	 *
	 * @param array $map Source visibility => visibility, or => `{visibility, audienceGroups}`.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When an entry names none.
	 */
	private function validateVisibilityMap(array $map): void {
		foreach ($map as $entry) {
			$visibility = ($entry['visibility'] ?? $entry);
			if (in_array($visibility, ObjectNoteNode::VISIBILITIES, true) === false) {
				throw new UnexpectedValueException($this->l10n->t('Each "visibilityMap" entry is one of: %s.', [implode(', ', ObjectNoteNode::VISIBILITIES)]));
			}
		}
	}//end validateVisibilityMap()

	/**
	 * Refuse an `adopt` setting other than true or `only`, and adoption without dedupe by source id.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When adoption cannot be run.
	 */
	private function validateAdopt(array $config): void {
		$adopt = $this->adoptMode(config: $config);
		if ($adopt === null) {
			throw new UnexpectedValueException($this->l10n->t('"adopt" is true, false or "only".'));
		}

		if ($adopt !== false && $this->dedupesBySource(config: $config) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A note step that adopts existing notes skips by source id: set "dedupe" to "externalId" or "noteId".')
			);
		}
	}//end validateAdopt()

	/**
	 * Refuse a `sync` that is not a boolean, or one without skipping by source id.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the note step cannot sync.
	 */
	private function validateSync(array $config): void {
		$sync = ($config['sync'] ?? false);
		if (is_bool($sync) === false) {
			throw new UnexpectedValueException($this->l10n->t('"sync" is true or false.'));
		}

		if ($sync === true && $this->dedupesBySource(config: $config) === false) {
			throw new UnexpectedValueException($this->l10n->t('A note step that syncs notes skips by source id: set "dedupe" to "externalId" or "noteId".'));
		}
	}//end validateSync()

	/**
	 * Refuse `dedupe: noteId` without a `noteId` key (the key may render empty, which creates the note).
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the step cannot name its note.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	private function validateNoteId(array $config): void {
		if (($config['dedupe'] ?? 'none') === ObjectNoteById::MODE && array_key_exists('noteId', $config) === false) {
			throw new UnexpectedValueException($this->l10n->t('A note step that skips by note id needs "noteId" (it may render empty).'));
		}
	}//end validateNoteId()

	/**
	 * Whether the step finds its note again: by its source id, or by the note id it names.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return bool True for `dedupe` externalId or noteId.
	 */
	private function dedupesBySource(array $config): bool {
		return in_array(($config['dedupe'] ?? 'none'), ['externalId', ObjectNoteById::MODE], true);
	}//end dedupesBySource()

	/**
	 * The adoption mode a configuration asks for: true, `only`, false, or null for none of these.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return bool|string|null The mode.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function adoptMode(array $config): bool|string|null {
		$adopt = ($config['adopt'] ?? false);

		return match (true) {
			in_array($adopt, [true, '1', 'true'], true) => true,
			$adopt === 'only' => 'only',
			in_array($adopt, [false, '', '0', 'false', null], true) => false,
			default => null,
		};
	}//end adoptMode()
}//end class
