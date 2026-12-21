<?php

/**
 * The schema an emergency-access take is aimed at, when it offers one.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;


use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Looks the schema up without the read check: the caller has no access yet, which is the point.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
class BreakGlassSchemas {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas Finds the schema.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The schema, when it declares emergency access.
	 *
	 * @param string $schema Schema slug or id.
	 *
	 * @return Schema The schema.
	 *
	 * @throws NotAuthorizedException When the schema does not offer emergency access.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function offered(string $schema): Schema {
		$entity = $this->schemas->find(id: $schema, _rbac: false, _multitenancy: false);
		if (BreakGlassDeclaration::fromSchema(schema: $entity) === null) {
			throw new NotAuthorizedException(
				message: 'Schema "' . ((string)($entity->getSlug() ?? $entity->getId())) . '" does not offer emergency access'
			);
		}

		return $entity;
	}//end offered()
}//end class
