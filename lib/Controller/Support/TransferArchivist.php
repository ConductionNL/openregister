<?php

/**
 * Who is calling the transfer API, and whether they may approve a transfer list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Archival\ArchivistRole;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The signed-in user of a transfer request, and whether that user is an archivist or an administrator.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
 */
final class TransferArchivist {

	/**
	 * The group whose members may approve a transfer list.
	 */
	public const GROUP = ArchivistRole::GROUP;

	/**
	 * Constructor.
	 *
	 * @param IUserSession       $userSession  The signed-in user.
	 * @param IGroupManager|null $groupManager Tells an archivist or administrator from other users.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groupManager=null,
	) {
	}//end __construct()

	/**
	 * The signed-in user's id, or null when nobody is signed in.
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	public function uid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end uid()

	/**
	 * Whether a user is an archivist or an administrator. Fails closed: without a group manager nobody is.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool Whether the user may approve a transfer list.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	public function mayApprove(string $uid): bool {
		if ($this->groupManager === null) {
			return false;
		}

		return (new ArchivistRole(groupManager: $this->groupManager))->isArchivistOrAdmin(uid: $uid);
	}//end mayApprove()
}//end class
