<?php

/**
 * OpenRegister DestructionListDraft
 *
 * The shape of a new destruction list and of one record's entry on it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds a destruction list in review and its entries; stateless.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class DestructionListDraft {
	/**
	 * A destruction list in review, created now.
	 *
	 * @param string                           $createdBy The user (or system) creating it.
	 * @param array<int, array<string, mixed>> $entries   One entry per object.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function inReview(string $createdBy, array $entries): array {
		return [
			'status' => 'in_review',
			'createdBy' => $createdBy,
			'createdAt' => (new DateTime())->format('c'),
			'objects' => $entries,
			'excluded' => [],
			'approvals' => [],
			// The one decision history: destroy, retain and transfer all
			// land here, so the record an auditor reads is one artefact.
			'decisions' => [],
		];
	}//end inReview()

	/**
	 * One object's entry on a new destruction list.
	 *
	 * @param ObjectEntity $object The object to list
	 * @param string       $action What approving the list does to it: destroy or anonymise.
	 *
	 * @return array The entry
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function entry(ObjectEntity $object, string $action): array {
		$retention = $object->getRetention() ?? [];

		return [
			'uuid' => $object->getUuid(),
			// 🔴 NOT `getTitle()`. `ObjectEntity` HAS NO `title` PROPERTY,
			// so Entity's magic accessor threw "title is not a valid
			// attribute" here, uncaught, and took the whole
			// DestructionCheckJob run down with it. Every sweep that got
			// this far therefore failed at list creation, which is a second
			// reason no destruction list was ever produced. `name` is the
			// property that exists.
			'title' => $object->getName() ?? $object->getUuid(),
			'schema' => $object->getSchema(),
			'register' => $object->getRegister(),
			'archiefactiedatum' => $retention['archiefactiedatum'] ?? null,
			'classification' => $retention['classification'] ?? null,
			// What approving the list does to this entry. A list carries
			// records nominated for anonymising beside the ones to destroy,
			// and an approval never destroys an `anonymise` entry.
			'action' => $action,
			'softDeleted' => $object->isSoftDeleted(),
			'wooGepubliceerd' => $this->isWooPublished(object: $object, retention: $retention),
			// Unassigned, said out loud, so a consumer reading a fresh
			// list can see that nobody is accountable for this entry yet.
			'reviewer' => null,
		];
	}//end entry()

	/**
	 * An entry with the linked records its destruction would clash with.
	 *
	 * @param array<string, mixed>                                    $entry The entry.
	 * @param array{conflicts: array<int, mixed>, truncated: bool} $found The conflicts found for it.
	 *
	 * @return array<string, mixed> The entry with linkConflicts and linkConflictsTruncated.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	public function withConflicts(array $entry, array $found): array {
		$entry['linkConflicts']          = $found['conflicts'];
		$entry['linkConflictsTruncated'] = $found['truncated'];
		return $entry;
	}//end withConflicts()

	/**
	 * How many linked-record conflicts a list's entries name together.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries, each with linkConflicts.
	 *
	 * @return int The number of conflicts.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	public function conflictCount(array $entries): int {
		$count = 0;
		foreach ($entries as $entry) {
			$count += count($entry['linkConflicts']);
		}

		return $count;
	}//end conflictCount()

	/**
	 * Whether a record is published under the WOO, from its data or its retention metadata.
	 *
	 * @param ObjectEntity         $object    The record.
	 * @param array<string, mixed> $retention Its retention block.
	 *
	 * @return bool
	 */
	private function isWooPublished(ObjectEntity $object, array $retention): bool {
		$objectData = $object->getObject();

		return ($objectData['woo_gepubliceerd'] ?? false) === true
			|| ($objectData['publicatiestatus'] ?? null) === 'gepubliceerd'
			|| ($retention['wooPublished'] ?? false) === true;
	}//end isWooPublished()
}//end class
