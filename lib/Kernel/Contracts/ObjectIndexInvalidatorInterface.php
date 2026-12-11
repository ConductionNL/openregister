<?php
/**
 * ObjectIndexInvalidatorInterface: marks the per-object search index incomplete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Marks the per-object index incomplete, so reads fall back to the scan until the next backfill finishes.
 *
 * Implemented by \OCA\OpenRegister\Db\ObjectIndexMapper (Core); the shared-schema table migrator
 * (Configuration) reaches it only through this contract (ADR-013 Rule 1).
 */
interface ObjectIndexInvalidatorInterface {

	/**
	 * Mark the index incomplete.
	 *
	 * @param string $reason Why, for the log.
	 *
	 * @return void
	 */
	public function markIncomplete(string $reason): void;
}//end interface
