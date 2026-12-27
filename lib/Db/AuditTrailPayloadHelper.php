<?php

/**
 * OpenRegister Audit Trail Payload Helper
 *
 * This file contains dependency-free helper routines extracted from
 * AuditTrailMapper for building and reverting audit-trail payloads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;

/**
 * Dependency-free helpers for audit-trail payload conversion and reversion.
 *
 * These routines were extracted verbatim from {@see AuditTrailMapper} to keep
 * that class below the method-count threshold. They hold no state and take no
 * dependencies, so the mapper instantiates one directly.
 *
 * @package OCA\OpenRegister\Db
 */
class AuditTrailPayloadHelper {

	/**
	 * Largest a single `changed` property value may be, in bytes.
	 *
	 * 64 KB is far above any real field-level change and far below the 62 MB
	 * single entry measured on the dev instance. An audit trail records THAT a
	 * property changed and by whom; storing a multi-megabyte copy of the value
	 * is a backup of the object filed under a different name.
	 *
	 * @var integer
	 */
	private const MAX_CHANGED_VALUE_BYTES = 65536;


	/**
	 * Convert an entity property value to its database representation.
	 *
	 * Mirrors the conversions QBMapper::insert() applies through parameter
	 * types: json fields are json_encode'd and datetime fields are formatted
	 * with the platform datetime format (`Y-m-d H:i:s`).
	 *
	 * @param mixed $value The property value
	 * @param string $type The declared entity field type
	 *
	 * @return mixed The database-ready value
	 */
	public function toDatabaseValue(mixed $value, string $type): mixed {
		if ($value === null) {
			return null;
		}

		if ($type === 'json') {
			return json_encode($value);
		}

		return $this->toScalarDatabaseValue(value: $value, type: $type);
	}//end toDatabaseValue()

	/**
	 * A non-null, non-json value in its database form: datetimes formatted, booleans as int.
	 *
	 * @param mixed  $value The property value.
	 * @param string $type  The declared entity field type.
	 *
	 * @return mixed The database-ready value.
	 */
	private function toScalarDatabaseValue(mixed $value, string $type): mixed {
		if ($type === 'datetime' && $value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}

		if ($type === 'boolean' || $type === 'bool') {
			return (int)$value;
		}

		return $value;
	}//end toScalarDatabaseValue()

	/**
	 * Check if a string is a semantic version
	 *
	 * @param string $version The version string to check
	 *
	 * @return bool True if string is a semantic version
	 */
	public function isSemanticVersion(string $version): bool {
		return (preg_match('/^\d+\.\d+\.\d+$/', $version) === 1);
	}//end isSemanticVersion()

	/**
	 * Undo one audit trail entry on an object's data
	 *
	 * The change set is keyed by the object's data properties (it is a diff of
	 * two `jsonSerialize()` outputs), so the old values go back into the data,
	 * not onto entity properties: a reflection write to a property called
	 * `title` threw on every revert (#4161). A property the entry added (old
	 * value null) is removed again. The `@self` metadata and the top-level `id`
	 * are not data and are left alone, and a create entry is never undone,
	 * since that would empty the object instead of restoring a state of it.
	 *
	 * @param ObjectEntity $object The object to apply reversions to
	 * @param AuditTrail   $audit  The audit trail entry
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function revertChanges(ObjectEntity $object, AuditTrail $audit): void {
		$changes = $audit->getChanged();
		if ($audit->getAction() === 'create') {
			return;
		}

		$object->setObject($this->revertedData(data: $object->getObject(), changes: $changes));
	}//end revertChanges()

	/**
	 * The object data with every revertible change undone: a field that was added is removed,
	 * any other gets its old value back.
	 *
	 * @param array<string, mixed> $data    The object data.
	 * @param array<string, mixed> $changes The audit entry's change set.
	 *
	 * @return array<string, mixed> The reverted data.
	 */
	private function revertedData(array $data, array $changes): array {
		$withheld = self::writeOnlyRoots(changes: $changes);
		foreach ($changes as $field => $change) {
			if ($this->isRevertible(field: $field, change: $change) === true
				&& self::holdsWriteOnly(field: (string)$field, change: $change, withheld: $withheld) === false
			) {
				$data = self::withOldValue(data: $data, field: (string)$field, old: $change['old']);
			}
		}

		return $data;
	}//end revertedData()

