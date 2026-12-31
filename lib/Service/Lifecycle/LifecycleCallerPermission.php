<?php

/**
 * OpenRegister LifecycleCallerPermission
 *
 * Whether the current caller holds an action on an object, as the lifecycle
 * asks it: before a transition (update), before listing the actions (read)
 * and before offering a reopen (the action the reopen requires).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\TransitionGate;
use OCP\IUserSession;

/**
 * The caller's permission on an object, for the lifecycle.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleCallerPermission
{
	/**
	 * Build the check.
	 *
	 * @param ObjectAccessInterface $permissionHandler Decides the permission.
	 * @param IUserSession          $userSession       The caller.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly IUserSession $userSession
	) {
	}//end __construct()

	/**
	 * Whether the caller holds the action on the object under its schema.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 * @param string       $action The action asked for (read, update, or a declared one).
	 *
	 * @return bool True when the caller holds it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function may(Schema $schema, ObjectEntity $object, string $action): bool {
		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $action))
				->askedBy(userId: $this->userSession->getUser()?->getUID(), objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) !== false;
	}//end may()

	/**
	 * Whether the caller satisfies a static move's `authorization` list, so the listing never offers a move the save would refuse.
	 *
	 * @param array<array-key, mixed> $spec   The static transition's declaration.
	 * @param Schema                  $schema The schema the transition belongs to.
	 *
	 * @return bool True when the move declares no list or the caller satisfies it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	public function mayMove(array $spec, Schema $schema): bool {
		$authorizationList = ($spec['authorization'] ?? null);
		if (is_array($authorizationList) === false || $authorizationList === []) {
			return true;
		}

		return $this->permissionHandler->isTransitionAuthorized(
			gate: new TransitionGate(authorizationList: $authorizationList, schema: $schema),
			userId: $this->userSession->getUser()?->getUID()
		);
	}//end mayMove()
}//end class
