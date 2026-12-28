<?php

/**
 * OpenRegister lifecycle system save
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
 * @version GIT: <git_id>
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
 * Saves an object's new data in its own register and schema as the system: no RBAC and no multitenancy check,
 * with the signed-in user recorded as the actor.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleSystemSave {
	/**
	 * Hold the object service and the session.
	 *
	 * @param ObjectOperationsInterface $objects     Saves the object.
	 * @param IUserSession              $userSession The acting user.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Save the object's new data as the system.
	 *
	 * @param ObjectEntity         $object The object as read.
	 * @param array<string, mixed> $data   The data to save.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function save(ObjectEntity $object, array $data): ObjectEntity {
		return $this->objects->saveObject(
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
