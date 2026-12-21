<?php

/**
 * OpenRegister change gate field diff
 *
 * The fields a gated write changes against the stored record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The fields a gated write changes against the stored record; a removed field changes to null.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final class ChangeGateFieldDiff
{
	/**
	 * The fields a write changes against the stored object; a removed field changes to null.
	 *
	 * @param ObjectEntity      $written The object as it would be stored.
	 * @param ObjectEntity|null $stored  The stored object, null for a create.
	 *
	 * @return array<string, mixed> The changed fields and their new values.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function changedFields(ObjectEntity $written, ?ObjectEntity $stored): array {
		return $this->fieldDiff(new: $this->dataOf(object: $written), old: $this->storedDataOf(stored: $stored));
	}//end changedFields()

	/**
	 * The stored object's data, or none for a create.
	 *
	 * @param ObjectEntity|null $stored The stored object.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function storedDataOf(?ObjectEntity $stored): array {
		if ($stored === null) {
			return [];
		}

		return $this->dataOf(object: $stored);
	}//end storedDataOf()

	/**
	 * The fields that differ between two data sets; a removed field changes to null.
	 *
	 * @param array<string, mixed> $new The data as written.
	 * @param array<string, mixed> $old The data as stored.
	 *
	 * @return array<string, mixed> The changed fields and their new values.
	 */
	private function fieldDiff(array $new, array $old): array {
		$changes = [];
		foreach ($new as $field => $value) {
			if (array_key_exists($field, $old) === false || $old[$field] !== $value) {
				$changes[$field] = $value;
			}
		}

		foreach (array_keys(array_diff_key($old, $new)) as $field) {
			$changes[$field] = null;
		}

		return $changes;
	}//end fieldDiff()

	/**
	 * An object's own data, without metadata and identifiers.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function dataOf(ObjectEntity $object): array {
		$data = $object->getObject();

		$own = [];
		foreach ($data as $field => $value) {
			$field = (string)$field;
			if ($field === '' || $field[0] === '@' || in_array($field, ['id', 'uuid'], true) === true) {
				continue;
			}

			$own[$field] = $value;
		}

		return $own;
	}//end dataOf()
}//end class
