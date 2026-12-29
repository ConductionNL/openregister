<?php

/**
 * Which values to read off a user's person objects: the property holding them, and which persons are the user.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-schema-declares-a-department-by-role-matrix-keyed-on-an-object-field
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The property whose values are read, and the match that says which person objects are the user's.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-schema-declares-a-department-by-role-matrix-keyed-on-an-object-field
 */
final class PersonValueQuery {

	/**
	 * Constructor.
	 *
	 * @param string      $property The property holding the values.
	 * @param PersonMatch $who      The property matched against the user id, and the current user.
	 */
	public function __construct(
		public readonly string $property,
		public readonly PersonMatch $who,
	) {
	}//end __construct()
}//end class
