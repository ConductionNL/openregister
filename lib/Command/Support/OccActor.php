<?php

/**
 * Lets an occ command act as the administrator its --actor names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command\Support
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

namespace OCA\OpenRegister\Command\Support;

use OCP\IUser;
use OCP\IUserSession;

/**
 * Lets an occ command act as the administrator its --actor names.
 *
 * The session occ runs with lives in memory only, so acting as someone signs
 * nobody in anywhere else; it is how guards and mappers see the actor.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class OccActor {
	/**
	 * Constructor.
	 *
	 * @param OccAdministrators $administrators Finds the named administrator.
	 * @param IUserSession      $session        The session to act in.
	 */
	public function __construct(
		private readonly OccAdministrators $administrators,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * The administrator with this uid, or null when it names nobody or a non-administrator.
	 *
	 * @param string $uid The trimmed uid.
	 *
	 * @return IUser|null The administrator.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function administrator(string $uid): ?IUser {
		return $this->administrators->named(uid: $uid);
	}//end administrator()

	/**
	 * Act as this user, or as nobody when null.
	 *
	 * @param IUser|null $user The user, or null to stop acting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function actAs(?IUser $user): void {
		$this->session->setUser($user);
	}//end actAs()
}//end class
