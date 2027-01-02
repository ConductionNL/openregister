<?php

/**
 * BaseImportWriteMode: the conflict policy and the actor a base import writes its rows with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCP\IUser;

/**
 * The conflict policy and the actor the rows are written with.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportWriteMode {

	/**
	 * Constructor.
	 *
	 * @param string             $policy     The conflict policy.
	 * @param IUser|null         $user       The actor.
	 */
	public function __construct(
		public readonly string $policy,
		public readonly ?IUser $user,
	) {
	}//end __construct()
}//end class