	/**
	 * Whether a change stands for a writeOnly value, which the entry does not store
	 * and a revert therefore cannot put back.
	 *
	 * @param string       $field    The changed field.
	 * @param mixed        $change   The change entry.
	 * @param list<string> $withheld The properties holding a changed nested writeOnly path.
	 *
	 * @return bool True when the field is left as it is.
	 */
	private static function holdsWriteOnly(string $field, mixed $change, array $withheld): bool {
		return in_array($field, $withheld, true) === true || self::isWriteOnlyMarker(change: $change) === true;
	}//end holdsWriteOnly()

	/**
	 * The data with one field set back to its old value; removed when the old value was null.
	 *
	 * @param array<string, mixed> $data  The object data.
	 * @param string               $field The field.
	 * @param mixed                $old   The recorded old value.
	 *
	 * @return array<string, mixed> The data.
	 */
	private static function withOldValue(array $data, string $field, mixed $old): array {
		if ($old === null) {
			unset($data[$field]);
			return $data;
		}

		$data[$field] = $old;

		return $data;
	}//end withOldValue()

	/**
	 * The properties holding a declared nested writeOnly path the entry recorded as changed.
	 *
	 * @param array<string, mixed> $changes The audit entry's change set.
	 *
	 * @return list<string> The top-level property names.
	 */
	private static function writeOnlyRoots(array $changes): array {
		$roots = [];
		$paths = $changes[PropertyAccessInterface::WRITE_ONLY_CHANGED_PATHS] ?? [];
		if (is_array($paths) === false) {
			return $roots;
		}

		foreach ($paths as $path) {
			$roots[] = explode('.', (string)$path)[0];
		}

		return $roots;
	}//end writeOnlyRoots()

	/**
	 * Whether a change entry holds the stored-form marker in place of a writeOnly value.
	 *
	 * @param mixed $change The change entry.
	 *
	 * @return bool True when the old value is the marker.
	 */
	private static function isWriteOnlyMarker(mixed $change): bool {
		return is_array($change) === true && ($change['old'] ?? null) === PropertyAccessInterface::WRITE_ONLY_MARKER;
	}//end isWriteOnlyMarker()

	/**
	 * Whether one change-set entry is a data property with a recorded old value.
	 *
	 * @param int|string $field  The changed property.
	 * @param mixed      $change The change entry.
	 *
	 * @return bool True when the entry can be reverted.
	 */
	private function isRevertible(int|string $field, mixed $change): bool {
		return $field !== '@self' && $field !== 'id' && is_array($change) === true
			&& array_key_exists('old', $change) === true;
	}//end isRevertible()

	/**
	 * Bound what a single audit entry's `changed` payload may hold.
	 *
	 * MEASURED 2026-08-14: `oc_openregister_audit_trails` was 3,404 MB — 28% of
	 * a 12 GB database — and ONE row's `changed` payload was **61,910,691 bytes**.
	 * A 62 MB audit entry is a copy of an object, not a record of a change, and
	 * it is charged to every backup, every replica and every TOAST read.
	 *
	 * A per-property value over the threshold is replaced by a descriptor
	 * recording what was elided and how large it was, so the entry still says
	 * THAT the property changed and roughly how much — only the bytes go. The
	 * property list, the action, the actor and the hash chain are untouched,
	 * which is what an audit trail is actually for.
	 *
	 * ⚠️ Retention alone does not solve this: {@see AuditTrailMapper::clearLogs()} only prunes rows
	 * that have EXPIRED, so an unexpired 62 MB row sits there for its full
	 * retention period regardless.
	 *
	 * @param array|null $changed The changed-properties map.
	 *
	 * @return array|null The map with oversized values replaced by descriptors.
	 */
	public function capChangedPayload(?array $changed): ?array {
		if ($changed === null) {
			return null;
		}

		return $this->elideOversizedValues(changed: $changed);
	}//end capChangedPayload()

	/**
	 * Replace each property value whose JSON is over the ceiling by a descriptor.
	 *
	 * @param array $changed The changed-properties map.
	 *
	 * @return array The map with oversized values replaced.
	 */
	private function elideOversizedValues(array $changed): array {
		foreach ($changed as $property => $value) {
			$encoded = json_encode($value);
			if ($encoded === false || strlen($encoded) <= self::MAX_CHANGED_VALUE_BYTES) {
				continue;
			}

			$changed[$property] = [
				'elided' => true,
				'reason' => 'value exceeded the ' . self::MAX_CHANGED_VALUE_BYTES
					. '-byte audit payload ceiling',
				'bytes' => strlen($encoded),
			];
		}

		return $changed;
	}//end elideOversizedValues()

}//end class
