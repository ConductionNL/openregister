<?php
/**
 * ObjectReadStateCleanupInterface: the read states of a deleted object, as the delete path removes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Removes what each user has seen of an object once the object is gone.
 *
 * The prune listener (Processes) calls it on a purge; the read-state service
 * (Core), which keeps what each user has seen, is bound to this contract in its
 * own area's wiring.
 *
 * @spec openspec/specs/object-read-state/spec.md
 */
interface ObjectReadStateCleanupInterface {

	/**
	 * The object is gone, so nothing about it is unread.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many read states were removed.
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	public function cleanupForObject(string $objectUuid): int;
}//end interface
