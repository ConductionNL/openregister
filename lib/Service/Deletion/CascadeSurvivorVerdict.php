<?php

/**
 * The verdict on one survivor of a cascade delete: relink it, or why not.
 *
 * A set_null or set_default delete cleared a reference on a survivor. That
 * survivor is relinked only while its field still holds what the delete
 * wrote; a list field gains the uuid back only when it is absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;

/**
 * Decides whether a cascade survivor is relinked.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeSurvivorVerdict {
	/**
	 * Marker for "the field no longer holds what the delete wrote".
	 */
	private const NOT_RELINKABLE = "\0not-relinkable";

	/**
	 * The verdict on a survivor: gone when the entry records no reference, changed when it was deleted since, else as its field allows.
	 *
	 * @param AuditRecordInterface $row    The set_null or set_default entry.
	 * @param ObjectEntity         $object The survivor as it is now.
	 *
	 * @return CascadeVerdict
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function of(AuditRecordInterface $row, ObjectEntity $object): CascadeVerdict {
		$changed  = ($row->getChanged() ?? []);
		$property = (string)($changed['property'] ?? '');
		if ($property === '' || ($changed['previousValue'] ?? null) === null) {
			return new CascadeVerdict(class: CascadeRestoreService::CLASS_GONE, reason: 'the entry does not record the reference', property: $property);
		}

		if ($object->isSoftDeleted() === true) {
			return new CascadeVerdict(class: CascadeRestoreService::CLASS_CHANGED, reason: 'deleted since', property: $property);
		}

		return $this->fieldVerdict(row: $row, object: $object);
	}//end of()

	/**
	 * The verdict on a live survivor's field: relink while it still holds what the delete wrote, else already linked or changed.
	 *
	 * @param AuditRecordInterface $row    The entry; it records the property and the previous value.
	 * @param ObjectEntity         $object The survivor as it is now, not deleted.
	 *
	 * @return CascadeVerdict
	 */
	private function fieldVerdict(AuditRecordInterface $row, ObjectEntity $object): CascadeVerdict {
		$changed  = ($row->getChanged() ?? []);
		$property = (string)$changed['property'];
		$current  = ($object->getObject()[$property] ?? null);
		$relinkTo = $this->relinkValue(row: $row, current: $current);
		if ($relinkTo === self::NOT_RELINKABLE) {
			return $this->notRelinkedVerdict(current: $current, changed: $changed);
		}

		return new CascadeVerdict(
			class: CascadeRestoreService::CLASS_RELINK,
			reason: 'the field still holds what the delete wrote',
			property: $property,
			relinkTo: $relinkTo
		);
	}//end fieldVerdict()

	/**
	 * The verdict on a field that no longer holds what the delete wrote.
	 *
	 * @param mixed                $current The field's value now.
	 * @param array<string, mixed> $changed The entry's record: the property and the previous value.
	 *
	 * @return CascadeVerdict Already linked, or changed.
	 */
	private function notRelinkedVerdict(mixed $current, array $changed): CascadeVerdict {
		[$class, $reason] = $this->notRelinked(current: $current, previous: $changed['previousValue']);

		return new CascadeVerdict(class: $class, reason: $reason, property: (string)$changed['property']);
	}//end notRelinkedVerdict()

	/**
	 * The class and reason of a survivor whose field no longer holds what the delete wrote.
	 *
	 * @param mixed $current  The field's value now.
	 * @param mixed $previous The reference the delete cleared.
	 *
	 * @return array{0: string, 1: string} The class and the reason.
	 */
	private function notRelinked(mixed $current, mixed $previous): array {
		if ($this->alreadyLinked(current: $current, previous: $previous) === true) {
			return [CascadeRestoreService::CLASS_ALREADY, 'the reference is back already'];
		}

		return [CascadeRestoreService::CLASS_CHANGED, 'the field was changed since the delete'];
	}//end notRelinked()

	/**
	 * The value a relink writes, or {@see self::NOT_RELINKABLE}.
	 *
	 * @param AuditRecordInterface $row     The set_null or set_default entry; it records the previous value.
	 * @param mixed                $current The field's value now.
	 *
	 * @return mixed The value to write.
	 */
	private function relinkValue(AuditRecordInterface $row, mixed $current): mixed {
		$changed  = ($row->getChanged() ?? []);
		$previous = $changed['previousValue'];
		if (is_array($current) === true) {
			return $this->relinkIntoList(list: $current, previous: $previous);
		}

		$written = null;
		if ((string)$row->getAction() === CascadeRestoreService::ACTION_SET_DEFAULT) {
			$written = ($changed['defaultValue'] ?? null);
		}

		if ($current === $written) {
			return $previous;
		}

		return self::NOT_RELINKABLE;
	}//end relinkValue()

	/**
	 * A list field with the reference appended, or {@see self::NOT_RELINKABLE} when it holds it already.
	 *
	 * @param array<int|string, mixed> $list     The field's list now.
	 * @param mixed                    $previous The reference the delete took out.
	 *
	 * @return mixed The list to write.
	 */
	private function relinkIntoList(array $list, mixed $previous): mixed {
		if (in_array($previous, $list, true) === true) {
			return self::NOT_RELINKABLE;
		}

		return array_merge(array_values($list), [$previous]);
	}//end relinkIntoList()

	/**
	 * Whether the field already holds the reference the delete took out.
	 *
	 * @param mixed $current  The field's value now.
	 * @param mixed $previous The reference the delete took out.
	 *
	 * @return bool True when nothing is left to put back.
	 */
	private function alreadyLinked(mixed $current, mixed $previous): bool {
		if (is_array($current) === true) {
			return in_array($previous, $current, true);
		}

		return $current === $previous;
	}//end alreadyLinked()
}//end class
