<?php
/**
 * ObjectReadRights: the schema-level read check for a named user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Asks the permission handler for `read` as the given user, with the object's owner and RBAC on.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#scenario-a-watcher-who-lost-access-is-not-told
 */
class ObjectReadRights implements ObjectReadRightsInterface {

	/**
	 * Constructor.
	 *
	 * @param PermissionHandlerInterface $permissions The one RBAC evaluator.
	 * @param IUserSession|null          $session     The session whose active user conditional rules read.
	 * @param IUserManager|null          $users       Finds the asked user.
	 */
	public function __construct(
		private readonly PermissionHandlerInterface $permissions,
		private readonly ?IUserSession $session = null,
		private readonly ?IUserManager $users = null,
	) {
	}//end __construct()

	/**
	 * Whether the user may read the object; false for an object or schema Core does not store.
	 *
	 * @param string                $userId The user.
	 * @param ObjectEntityInterface $object The object.
	 * @param SchemaInterface       $schema The object's schema.
	 *
	 * A conditional rule's dynamic values (`$memberOf`, `$userId`, `$user.*`)
	 * are read from the session's active user, so the check runs with the
	 * asked user active and the previous one restored afterwards; otherwise a
	 * background job (no session user) or another user's request answers for
	 * the wrong person and a `$memberOf` reader is never admitted.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-a-watcher-who-lost-access-is-not-told
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-address-the-people-behind-referring-objects
	 */
	#[\Override]
	public function mayRead(string $userId, ObjectEntityInterface $object, SchemaInterface $schema): bool {
		if (($object instanceof ObjectEntity) === false || ($schema instanceof Schema) === false) {
			return false;
		}

		$ask = (new PermissionAsk(schema: $schema, action: 'read'))
			->askedBy(userId: $userId, objectOwner: $object->getOwner())
			->about(object: $object, register: null);

		return $this->asUser(userId: $userId, check: fn (): bool => $this->permissions->hasPermission(ask: $ask, _rbac: true) === true);
	}//end mayRead()

	/**
	 * Run a check with the given user as the session's active user.
	 *
	 * Without a session, or when the user is already active, the check runs
	 * as it is. A user that does not exist reads nothing: the check is never
	 * answered for whoever happens to hold the session.
	 *
	 * @param string   $userId The user.
	 * @param callable $check  The check.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-address-the-people-behind-referring-objects
	 */
	private function asUser(string $userId, callable $check): bool {
		$previous = $this->session?->getUser();
		if ($this->session === null || $previous?->getUID() === $userId) {
			return $check();
		}

		$user = $this->users?->get($userId);
		if (($user instanceof IUser) === false) {
			return false;
		}

		return $this->runAs(session: $this->session, user: $user, previous: $previous, check: $check);
	}//end asUser()

	/**
	 * Run the check with the user as the volatile session user, and put the previous user back afterwards.
	 *
	 * @param IUserSession $session  The session.
	 * @param IUser        $user     The user to check as.
	 * @param IUser|null   $previous The session user before the switch.
	 * @param callable     $check    The check.
	 *
	 * @return bool The check's answer.
	 */
	private function runAs(IUserSession $session, IUser $user, ?IUser $previous, callable $check): bool {
		$session->setVolatileActiveUser($user);
		try {
			return $check();
		} finally {
			$session->setVolatileActiveUser($previous);
		}
	}//end runAs()
}//end class
