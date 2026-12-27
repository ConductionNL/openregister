<?php

/**
 * OpenRegister PropertyRbacWriteOnlyMethods
 *
 * The write-only methods of PropertyRbacHandler, each a delegation to the write-only rules.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets;

/**
 * Write-only methods of PropertyRbacHandler; uses its `rules` and `logger`.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
 */
trait PropertyRbacWriteOnlyMethods {

	/**
	 * Strip write-only properties from outgoing object data.
	 *
	 * A property declared `writeOnly: true` (standard JSON Schema / OpenAPI
	 * keyword) is a write-only secret: it may be written but is NEVER returned
	 * on read, for ANY caller including admin. This is the correct semantic for
	 * secrets and tokens and is the platform-level answer to openregister#380
	 * (ADR-063 MCP tools have no field projection of their own, so stripping in
	 * OpenRegister's read path makes them inherit the redaction automatically).
	 *
	 * Fail-safe: only opted-in properties are removed; a schema with no
	 * writeOnly property returns the object untouched (backward compatible).
	 * The render path applies this AFTER caller-supplied field/extend selection,
	 * so a caller cannot re-surface a stripped property by naming it.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array $object Object data to filter
	 *
	 * @return array<string, mixed> Object data with write-only properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (strips writeOnly properties for every reader; short-circuits when the schema has none)
	 */
	#[\Override]
	public function stripWriteOnlyProperties(Schema $schema, array $object): array {
		return $this->rules->writeOnly(logger: $this->logger)->strip(schema: $schema, object: $object);
	}//end stripWriteOnlyProperties()

	/**
	 * An audit change set without its writeOnly values; see PropertyAccessInterface.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function stripWriteOnlyChanges(Schema $schema, array $changed): array {
		return (new WriteOnlyChangeSets(writeOnly: $this))->strip(schema: $schema, changed: $changed);
	}//end stripWriteOnlyChanges()

	/**
	 * An audit change set as stored; see PropertyAccessInterface.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function storedWriteOnlyChanges(Schema $schema, array $changed): array {
		return (new WriteOnlyChangeSets(writeOnly: $this))->record(schema: $schema, changed: $changed);
	}//end storedWriteOnlyChanges()

	/**
	 * Collect the declared write-only locations that an incoming update payload OMITS.
	 *
	 * This is the detection half of the save-side preserve rule (openregister#463) —
	 * the exact mirror of stripWriteOnlyProperties(). The strip removes a declared
	 * location from everything going OUT; this reports which declared locations are
	 * missing from what came IN, so the caller can carry the stored value forward
	 * instead of destroying it.
	 *
	 * Why the rule has to exist at all: `writeOnly`'s own semantic ("a client may SEND
	 * this, the server never returns it") tacitly assumes the client re-sends the value.
	 * A client that was never given the value cannot. The natural round-trip — GET the
	 * object, edit one field, PUT it back — therefore re-sends a body with the secret
	 * missing, and PUT semantics (SaveObject::fillMissingSchemaPropertiesWithNull())
	 * nulls every schema property the payload omits. The read boundary was airtight and
	 * the write boundary silently deleted. That is not theoretical: nc-vue's generic
	 * CnFormDialog builds its submit body by spreading the loaded form data and has no
	 * writeOnly awareness at all, so editing ANY field of an OpenConnector Source wiped
	 * its credentials (openconnector#245).
	 *
	 * A top-level `writeOnly: true` property is treated as a single-segment dot-path, so
	 * both declaration surfaces collapse into one uniform rule and cannot drift apart.
	 *
	 * ── absent vs explicit null ──────────────────────────────────────────────────────
	 * ONLY an absent location is preserved. A location present with an explicit `null`
	 * is left exactly as the client sent it and therefore CLEARS the stored secret.
	 * The distinction is deliberate and load-bearing: if absent and explicit-null were
	 * treated alike, preserving the first would make clearing a secret IMPOSSIBLE — the
	 * value could be set and rotated but never removed, which is its own security defect
	 * (a decommissioned credential you cannot delete). Absent is the ACCIDENTAL case (the
	 * client never saw the value); explicit null is an act a client can only perform on
	 * purpose. This also keeps PUT consistent with PATCH, where ObjectsController already
	 * merges the payload over the stored object — so an omitted key is backfilled from
	 * storage and an explicit null overwrites it. Both verbs therefore agree: omit to
	 * keep, send null to clear.
	 *
	 * This MUST be called on the RAW incoming payload, BEFORE SaveObject::setDefaultValues()
	 * runs. That method applies a property's `default` when the key is absent OR null,
	 * which would materialize an omitted key and mask the omission from this check — a
	 * write-only property carrying a `default` would then silently overwrite the stored
	 * secret with its default on every update.
	 *
	 * @param Schema $schema Schema whose write-only declarations apply.
	 * @param array $incoming The raw incoming update payload.
	 *
	 * @return array<int, string> Declared dot-paths absent from the payload (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	#[\Override]
	public function collectOmittedWriteOnlyPaths(Schema $schema, array $incoming): array {
		return $this->rules->writeOnly(logger: $this->logger)->omittedPaths(schema: $schema, incoming: $incoming);
	}//end collectOmittedWriteOnlyPaths()

	/**
	 * Carry stored write-only values forward onto an update payload that omitted them.
	 *
	 * The application half of the save-side preserve rule (openregister#463). Restores
	 * ONLY the declared locations reported absent by collectOmittedWriteOnlyPaths(), read
	 * from the stored object, leaving every other incoming value untouched.
	 *
	 * Restoring the LEAF and never its parent is the whole point of the nested case. The
	 * canonical shape is a Source's `configuration`, an untyped object holding both a
	 * secret (`configuration.authentication.client_secret`) and ordinary operator-editable
	 * settings (`configuration.endpoint`). Carrying the stored `configuration` wholesale
	 * would revert the operator's edits — a data-loss bug traded for a data-loss bug. The
	 * path walk below therefore descends INTO the incoming sub-tree and writes just the
	 * one missing leaf, so a sibling edit in the same object lands normally.
	 *
	 * $stored MUST be the RAW stored object, taken from ObjectEntity::getObject() or a
	 * `_render: false` read. A rendered read is useless here by construction: the render
	 * boundary strips write-only values unconditionally, so a rendered $stored has nothing
	 * to preserve and this method would silently no-op. `_rbac: false` is NOT sufficient —
	 * the writeOnly strip is schema-gated and deliberately ignores `_rbac` (openregister#389,
	 * #460), so an `_rbac: false` read still comes back stripped.
	 *
	 * $stored values are written through VERBATIM. For a property also flagged
	 * `x-openregister-encrypted` the stored value is ciphertext, so this must run AFTER
	 * FieldEncryptionHandler::encryptProperties() — restoring ciphertext before encryption
	 * would double-encrypt it and corrupt the secret beyond recovery.
	 *
	 * @param array            $prepared The prepared update payload, mutated copy returned.
	 * @param OmittedWriteOnly $omitted  The RAW stored object (never a rendered one) and the declared paths absent
	 *                                   from the incoming payload.
	 *
	 * @return array The payload with omitted write-only values carried forward.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	#[\Override]
	public function restoreWriteOnlyValues(array $prepared, OmittedWriteOnly $omitted): array {
		// Nothing stored at a location: the value was never set, so normal PUT semantics apply there.
		return $this->rules->writeOnly(logger: $this->logger)->restore(prepared: $prepared, omitted: $omitted);
	}//end restoreWriteOnlyValues()
}//end trait
