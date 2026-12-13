<?php

/**
 * OpenRegister register access audit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\RegisterUpdate;
use OCA\OpenRegister\Service\AuthorizationChange;

/**
 * What an update changed in a register's authorization and roles.
 *
 * Built before the update is applied: it keeps the values the register held. The caller hands each
 * change to RegisterAccessChangeLogInterface, so this plain value names no service.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-7
 */
final class RegisterAccessAudit {
	/**
	 * The authorization the register held.
	 *
	 * @var array|null
	 */
	private readonly ?array $authorization;

	/**
	 * The roles the register held.
	 *
	 * @var mixed
	 */
	private readonly mixed $roles;

	/**
	 * Keep the register's access settings as they are before the update.
	 *
	 * @param RegisterUpdate $update The update.
	 * @param Register       $before The register as stored.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-7
	 */
	public function __construct(
		private readonly RegisterUpdate $update,
		Register $before,
	) {
		$this->authorization = $before->getAuthorization();
		$this->roles         = ($before->getConfiguration()['roles'] ?? null);
	}//end __construct()

	/**
	 * The authorization change the update asked for, or null when it did not write the authorization.
	 *
	 * @param Register $after The register as saved.
	 *
	 * @return AuthorizationChange|null The change, for RegisterAccessChangeLogInterface::recordRegisterChange().
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-7
	 */
	public function authorizationChange(Register $after): ?AuthorizationChange {
		if (isset($this->update->data['authorization']) === false) {
			return null;
		}

		return new AuthorizationChange(
			entityId: $this->update->id,
			entityTitle: $after->getTitle() ?? '',
			before: $this->authorization,
			after: $after->getAuthorization()
		);
	}//end authorizationChange()

	/**
	 * The role change the update asked for, or null when it did not write the roles.
	 *
	 * @param Register $after The register as saved.
	 *
	 * @return AuthorizationChange|null The change, for RegisterAccessChangeLogInterface::recordRoleChange().
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-7
	 */
	public function roleChange(Register $after): ?AuthorizationChange {
		if (isset($this->update->data['configuration']['roles']) === false) {
			return null;
		}

		return new AuthorizationChange(
			entityId: $this->update->id,
			entityTitle: $after->getTitle() ?? '',
			before: $this->roles,
			after: ($after->getConfiguration()['roles'] ?? null)
		);
	}//end roleChange()
}//end class
