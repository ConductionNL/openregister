<?php

/**
 * WriteOnlyPropertiesInterface: one role of PropertyRbacHandlerInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ProtectedCarryForward;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;

/**
 * Write-only and protected properties: strip them from a read, find what an update omits, and restore the stored values.
 *
 * A role of {@see \OCA\OpenRegister\Service\PropertyRbacHandlerInterface}, which extends it.
 */
interface WriteOnlyPropertiesInterface {

	/**
	 * The object without its write-only properties and paths, for every reader.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array  $object Object data to filter
	 *
	 * @return array Object data with write-only properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (strips writeOnly properties for every reader; short-circuits when the schema has none)
	 */
	public function stripWriteOnlyProperties(Schema $schema, array $object): array;

	/**
	 * An audit change set without its writeOnly values, as every reader gets it.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function stripWriteOnlyChanges(Schema $schema, array $changed): array;

	/**
	 * An audit change set as it is stored: a marker in place of every writeOnly value.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function storedWriteOnlyChanges(Schema $schema, array $changed): array;

	/**
	 * The declared write-only locations a raw update payload omits.
	 *
	 * @param Schema $schema   Schema whose write-only declarations apply.
	 * @param array  $incoming The raw incoming update payload.
	 *
	 * @return array<int, string> Declared dot-paths absent from the payload
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	public function collectOmittedWriteOnlyPaths(Schema $schema, array $incoming): array;

	/**
	 * Properties a raw update payload omits that the writer may not read or update.
	 *
	 * @param ProtectedCarryForward $update The schema whose property authorization applies, the raw incoming update
	 *                                      payload and the stored record's match envelope.
	 *
	 * @return array<int, string> Top-level property names to carry forward
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-update-that-omits-a-property-the-caller-may-not-update-keeps-it
	 */
	public function collectOmittedProtectedProperties(ProtectedCarryForward $update): array;

	/**
	 * Carry stored write-only values forward onto a payload that omitted them.
	 *
	 * @param array            $prepared The prepared update payload.
	 * @param OmittedWriteOnly $omitted  The RAW stored object and the declared paths absent from the incoming payload.
	 *
	 * @return array The payload with omitted write-only values carried forward
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	public function restoreWriteOnlyValues(array $prepared, OmittedWriteOnly $omitted): array;
}//end interface
