<?php
/**
 * OpenRegister record PDF export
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
use OCA\OpenRegister\Service\ExportService;
use Psr\Log\LoggerInterface;

/**
 * What the single record PDF export answers with: the gate that may refuse it,
 * the service that renders the PDF, and the refusals and download it replies with.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfExport {
	/**
	 * The refusals and the download of the export.
	 *
	 * @var RecordPdfRefusals
	 */
	public readonly RecordPdfRefusals $refusals;

	/**
	 * Bundle the export's collaborators.
	 *
	 * @param ExportService       $renderer Renders the record as a PDF.
	 * @param ExportGateInterface $gate     Refuses an export the schema's export settings forbid.
	 * @param LoggerInterface     $logger   Logs an unexpected failure, through the refusals.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		public readonly ExportService $renderer,
		public readonly ExportGateInterface $gate,
		LoggerInterface $logger,
	) {
		$this->refusals = new RecordPdfRefusals(logger: $logger);
	}//end __construct()
}//end class
