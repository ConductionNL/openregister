<?php

/**
 * LinkSubjects — the item's object the link step works on.
 *
 * Reads the subject from the item and the object behind it as a lookup.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Which object an item is, and that object read back as a lookup.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */
final class LinkSubjects {

	/**
	 * Constructor.
	 *
	 * @param IL10N               $l10n    Translations.
	 * @param LookupReadInterface $lookups Labels the source read as a lookup.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly LookupReadInterface $lookups,
	) {
	}//end __construct()

	/**
	 * The uuid, register and schema of the object an item is about.
	 *
	 * @param array<string, mixed> $json The item's record.
	 *
	 * @return array{uuid: string, register: string, schema: string} The subject.
	 *
	 * @throws RuntimeException When the item names no object.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	public function subjectOf(array $json): array {
		$self = (array)($json['@self'] ?? []);
		$uuid = $this->uuidOf(json: $json, self: $self);
		if ($uuid === '') {
			throw new RuntimeException($this->l10n->t('The link step could not tell which object the item is.'));
		}

		return [
			'uuid' => $uuid,
			'register' => (string)($self['register'] ?? ''),
			'schema' => (string)($self['schema'] ?? ''),
		];
	}//end subjectOf()

	/**
	 * The item's uuid: its `uuid`, else its `@self` id, else its `id`; blank when none.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param array<string, mixed> $self The record's `@self` block.
	 *
	 * @return string
	 */
	private function uuidOf(array $json, array $self): string {
		return trim((string)($json['uuid'] ?? ($self['id'] ?? ($json['id'] ?? ''))));
	}//end uuidOf()

	/**
	 * The item's object, looked up to write back to.
	 *
	 * @param array<string, mixed>      $json    The item's record.
	 * @param ObjectOperationsInterface $objects The object read path.
	 *
	 * @return ObjectEntity The object to link from.
	 *
	 * @throws RuntimeException When the object no longer exists.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	public function sourceOf(array $json, ObjectOperationsInterface $objects): ObjectEntity {
		$subject = $this->subjectOf(json: $json);
		// A lookup to write back to, not a person opening the object.
		$source = $this->lookups->asLookup(fn () => $objects->find(id: $subject['uuid']));
		if ($source === null) {
			throw new RuntimeException($this->l10n->t('The object to link to no longer exists.'));
		}

		return $source;
	}//end sourceOf()
}//end class
