<?php

/**
 * A refused folder bind and the reason it was refused, as the audit trail records it.
 *
 * Built by {@see FolderManagementHandler::logFolderAccessDenied()} for each
 * denial and carried by {@see \OCA\OpenRegister\Event\FolderAccessDeniedEvent};
 * the Compliance listener turns it into the `folder_access_denied` audit entry.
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
}//end class
