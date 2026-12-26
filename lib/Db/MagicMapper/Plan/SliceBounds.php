<?php

/**
 * OpenRegister SliceBounds
 *
 * The offset and limit of a slice.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * The offset and limit of a slice.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class SliceBounds {

	/**
	 * Bound a slice.
	 *
	 * @param int      $offset The rows to skip.
	 * @param int|null $limit  The most rows to keep; null keeps the rest.
	 *
	 * @throws InvalidPlan When the offset or limit is negative.
	 */
	public function __construct(
		public readonly int $offset=0,
		public readonly ?int $limit=null,
	) {
		if ($offset < 0 || ($limit !== null && $limit < 0)) {
			throw new InvalidPlan('A slice needs a non-negative offset and limit');
		}
	}//end __construct()
}//end class
