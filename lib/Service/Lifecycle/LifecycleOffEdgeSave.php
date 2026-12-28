<?php

/**
 * LifecycleOffEdgeSave: saves an object moved off its declared transitions, as the system.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\IUserSession;

/**
 * Writes the moved data back to the object's own register and schema, under its own uuid.
 *
 * RBAC and multitenancy are off: the move is made by the system for an app that
 * already checked its caller. The session's user is still named as the actor, so
 * the audit trail says who was signed in when the app moved the object.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleOffEdgeSave {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Saves the object.
	 * @param IUserSession              $userSession   The signed-in user, named as the actor.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Save the object as the system.
	 *
	 * @param ObjectEntity         $object The object as read.
	 * @param array<string, mixed> $data   The data with the new state.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function save(ObjectEntity $object, array $data): ObjectEntity {
		return $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
				uuid: $object->getUuid(),
				actor: new SaveActor(currentUser: $this->userSession->getUser())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()
}//end class
