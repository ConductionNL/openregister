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
use OCP\IUserSession;

/**
 * Writes the accepted form values onto a task's subject object as the signed-in user.
 */
final class InlineSubjectWrite {
	/**
	 * Take the object operations and the session.
	 *
	 * @param ObjectOperationsInterface $objects     The object operations.
	 * @param IUserSession              $userSession The session of the person answering.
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
	 */
	public function write(ObjectEntity $object, array $accepted): void {
		try {
			$this->objects->saveObject(object: array_merge($object->getObject(), $accepted), options: $this->options(object: $object));
		} catch (NotAuthorizedException $denied) {
			throw new TaskAccessDeniedException(message: $denied->getMessage());
		} catch (HookStoppedException | ValidationException | CustomValidationException $refused) {
			throw new TaskSubjectWriteRefusedException(message: $refused->getMessage(), previous: $refused);
		}
	}//end write()

	/**
	 * The save options: the subject's own register, schema and uuid, saved as the signed-in user.
	 *
	 * @param ObjectEntity $object The subject object.
	 *
	 * @return ObjectSaveOptions
	 */
	private function options(ObjectEntity $object): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
			uuid: $object->getUuid(),
			actor: new SaveActor(currentUser: $this->userSession->getUser())
		);
	}//end options()
}//end class
