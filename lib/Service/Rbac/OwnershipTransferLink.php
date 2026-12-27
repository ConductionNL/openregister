<?php

/**
 * OpenRegister ownership transfer link
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use Closure;

/**
 * What a cascade or a bulk run needs beside the child reader: the log, and the way back to one transfer.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipTransferLink {

	/**
	 * Bundle the pieces.
	 *
	 * @param OwnershipLog $log      Where a run is noted.
	 * @param Closure      $transfer Moves one record: fn(OwnedRecord, OwnershipHandover): array.
	 */
	public function __construct(
		public readonly OwnershipLog $log,
		public readonly Closure $transfer,
	) {
	}//end __construct()

}//end class
