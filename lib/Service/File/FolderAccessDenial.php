<?php

/**
 * A refused folder bind and the reason it was refused, as the audit trail records it.
 *
 * Built by {@see FolderBindGuard::logFolderAccessDenied()} for each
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
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;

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
		return new FolderAccessDeniedEvent(
			folderId: $this->bind->folderId,
			actorUid: $this->actorUid(),
			reason: $this->reason,
			scope: $this->scope(),
		);
	}//end event()

	/**
	 * The object the refused bind would have attached to: its uuid, register and schema, all null when
	 * the bind names no object.
	 *
	 * @return AuditedObject The object scope.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	private function scope(): AuditedObject {
		$objectEntity = $this->bind->objectEntity;
		if ($objectEntity instanceof ObjectEntity === false) {
			return new AuditedObject();
		}

		return new AuditedObject(
			register: self::idOrNull(value: $objectEntity->getRegister()),
			schema: self::idOrNull(value: $objectEntity->getSchema()),
			objectUuid: $objectEntity->getUuid(),
		);
	}//end scope()

	/**
	 * A register or schema id as an integer, or null when the object names none.
	 *
	 * @param int|string|null $value The id the object carries.
	 *
	 * @return int|null The id, or null.
	 */
	private static function idOrNull(int|string|null $value): ?int {
		if ($value === null) {
			return null;
		}

		return (int) $value;
	}//end idOrNull()
}//end class
