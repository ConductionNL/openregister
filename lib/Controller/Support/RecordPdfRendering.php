<?php

/**
 * OpenRegister record pdf rendering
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

use OCA\OpenRegister\Service\ExportService;
use Psr\Log\LoggerInterface;

/**
 * The PDF renderer of the record PDF API and the logger of its failures.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfRendering {
	/**
	 * Bundle the services.
	 *
	 * @param ExportService   $exportService Renders the PDF.
	 * @param LoggerInterface $logger        Logs a failed export.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		public readonly ExportService $exportService,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
