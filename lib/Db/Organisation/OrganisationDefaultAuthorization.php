<?php

/**
 * OpenRegister OrganisationDefaultAuthorization
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Organisation;

/**
 * The authorization a new organisation starts with: an empty create/read/update/delete
 * block per resource and the special rights with their default holders.
 *
 * @spec exclude organisation plumbing moved out of the entity, not a capability of its own
 */
final class OrganisationDefaultAuthorization {

	/**
	 * Resources whose default authorization is a create/read/update/delete block.
	 *
	 * @var list<string>
	 */
	private const CRUD_RESOURCES = [
		'register',
		'schema',
		'object',
		'view',
		'agent',
		'configuration',
		'application',
	];

	/**
	 * The special rights and who holds each in a new organisation.
	 *
	 * `agent_use` and `llm_use` go to every signed-in user until an administrator
	 * or the owner narrows them, so a new organisation behaves as an upgraded one
	 * does after Repair\OpenSpecialRightsToEveryone. `grant_manage` decides who
	 * reads a record, so nobody holds it by default. See
	 * Service\Rbac\OrganisationSpecialRights.
	 *
	 * @var array<string, list<string>>
	 */
	private const SPECIAL_RIGHT_DEFAULTS = [
		'agent_use' => ['*'],
		'llm_use' => ['*'],
		'grant_manage' => [],
	];

	/**
	 * The default authorization of a new organisation.
	 *
	 * @return array<string, mixed> An empty CRUD block per resource, then each special right with its holders.
	 *
	 * @spec exclude organisation plumbing moved out of the entity, not a capability of its own
	 */
	public static function rights(): array {
		$authorization = [];
		foreach (self::CRUD_RESOURCES as $resource) {
			$authorization[$resource] = [
				'create' => [],
				'read' => [],
				'update' => [],
				'delete' => [],
			];
		}

		foreach (self::SPECIAL_RIGHT_DEFAULTS as $right => $holders) {
			$authorization[$right] = $holders;
		}

		return $authorization;
	}//end rights()
}//end class
