<?php

/**
 * OpenRegister AppHost — User Preference
 *
 * One per-user preference to store: its sanitised key and its value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppHost\Controller\Support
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

namespace OCA\OpenRegister\AppHost\Controller\Support;

/**
 * A preference value the generic preferences controller stores for the current user.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md#requirement-generic-preferences-controller
 */
final class UserPreference {

	/**
	 * Constructor.
	 *
	 * @param string $safeKey The sanitised preference key.
	 * @param string $value   The value to store, never empty.
	 */
	public function __construct(
		public readonly string $safeKey,
		public readonly string $value,
	) {
	}//end __construct()
}//end class
