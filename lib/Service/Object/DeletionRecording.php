<?php

/**
 * OpenRegister DeletionRecording
 *
 * Who deleted an object, and the audit trail and settings that record it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;

/**
 * The audit trail, its settings and the deleting user and organisation, as DeleteObject records a delete.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionRecording {

	/**
	 * Constructor.
	 *
	 * @param AuditRecording           $audit           Audit trail mapper for logs, and the logger for error handling.
	 * @param SettingsServiceInterface $settingsService Settings service for trail settings.
	 * @param DeletionAttribution      $attribution     The deleting user and organisation, and the deleted metadata.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly AuditRecording $audit,
		public readonly SettingsServiceInterface $settingsService,
		public readonly DeletionAttribution $attribution,
	) {
	}//end __construct()
}//end class
