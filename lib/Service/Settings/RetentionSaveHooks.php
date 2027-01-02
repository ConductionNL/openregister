<?php

/**
 * What runs around a save of the object and retention settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

/**
 * The change recorder that audits every save, and the floor that refuses a retention under the government minimum.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */
final class RetentionSaveHooks {
	/**
	 * Constructor.
	 *
	 * @param OwnSettingsChangeRecorder|null $changeRecorder  Records every save on the audit trail, and announces it.
	 * @param GovernmentRetentionFloor|null  $governmentFloor Refuses a soft-delete retention under ten years while government records exist.
	 */
	public function __construct(
		public readonly ?OwnSettingsChangeRecorder $changeRecorder = null,
		public readonly ?GovernmentRetentionFloor $governmentFloor = null,
	) {
	}//end __construct()
}//end class
