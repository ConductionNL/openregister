<?php

/**
 * A TimeManager row's uuid together with the user it must belong to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * A TimeManager row as one user sees it: the row's uuid and the user it belongs to.
 *
 * Every TimeManager lookup is scoped to the row's owner, so the two travel together.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerOwnedRow {

	/**
	 * Constructor.
	 *
	 * @param string $uuid The row's uuid.
	 * @param string $uid  The user the row must belong to.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $uid,
	) {
	}//end __construct()
}//end class
