<?php

/**
 * Masks explicit-reveal values in audit-trail entries, for every reader.
 *
 * The administrator's trail lists (`/api/audit-trails` and an object's logs
 * for an administrator) answer the stored change sets. An explicit-reveal
 * value in them (a BSN in `changed.old/new`) reads masked there too, so the
 * rule "shown only through the logged reveal" holds for administrators.
 * A writeOnly value is removed from them altogether, as on the object read:
 * writeOnly applies to every reader, administrators included.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use JsonSerializable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use Throwable;

/**
 * Masks the change sets of audit entries by each entry's schema.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
class ExplicitRevealTrailMasker implements ExplicitRevealTrailMaskerInterface {

	/**
	 * Schemas already read, by id; null when it could not be read.
	 *
	 * @var array<string, Schema|null>
	 */
	private array $schemas = [];

	/**
	 * Removes writeOnly values from a change set.
	 *
	 * @var WriteOnlyChangeSets
	 */
	private readonly WriteOnlyChangeSets $writeOnlyChanges;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemaMapper Reads an entry's schema.
	 * @param PropertyAccessInterface $properties   The object read's writeOnly strip.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		PropertyAccessInterface $properties,
	) {
		$this->writeOnlyChanges = new WriteOnlyChangeSets(writeOnly: $properties);
	}//end __construct()

	/**
	 * The entries as arrays, their explicit-reveal values masked.
	 *
	 * @param array<int, mixed> $entries Audit entries (AuditTrail entities or arrays).
	 *
	 * @return array<int, mixed> The entries.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function mask(array $entries): array {
		// One read for every schema schemaOf() finds below.
		$this->schemaMapper->preloadUnfiltered(ids: $this->unreadSchemaIdsOf(entries: $entries));
		foreach ($entries as $key => $entry) {
			$row = $this->maskedRow(entry: $entry);
			if ($row !== null) {
				$entries[$key] = $row;
			}
		}

		return $entries;
	}//end mask()

	/**
	 * The numeric schema ids the entries name that schemaOf() has not read yet, each once.
	 *
	 * @param array<int, mixed> $entries Audit entries (AuditTrail entities or arrays).
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private function unreadSchemaIdsOf(array $entries): array {
		$ids = [];
		foreach ($entries as $entry) {
			$schemaId = null;
			if ($entry instanceof AuditRecordInterface) {
				$schemaId = $entry->getSchema();
			} else if (is_array($entry) === true) {
				$schemaId = ($entry['schema'] ?? null);
			}

			if (is_numeric($schemaId) === true && array_key_exists((string)$schemaId, $this->schemas) === false) {
				$ids[(int)$schemaId] = (int)$schemaId;
			}
		}

		return array_values($ids);
	}//end unreadSchemaIdsOf()

	/**
	 * One entry as an array with its explicit-reveal values masked, or null when it is left as it is.
	 *
	 * @param mixed $entry An AuditTrail entity or an array.
	 *
	 * @return array<string, mixed>|null The masked row.
	 */
	private function maskedRow(mixed $entry): ?array {
		$row = self::rowOf(entry: $entry);
		if (is_array($row) === false || self::isAdministrativeChange(row: $row) === true) {
			return null;
		}

		$changed = self::changesOf(row: $row);
		if (is_array($changed) === false) {
			return null;
		}

		return $this->rowMaskedBySchema(row: $row, changed: $changed);
	}//end maskedRow()

	/**
	 * Whether the row records an administrative change: a definition or a token, not a record.
	 *
	 * A settings change (`settings.*`) names an app and a setting, and its
	 * secret values were masked when it was written (`x-openregister-secret`,
	 * settings-change-audit 1.2). A schema, register or organisation change
	 * (`schema.*`, `register.*`, `organisation.*`) carries the definition's
	 * slug, title and changed paths, and an API token change (`api-token.*`)
	 * carries the token's name and owner, never its value. None of them holds a
	 * record's field values, which is all explicit-reveal masks. Masking such a
	 * row as a schema-less object row would hide which definition or token
	 * changed: a deleted schema's own entry read `*****` for its slug.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/tasks.md
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-changes-to-authorisation-rules-api-tokens-and-record-types-are-on-the-audit-trail
	 */
	private static function isAdministrativeChange(array $row): bool {
		$action = ($row['action'] ?? null);
		if (is_string($action) === false) {
			return false;
		}

		return AuditCategory::forAction(action: $action) === AuditCategory::ADMINISTRATIVE
			|| str_starts_with($action, 'api-token.') === true;
	}//end isAdministrativeChange()

	/**
	 * The entry as its serialised form when it is an entity, else as it is.
	 *
	 * @param mixed $entry An AuditTrail entity or an array.
	 *
	 * @return mixed The row.
	 */
	private static function rowOf(mixed $entry): mixed {
		if ($entry instanceof JsonSerializable) {
			return $entry->jsonSerialize();
		}

		return $entry;
	}//end rowOf()

	/**
	 * The row with its change set masked by its schema, or null when the schema masks nothing.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $changed The decoded change set.
	 *
	 * @return array<string, mixed>|null The masked row.
	 */
	private function rowMaskedBySchema(array $row, array $changed): ?array {
		$masked = $this->maskChanged(schemaId: ($row['schema'] ?? null), changed: $changed);
		if ($masked === null) {
			return null;
		}

		return self::withChanges(row: $row, masked: $masked);
	}//end rowMaskedBySchema()

	/**
	 * The row's change set, decoded when it is JSON text.
	 *
	 * A raw database row carries `changed` as its JSON text.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return mixed The change set.
	 */
	private static function changesOf(array $row): mixed {
		$changed = $row['changed'] ?? null;
		if (is_string($changed) === true) {
			return json_decode($changed, true);
		}

		return $changed;
	}//end changesOf()

	/**
	 * The row with its masked change set, encoded again when it came as JSON text.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param array<string, mixed> $masked The masked change set.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function withChanges(array $row, array $masked): array {
		$encoded = is_string($row['changed'] ?? null);
		$row['changed'] = $masked;
		if ($encoded === true) {
			$row['changed'] = json_encode($masked);
		}

		return $row;
	}//end withChanges()

	/**
	 * One change set, masked by its schema: writeOnly values removed and
	 * explicit-reveal values masked; null when the schema has neither (the
	 * entry is left as it is).
	 *
	 * @param mixed                $schemaId The entry's schema id.
	 * @param array<string, mixed> $changed  The change set.
	 *
	 * @return array<string, mixed>|null
	 */
	private function maskChanged(mixed $schemaId, array $changed): ?array {
		$schema = $this->schemaOf(id: $schemaId);
		if ($schema === null) {
			// No schema named, or one that can no longer be read (deleted,
			// bad id): which values were explicit-reveal is unknown, so
			// mask them all.
			return self::maskEveryChange(changed: $changed);
		}

		return $this->maskedBySchema(schema: $schema, changed: $changed);
	}//end maskChanged()

	/**
	 * One change set of a readable schema: writeOnly values removed, explicit-reveal
	 * values masked; null when the schema has neither.
	 *
	 * @param Schema               $schema  The entry's schema.
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return array<string, mixed>|null
	 */
	private function maskedBySchema(Schema $schema, array $changed): ?array {
		$writeOnly = WriteOnlyChangeSets::declares(schema: $schema);
		$explicit  = ExplicitRevealRules::explicitProperties(schema: $schema) !== [];
		if ($writeOnly === false && $explicit === false) {
			return null;
		}

		if ($writeOnly === true) {
			$changed = $this->writeOnlyChanges->strip(schema: $schema, changed: $changed);
		}

		if ($explicit === true) {
			$changed = ExplicitRevealRules::maskChanges(schema: $schema, changed: $changed);
		}

		return $changed;
	}//end maskedBySchema()

	/**
	 * Mask every value of a change set: `{prop: {old, new}}` or `{prop: value}`.
	 *
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return array<string, mixed> The change set, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function maskEveryChange(array $changed): array {
		foreach ($changed as $name => $change) {
			$changed[$name] = ExplicitRevealChangeMask::maskChange(change: $change);
		}

		return $changed;
	}//end maskEveryChange()

	/**
	 * The schema with this id, read once.
	 *
	 * @param mixed $id The schema id.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(mixed $id): ?Schema {
		if (is_scalar($id) === false || (string)$id === '') {
			return null;
		}

		$key = (string)$id;
		if (array_key_exists($key, $this->schemas) === false) {
			try {
				$this->schemas[$key] = $this->schemaMapper->find(id: $key, _rbac: false, _multitenancy: false);
			} catch (Throwable) {
				$this->schemas[$key] = null;
			}
		}

		return $this->schemas[$key];
	}//end schemaOf()
}//end class
