<?php

/**
 * AdminGroupAuthorization: puts the admin group in an organisation's authorization lists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;

/**
 * The admin group in the group lists of an authorization configuration.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class AdminGroupAuthorization {

	/**
	 * The group that holds every RBAC permission of a new organisation.
	 */
	public const ADMIN_GROUP_ID = 'admin';

	/**
	 * The entity types whose CRUD lists an organisation's authorization holds.
	 */
	private const RBAC_ENTITY_TYPES = ['register', 'schema', 'object', 'view', 'agent', 'configuration', 'application'];

	/**
	 * The CRUD actions of one entity type's authorization.
	 */
	private const RBAC_ACTIONS = ['create', 'read', 'update', 'delete'];

	/**
	 * The authorization with the admin group in every CRUD list of every entity type and in every special permission.
	 *
	 * @param array<string, mixed> $authorization The organisation's authorization.
	 *
	 * @return array<string, mixed> The authorization including the admin group.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function everywhere(array $authorization): array {
		foreach ($this->paths(authorization: $authorization) as [$key, $action]) {
			if ($action === null) {
				$authorization[$key] = $this->withAdminGroup(groups: $authorization[$key]);
				continue;
			}

			$authorization[$key][$action] = $this->withAdminGroup(groups: $authorization[$key][$action]);
		}

		return $authorization;
	}//end everywhere()

	/**
	 * Whether the admin group is in any group list of the authorization.
	 *
	 * @param array<string, mixed> $authorization The authorization configuration to check.
	 *
	 * @return bool True if the admin group is found in any permission.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function holdsAdminGroup(array $authorization): bool {
		foreach ($this->paths(authorization: $authorization) as [$key, $action]) {
			$groups = $authorization[$key];
			if ($action !== null) {
				$groups = $authorization[$key][$action];
			}

			if (in_array(self::ADMIN_GROUP_ID, $groups, true) === true) {
				return true;
			}
		}

		return false;
	}//end holdsAdminGroup()

	/**
	 * The group lists of an authorization configuration that hold group ids.
	 *
	 * Every CRUD action list of every RBAC entity type that is an array, then
	 * every special permission that is an array, in that order. A path is
	 * [entityType, action] for a CRUD list and [permission, null] for a
	 * special permission.
	 *
	 * @param array<string, mixed> $authorization The authorization configuration.
	 *
	 * @return array<int, array{0: string, 1: string|null}> The paths of the group lists.
	 */
	private function paths(array $authorization): array {
		$paths = [];
		foreach (self::RBAC_ENTITY_TYPES as $entityType) {
			foreach ($this->actionListsOf(entityAuthorization: $authorization[$entityType] ?? null) as $action) {
				$paths[] = [$entityType, $action];
			}
		}

		foreach (OrganisationSpecialRightsInterface::OPEN_BY_DEFAULT as $permission) {
			if (is_array($authorization[$permission] ?? null) === true) {
				$paths[] = [$permission, null];
			}
		}

		return $paths;
	}//end paths()

	/**
	 * The CRUD actions of one entity type's authorization that hold a group list.
	 *
	 * @param mixed $entityAuthorization The entity type's authorization, or null when absent.
	 *
	 * @return array<int, string> The actions, in CRUD order.
	 */
	private function actionListsOf(mixed $entityAuthorization): array {
		if (is_array($entityAuthorization) === false) {
			return [];
		}

		return array_values(
			array_filter(
				self::RBAC_ACTIONS,
				static fn (string $action): bool => is_array($entityAuthorization[$action] ?? null)
			)
		);
	}//end actionListsOf()

	/**
	 * A group list with the admin group appended when it is not in it yet.
	 *
	 * @param array<int, string> $groups The group ids.
	 *
	 * @return array<int, string> The group ids, holding the admin group once.
	 */
	private function withAdminGroup(array $groups): array {
		if (in_array(self::ADMIN_GROUP_ID, $groups, true) === false) {
			$groups[] = self::ADMIN_GROUP_ID;
		}

		return $groups;
	}//end withAdminGroup()
}//end class
