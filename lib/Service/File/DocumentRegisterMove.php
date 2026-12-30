<?php

/**
 * One register in a document store move run: the register and the outcome its steps report into.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\Register;

/**
 * The register being moved and the outcome that counts its files and holds its refusals.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentRegisterMove {

	/**
	 * Constructor.
	 *
	 * @param Register            $register The register being moved.
	 * @param DocumentMoveOutcome $outcome  Counts and refusals for this register.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly Register $register,
		public readonly DocumentMoveOutcome $outcome,
	) {
	}//end __construct()
}//end class
