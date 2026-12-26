<?php

/**
 * OpenRegister LinkedRecordUuids
 *
 * The uuids a linked record names, for the linked-retention conflict check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The uuids a linked record names: its relations column, and the values of the
 * fields a referencing schema found it through.
 *
 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
 */
final class LinkedRecordUuids {

	/**
	 * The uuids a record found for a referencing schema points at.
	 *
	 * The batched query selects the record BY the referencing fields, and the
	 * record it hands back does not always carry its relations column (a
	 * magic-table row hydrated by that query comes back with it empty), so the
	 * values of those same fields are read as well as the relations. Without
	 * them a decision found because its `zaak` names the case was then matched
	 * to no entry, and the list showed no conflict.
	 *
	 * @param ObjectEntity      $linked The record the query returned.
	 * @param ReferencingSchema $source The schema and the fields it was found through.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	public function pointedAt(ObjectEntity $linked, ReferencingSchema $source): array {
		$uuids = array_fill_keys($this->relationUuids(object: $linked), true);
		$data  = $linked->getObject();
		foreach ([$source->fieldName, ...$source->additionalFieldNames] as $field) {
			foreach ((array) ($data[$field] ?? []) as $value) {
				$uuid = $this->referencedUuid(value: $value);
				if ($uuid !== null) {
					$uuids[$uuid] = true;
				}
			}
		}

		return array_keys($uuids);
	}//end pointedAt()

	/**
	 * The uuid one field value references: the value itself, or the `uuid` or `id` of an object.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string|null The uuid, or null when the value names none.
	 */
	private function referencedUuid(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['uuid'] ?? $value['id'] ?? null);
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end referencedUuid()

	/**
	 * The uuids an object's relations column holds.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	public function relationUuids(ObjectEntity $object): array {
		$uuids = [];
		foreach (($object->getRelations() ?? []) as $value) {
			foreach ((array) $value as $uuid) {
				if (is_string($uuid) === true && $uuid !== '') {
					$uuids[$uuid] = true;
				}
			}
		}

		return array_keys($uuids);
	}//end relationUuids()
}//end class
