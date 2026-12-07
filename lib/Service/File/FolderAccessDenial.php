<?php

/**
 * A refused folder bind and the reason it was refused, as the audit trail records it.
 *
 * Built by {@see FolderManagementHandler::logFolderAccessDenied()} for each
 * denial and announced as {@see FolderAccessDeniedEvent}; the Compliance
 * listener turns that into the `folder_access_denied` audit entry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\FolderAccessDeniedEvent;

/**
 * One denial: the refused bind and its human-readable reason.
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderAccessDenial {
	/**
	 * Constructor.
	 *
	 * @param FolderBindRun $bind   The refused bind: its folder, its acting user (none means
	 *                              actor `system`) and the object it would have attached to.
	 * @param string        $reason Human-readable reason for the denial (`not found`, `not a folder`, …).
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function __construct(
		public readonly FolderBindRun $bind,
		public readonly string $reason,
	) {
	}//end __construct()

	/**
	 * The acting user's uid, `system` when nobody acts.
	 *
	 * @return string The uid.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function actorUid(): string {
		return $this->bind->actingUser?->getUID() ?? 'system';
	}//end actorUid()

	/**
	 * The event that announces this denial: the folder, actor, reason and the object scope when set.
	 *
	 * @return FolderAccessDeniedEvent
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function event(): FolderAccessDeniedEvent {
		$objectEntity = $this->bind->objectEntity;
		$objectUuid   = null;
		$register     = null;
		$schema       = null;
		if ($objectEntity instanceof ObjectEntity === true) {
			$objectUuid = $objectEntity->getUuid();
			if ($objectEntity->getRegister() !== null) {
				$register = (int) $objectEntity->getRegister();
			}

			if ($objectEntity->getSchema() !== null) {
				$schema = (int) $objectEntity->getSchema();
			}
		}

		return new FolderAccessDeniedEvent(
			folderId: $this->bind->folderId,
			actorUid: $this->actorUid(),
			reason: $this->reason,
			objectUuid: $objectUuid,
			register: $register,
			schema: $schema,
		);
	}//end event()
}//end class
