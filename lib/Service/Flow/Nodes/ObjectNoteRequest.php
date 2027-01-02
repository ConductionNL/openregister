<?php

/**
 * OpenRegister ObjectNoteRequest
 *
 * The note one item asks an object-note step for: the object, the text, the visibility, the
 * source link, the source's creation time and the name of an author without an account.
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

use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\IL10N;
use RuntimeException;

/**
 * Renders the note one item asks for from the step configuration.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectStepTarget and NoteSource::fromArray are stateless helpers over their arguments.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteRequest {

	/**
	 * Constructor.
	 *
	 * @param array $config The step configuration.
	 * @param IL10N $l10n   Translations for the refusals.
	 */
	public function __construct(
		private readonly array $config,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The note an item asks for.
	 *
	 * @param array  $json  The item's JSON.
	 * @param string $index The item's position, for the message.
	 *
	 * @return array<string, mixed> `uuid`, `message`, `externalId`, `visibility`, `audienceGroups`, `source`
	 *                              (a NoteSource or null), `deleted`, `createdAt` (a DateTimeImmutable or null), `authorName`
	 *                              `adoptText` (the text adoption matches against, null for the note text) and `noteId`
	 *                              (the note the step names by its own id, or null).
	 *
	 * @throws RuntimeException When the item names no object, the text renders empty or the time does not parse.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function noteOf(array $json, string $index): array {
		$uuid = ObjectStepTarget::uuidOf(json: $json, configured: ($this->config['uuid'] ?? null));
		if ($uuid === '') {
			throw new RuntimeException($this->l10n->t('Item %s names no object for the note: it has no uuid and the step names none.', [$index]));
		}

		$deleted = $this->deletedAtSource(json: $json);
		$message = $this->messageOf(json: $json, uuid: $uuid);
		$source  = $this->sourceOf(json: $json);

		return [
			'uuid' => $uuid, 'message' => $message, 'externalId' => $source?->externalId(), 'source' => $source, 'deleted' => $deleted,
			'createdAt' => $this->createdAt(json: $json), 'authorName' => $this->text(key: 'authorName', json: $json),
			'adoptText' => $this->text(key: 'adoptText', json: $json), 'noteId' => $this->noteIdOf(json: $json),
		] + $this->visibilityOf(json: $json);
	}//end noteOf()

	/**
	 * The note the step names by its own id: a positive number, or null when `noteId` renders empty or is not one.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return int|null The note id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	private function noteIdOf(array $json): ?int {
		$text = $this->text(key: 'noteId', json: $json);
		if ($text === null || ctype_digit(trim($text)) === false || (int) trim($text) <= 0) {
			return null;
		}

		return (int) trim($text);
	}//end noteIdOf()

	/**
	 * The note text; a comment the source deleted may come without one.
	 *
	 * @param array  $json The item's JSON.
	 * @param string $uuid The object, for the message.
	 *
	 * @return string The text, empty only for a deleted comment.
	 *
	 * @throws RuntimeException When the text renders empty for a comment the source still has.
	 */
	private function messageOf(array $json, string $uuid): string {
		$message = $this->text(key: 'message', json: $json);
		if ($message === null && $this->deletedAtSource(json: $json) === false) {
			throw new RuntimeException($this->l10n->t('The note text is empty for object %s.', [$uuid]));
		}

		return (string) $message;
	}//end messageOf()

	/**
	 * Whether the item's `deleted` template renders true: the source deleted the comment.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return bool True for `1`, `true` or `yes`.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
	 */
	private function deletedAtSource(array $json): bool {
		return in_array(strtolower((string) $this->text(key: 'deleted', json: $json)), ['1', 'true', 'yes'], true);
	}//end deletedAtSource()

	/**
	 * The visibility and audience of an item's note: the `visibilityMap` entry for its rendered
	 * `sourceVisibility`, else the step's `visibility` and no audience.
	 *
	 * A map entry is a visibility (`internal`, `public`) or `{visibility, audienceGroups}`.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return array{visibility: ?string, audienceGroups: array<int, string>} The visibility and audience.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function visibilityOf(array $json): array {
		$sourceVisibility = (string) $this->text(key: 'sourceVisibility', json: $json);
		$entry            = ((array) ($this->config['visibilityMap'] ?? []))[$sourceVisibility] ?? ($this->config['visibility'] ?? null);
		if (is_array($entry) === false) {
			return ['visibility' => $entry, 'audienceGroups' => []];
		}

		$groups = array_values(array_filter((array) ($entry['audienceGroups'] ?? []), 'is_string'));

		return ['visibility' => ($entry['visibility'] ?? null), 'audienceGroups' => $groups];
	}//end visibilityOf()

	/**
	 * A configured template rendered against the item; null when it renders empty.
	 *
	 * @param string $key  The config key.
	 * @param array  $json The item's JSON.
	 *
	 * @return string|null The text.
	 */
	private function text(string $key, array $json): ?string {
		$text = ObjectStepTarget::rendered(template: ($this->config[$key] ?? null), json: $json);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()

	/**
	 * The source link the configuration renders for an item, or null for none.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return NoteSource|null The link.
	 */
	private function sourceOf(array $json): ?NoteSource {
		$raw = [
			'system' => $this->text(key: 'sourceSystem', json: $json),
			'externalId' => $this->text(key: 'externalId', json: $json),
			'url' => $this->text(key: 'sourceUrl', json: $json),
			'version' => $this->text(key: 'sourceVersion', json: $json),
			'metadata' => $this->metadataOf(json: $json),
		];

		return NoteSource::fromArray(raw: $raw);
	}//end sourceOf()

	/**
	 * The configured free metadata, each value rendered against the item; empties are left out.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return array<string, string> The metadata.
	 */
	private function metadataOf(array $json): array {
		$metadata = [];
		foreach ((array) ($this->config['metadata'] ?? []) as $key => $template) {
			$metadata[(string) $key] = ObjectStepTarget::rendered(template: $template, json: $json);
		}

		return array_filter($metadata, static fn (string $value): bool => $value !== '');
	}//end metadataOf()

	/**
	 * The source's creation time for an item, or null when none is configured.
	 *
	 * @param array $json The item's JSON.
	 *
	 * @return DateTimeImmutable|null The time.
	 *
	 * @throws RuntimeException When the time does not parse.
	 */
	private function createdAt(array $json): ?DateTimeImmutable {
		$text = $this->text(key: 'createdAt', json: $json);
		if ($text === null) {
			return null;
		}

		try {
			return new DateTimeImmutable($text);
		} catch (Exception) {
			throw new RuntimeException($this->l10n->t('The note time "%s" is not a date.', [$text]));
		}
	}//end createdAt()
}//end class
