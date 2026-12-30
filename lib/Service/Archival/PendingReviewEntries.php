<?php

/**
 * The entries of one destruction list and the list's status, as a pending-review selection reads them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * A list's entries, in list order, and its status, carried onto each pending row.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class PendingReviewEntries {

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $entries The list's entries, in list order.
	 * @param mixed                            $status  The list's status, carried onto each row.
	 */
	public function __construct(
		public readonly array $entries,
		public readonly mixed $status,
	) {
	}//end __construct()
}//end class
