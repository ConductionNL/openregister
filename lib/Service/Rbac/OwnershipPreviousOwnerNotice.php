<?php

/**
 * OpenRegister ownership previous-owner notice
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Tells the previous owner that their record changed hands, and who took it.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipPreviousOwnerNotice {

	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipHandoverNotifier $notifier Sends the notification.
	 * @param OwnershipCaller           $caller   The acting user.
	 */
	public function __construct(
		private readonly OwnershipHandoverNotifier $notifier,
		private readonly OwnershipCaller $caller,
	) {
	}//end __construct()

	/**
	 * Tell the previous owner that their record changed hands, and who took it.
	 *
	 * Nobody is told when there was no previous owner, when the record was held
	 * by the system, when the previous owner is the one who took it, or when the
	 * handover is marked quiet for its caller and the previous owner is that caller.
	 *
	 * @param OwnedRecord       $record   The record, with who held it.
	 * @param OwnershipHandover $handover Who holds it now, and whether the caller is told.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function tell(OwnedRecord $record, OwnershipHandover $handover): void {
		$newOwner = $handover->newOwner;
		$quiet    = ($handover->quietForCaller === true && $record->previousOwner === $this->caller->uid());
		if ($quiet === false && $this->shouldNotify(previousOwner: $record->previousOwner, newOwner: $newOwner) === true) {
			$this->notifier->notifyPreviousOwner(record: $record, subject: $this->handoverSubject(record: $record, newOwner: $newOwner));
		}
	}//end tell()

	/**
	 * The parameters of the handover notification's subject.
	 *
	 * @param OwnedRecord $record   The record, with who held it.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return array<string, string|null>
	 */
	private function handoverSubject(OwnedRecord $record, string $newOwner): array {
		$object = $record->object;
		return [
			'objectTitle' => ($object->getName() ?? (string)$object->getUuid()),
			'objectUuid' => (string)$object->getUuid(),
			'previousOwner' => $record->previousOwner,
			'newOwner' => $newOwner,
			'actor' => ($this->caller->uid() ?? $newOwner),
		];
	}//end handoverSubject()

	/**
	 * Whether a previous owner exists, differs from the new one, and is still a user.
	 *
	 * @param string|null $previousOwner The previous owner.
	 * @param string $newOwner The new owner.
	 *
	 * @return bool True when the previous owner should be told.
	 */
	private function shouldNotify(?string $previousOwner, string $newOwner): bool {
		if ($previousOwner === null || $previousOwner === '' || $previousOwner === $newOwner) {
			return false;
		}

		return $this->caller->userExists(uid: $previousOwner);
	}//end shouldNotify()

}//end class
