<?php

/**
 * The object save behind the inline form path, with its refusals translated.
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
use OCP\IUserSession;

/**
 * Saves a task's subject object with the form's accepted values merged in, as the signed-in caller.
 *
 * Moved out of TaskFormInlineSave unchanged: an authorization refusal becomes a
 * TaskAccessDeniedException, a schema or hook refusal a TaskSubjectWriteRefusedException.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */
final class TaskFormObjectSave {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects     The ordinary object write.
	 * @param IUserSession              $userSession The acting identity the object write authorizes.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Save the object with the accepted values merged in, translating refusals.
	 *
	 * @param ObjectEntity $object The subject object.
	 * @param array<string, mixed> $accepted The values the allowlist accepted.
	 *
	 * @return void
	 *
	 * @throws TaskAccessDeniedException When the caller may not write the object.
	 * @throws TaskSubjectWriteRefusedException When the schema refuses.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function writeMerged(ObjectEntity $object, array $accepted): void {
		try {
			$this->objects->saveObject(object: array_merge($object->getObject(), $accepted), options: $this->optionsFor(object: $object));
		} catch (NotAuthorizedException $denied) {
			throw new TaskAccessDeniedException(message: $denied->getMessage());
		} catch (HookStoppedException | ValidationException | CustomValidationException $refused) {
			throw new TaskSubjectWriteRefusedException(message: $refused->getMessage(), previous: $refused);
		}
	}//end writeMerged()

	/**
	 * The save options for the subject: its own register, schema and uuid, saved as the signed-in caller.
	 *
	 * @param ObjectEntity $object The subject object.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function optionsFor(ObjectEntity $object): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
			uuid: $object->getUuid(),
			actor: new SaveActor(currentUser: $this->userSession->getUser())
		);
	}//end optionsFor()
}//end class
