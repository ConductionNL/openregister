<?php

/**
 * OpenRegister record pdf reading
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Export\ExportGateInterface;

/**
 * How the record PDF API reads a record: the reader and the export right.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfReading {
	/**
	 * Bundle the services.
	 *
	 * @param RecordPdfReader     $reader     The user and the object service.
	 * @param ExportGateInterface $exportGate Checks the export right.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		public readonly RecordPdfReader $reader,
		public readonly ExportGateInterface $exportGate,
	) {
	}//end __construct()
}//end class
