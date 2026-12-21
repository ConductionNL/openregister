<?php

/**
 * OpenRegister PermissionsRoleComparison
 *
 * Compares the actions the roles of one register grant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;

/**
 * GET /api/permissions/roles/compare after the admin check and the register
 * lookup: per role the actions it grants, which are shared and which are
 * exclusive, and which are not grantable at all.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PermissionsRoleComparison {

	/**
	 * Constructor.
	 *
	 * @param PermissionCatalogueInterface $catalogue The grantable set, for the declared/undeclared split.
	 */
	public function __construct(
		private readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()

	/**
	 * The comparison of the requested roles of a register.
	 *
	 * @param Register    $register The register.
	 * @param string|null $roles    Comma-separated role names, or null for every role.
	 *
	 * @return array<string, mixed> The comparison.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function compare(Register $register, ?string $roles): array {
		$definitions = $this->roleActionsOf(register: $register);
		$wanted      = $this->requestedRoles(roles: $roles, available: array_keys($definitions));

		return $this->comparison(wanted: $wanted, definitions: $definitions);
	}//end compare()

	/**
	 * The comparison of the wanted roles against what the register declares.
	 *
	 * The register as asked for leads the body; the caller puts it in front.
	 *
	 * @param array<int, string>                $wanted      The role names asked about.
	 * @param array<string, array<int, string>> $definitions Role name to its declared actions.
	 *
	 * @return array<string, mixed> The comparison body, without the register.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function comparison(array $wanted, array $definitions): array {
		$missing = array_values(array_diff($wanted, array_keys($definitions)));
		$rows = $this->compared(
			roles: array_values(array_intersect($wanted, array_keys($definitions))),
			definitions: $definitions
		);

		return [
			'roles' => $rows,
			'unknownRoles' => $missing,
			'shared' => $this->sharedActions(rows: $rows),
			'onlyIn' => $this->exclusiveActions(rows: $rows),
		];
	}//end comparison()

	/**
	 * Each compared role's actions, and those of them the catalogue does not declare.
	 *
	 * @param array<int, string>                $roles       The roles both asked about and declared.
	 * @param array<string, array<int, string>> $definitions Role name to its declared actions.
	 *
	 * @return array<string, array{actions: array<int, string>, undeclared: array<int, string>}> The rows.
	 */
	private function compared(array $roles, array $definitions): array {
		$rows = [];
		foreach ($roles as $role) {
			$rows[$role] = [
				'actions' => $definitions[$role],
				'undeclared' => array_values(
					array_filter(
						$definitions[$role],
						fn (string $verb): bool => $this->catalogue->isGrantable($verb) === false
					)
				),
			];
		}

		return $rows;
	}//end compared()

	/**
	 * The role name to actions map a register declares.
	 *
	 * `extends` is not folded in here. The hierarchy is resolved in
	 * PermissionHandlerInterface, and a second walk of it in a reporting endpoint could
	 * disagree with the one that actually decides, which would make a comparison
	 * screen confidently wrong.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<string, array<int, string>> Role name to its declared actions.
	 */
	private function roleActionsOf(Register $register): array {
		$map = [];
		foreach ($this->roleDefinitions(register: $register) as $definition) {
			if (is_array($definition) === false || isset($definition['name']) === false) {
				continue;
			}

			$map[(string)$definition['name']] = $this->declaredActions(definition: $definition);
		}

		return $map;
	}//end roleActionsOf()

	/**
	 * The role definitions a register's configuration carries, as written.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<mixed> The `roles` list, or none when it is not a list.
	 */
	private function roleDefinitions(Register $register): array {
		$configuration = $register->getConfiguration();
		$definitions   = ($configuration['roles'] ?? []);

		if (is_array($definitions) === false) {
			return [];
		}

		return $definitions;
	}//end roleDefinitions()

	/**
	 * The string actions one role definition declares.
	 *
	 * @param array<string, mixed> $definition The role definition.
	 *
	 * @return array<int, string> Its actions.
	 */
	private function declaredActions(array $definition): array {
		$actions = ($definition['actions'] ?? []);
		if (is_array($actions) === false) {
			$actions = [];
		}

		return array_values(array_filter($actions, 'is_string'));
	}//end declaredActions()

	/**
	 * The roles the caller asked about, or all of them.
	 *
	 * @param string|null        $roles     The comma-separated request.
	 * @param array<int, string> $available Every role the register declares.
	 *
	 * @return array<int, string> The role names to compare.
	 */
	private function requestedRoles(?string $roles, array $available): array {
		if ($roles === null || trim($roles) === '') {
			return $available;
		}

		return array_values(
			array_filter(
				array_map('trim', explode(',', $roles)),
				static fn (string $name): bool => $name !== ''
			)
		);
	}//end requestedRoles()

	/**
	 * The actions every compared role holds.
	 *
	 * @param array<string, array{actions: array<int, string>}> $rows The compared roles.
	 *
	 * @return array<int, string> The shared actions.
	 */
	private function sharedActions(array $rows): array {
		if ($rows === []) {
			return [];
		}

		$sets = array_map(static fn (array $row): array => $row['actions'], $rows);

		return array_values(array_intersect(...array_values($sets)));
	}//end sharedActions()

	/**
	 * The actions only one of the compared roles holds.
	 *
	 * This is the answer the question was actually asking: the verbs the senior
	 * role has and the ordinary one does not.
	 *
	 * @param array<string, array{actions: array<int, string>}> $rows The compared roles.
	 *
	 * @return array<string, array<int, string>> Role name to the actions only it holds.
	 */
	private function exclusiveActions(array $rows): array {
		$exclusive = [];
		foreach ($rows as $role => $row) {
			$others = [];
			foreach ($rows as $otherRole => $otherRow) {
				if ($otherRole !== $role) {
					$others = array_merge($others, $otherRow['actions']);
				}
			}

			$exclusive[$role] = array_values(array_diff($row['actions'], $others));
		}

		return $exclusive;
	}//end exclusiveActions()
}//end class
