<?php

/**
 * The services the record import endpoint works with, in one readonly bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IUserSession;

/**
 * Bundles the import target lookup, the reading and mapping services, the import outcome services and the user session.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportControllerServices {

	/**
	 * Constructor.
	 *
	 * @param RecordImportTargets $targets     Finds the target register and schema.
	 * @param RecordImportReading $reading     Reads the upload and maps its columns.
	 * @param RecordImportOutcome $outcome     Writes the rows, exports failures and reports progress.
	 * @param IUserSession        $userSession The signed-in administrator, who owns the progress entry.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function __construct(
		public readonly RecordImportTargets $targets,
		public readonly RecordImportReading $reading,
		public readonly RecordImportOutcome $outcome,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
