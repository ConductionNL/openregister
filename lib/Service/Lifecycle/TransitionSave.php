<?php

/**
 * OpenRegister TransitionSave
 *
 * Saves the data of a transitioned object as the acting user, naming the
 * transition for the listeners. Moved unchanged out of TransitionEngine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Saves a transitioned object's data inside the write boundary.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionSave {
	/**
	 * Constructor.
	 *
	 * @param LifecycleWriteBoundary    $writeBoundary Names the transition for the listeners during the write.
	 * @param ObjectOperationsInterface $objectService Saves the object.
	 * @param IUserSession              $userSession   The acting user, snapshotted at the transition boundary.
	 */
	public function __construct(
		private readonly LifecycleWriteBoundary $writeBoundary,
		private readonly ObjectOperationsInterface $objectService,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Save the transitioned data under the caller's filters, or without them as system.
	 *
	 * @param TransitionRequest    $request    The object, the action and whether it runs as system.
	 * @param array<string, mixed> $objectData The data to store.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function save(TransitionRequest $request, array $objectData): ObjectEntity {
		// Snapshot the session user at the transition boundary and forward it
		// explicitly to the save path, so the @self.folder check uses the SAME
		// identity that authorised this transition. Note this does NOT rescue
		// the null-session case: with no session user $actingUser is null and
		// the downstream check default-denies — as intended (PR #1431 4th-pass).
		$actingUser = $this->userSession->getUser();

		// Name the transition for the listeners. They see only object data and
		// would otherwise pick the first transition with this from/to pair,
		// judging and acting on a twin rather than the action asked for.
		return $this->writeBoundary->declaringAction(
			request: $request,
			write: fn (): ObjectEntity => $this->objectService->saveObject(
				object: $objectData,
				options: self::saveOptions(request: $request, actingUser: $actingUser),
				_rbac: ($request->asSystem === false),
				_multitenancy: ($request->asSystem === false)
			)
		);
	}//end save()

	/**
	 * The save options: the object's own register, schema and uuid, and the acting user.
	 *
	 * @param TransitionRequest $request    The object being moved.
	 * @param IUser|null        $actingUser The user the transition was authorised for.
	 *
	 * @return ObjectSaveOptions
	 */
	private static function saveOptions(TransitionRequest $request, ?IUser $actingUser): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $request->object->getRegister(), schema: $request->object->getSchema()),
			uuid: $request->object->getUuid(),
			actor: new SaveActor(currentUser: $actingUser)
		);
	}//end saveOptions()
}//end class
