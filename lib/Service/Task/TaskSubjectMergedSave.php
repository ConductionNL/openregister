<?php

/**
 * The inline form path: accepted field values through the ordinary object write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\IUser;

/**
 * Saves a task's subject object with accepted form values merged in, and names a refusal the way the task API does.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */
final class TaskSubjectMergedSave {

	/**
	 * Save the object with the accepted values merged in, translating refusals.
	 *
	 * @param ObjectOperationsInterface $objects The ordinary object write.
	 * @param IUser|null $actor The acting user the write authorizes.
	 * @param ObjectEntity $object The subject object.
	 * @param array<string, mixed> $accepted The values the allowlist accepted.
	 *
	 * @return void
	 *
	 * @throws TaskAccessDeniedException When the caller may not write the object.
	 * @throws TaskSubjectWriteRefusedException When the schema refuses.
	 */
	public static function write(ObjectOperationsInterface $objects, ?IUser $actor, ObjectEntity $object, array $accepted): void {
		try {
			$objects->saveObject(
				object: array_merge($object->getObject(), $accepted),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
					uuid: $object->getUuid(),
					actor: new SaveActor(currentUser: $actor)
				)
			);
		} catch (NotAuthorizedException $denied) {
			throw new TaskAccessDeniedException(message: $denied->getMessage());
		} catch (HookStoppedException | ValidationException | CustomValidationException $refused) {
			throw new TaskSubjectWriteRefusedException(message: $refused->getMessage(), previous: $refused);
		}
	}//end write()
}//end class
