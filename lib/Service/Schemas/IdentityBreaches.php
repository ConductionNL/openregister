<?php

/**
 * The existing objects that break a newly declared identity, counted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * How many objects share a key, and whether the scan stopped at its cap.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
 */
final readonly class IdentityBreaches {
	/**
	 * Constructor.
	 *
	 * @param int  $count  The number of breaches.
	 * @param bool $capped Whether the scan stopped at its cap, so there may be more.
	 */
	public function __construct(
		public int $count,
		public bool $capped,
	) {
	}//end __construct()

	/**
	 * The count as a maintainer reads it: "At least 3" when the scan was capped, else "3".
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
	 */
	public function countText(): string {
		if ($this->capped === true) {
			return 'At least ' . $this->count;
		}

		return (string)$this->count;
	}//end countText()
}//end class
