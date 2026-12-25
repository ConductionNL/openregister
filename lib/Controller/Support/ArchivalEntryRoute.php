<?php

/**
 * OpenRegister archival entry route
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The list and the entry a review route addresses.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final readonly class ArchivalEntryRoute {
	/**
	 * Bundle the route parts.
	 *
	 * @param string $id      The list's uuid.
	 * @param string $entryId The entry's uuid.
	 */
	public function __construct(
		public string $id,
		public string $entryId,
	) {
	}//end __construct()
}//end class
