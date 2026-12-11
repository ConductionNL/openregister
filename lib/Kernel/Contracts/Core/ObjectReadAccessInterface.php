<?php

/**
 * The read gate the relation endpoints check before they answer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The read gate the relation endpoints check before they answer.
 *
 * Core's port; bound to ObjectReadAccess in CoreServiceBindings. Every method is described on ObjectReadAccess.
 */
interface ObjectReadAccessInterface {

	/**
	 * The object behind a path, when the caller may read it.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function readable(string $register, string $schema, string $id): ?ObjectEntity;

	/**
	 * As readable(), without recording a read event; an ambiguous identifier is not readable.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable or ambiguous.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readableUnlogged(string $register, string $schema, string $id): ?ObjectEntity;

	/**
	 * As readable(), but an identifier two objects hold is refused as ambiguous.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's id, uuid or slug.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @throws MultipleObjectsReturnedException When the slug is held by more than one object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	public function readableOrAmbiguous(string $register, string $schema, string $id): ?ObjectEntity;

	/**
	 * The schema an object belongs to, when it resolves.
	 *
	 * Returning null on an unresolvable schema is deliberate and safe: the
	 * right service treats a schema it cannot read as a refusal, because an
	 * unreadable rule refuses. Swallowing the failure into an allow is the
	 * fail-open this verb exists to prevent.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-export-is-its-own-permission-verb-req-exp-001
	 */
	public function schemaOf(ObjectEntity $object): ?Schema;

	/**
	 * The schema with this id, under the caller's own RBAC, or null when it does not resolve.
	 *
	 * @param string|int|null $schemaId The schema id.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function schemaById(string|int|null $schemaId): ?Schema;

	/**
	 * The register an object belongs to, as an id, for the audit entry.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int|null The register id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function registerIdOf(ObjectEntity $object): ?int;

	/**
	 * The one answer a caller who may not read the object gets.
	 *
	 * 404 rather than 403, so the route does not confirm that an object with
	 * that uuid exists to somebody who may not see it.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function notReadable(): JSONResponse;
}//end interface
