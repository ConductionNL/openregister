<?php

/**
 * OpenRegister record pdf services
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
use OCP\IUserSession;

/**
 * The services of the record PDF API.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfServices {

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Reads the record with the user's rights.
	 *
	 * @var ObjectOperationsInterface
	 */
	public readonly ObjectOperationsInterface $objectService;

	/**
	 * Checks the export right.
	 *
	 * @var ExportGateInterface
	 */
	public readonly ExportGateInterface $exportGate;

	/**
	 * Renders the PDF.
	 *
	 * @var ExportService
	 */
	public readonly ExportService $exportService;

	/**
	 * The refusals and the download of this export; logs a failed export.
	 *
	 * @var RecordPdfRefusals
	 */
	public readonly RecordPdfRefusals $refusals;

	/**
	 * Bundle the services.
	 *
	 * @param RecordPdfReading   $reading   The record reader and the export right.
	 * @param RecordPdfRendering $rendering The renderer and its logger.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(RecordPdfReading $reading, RecordPdfRendering $rendering) {
		$this->userSession   = $reading->reader->userSession;
		$this->objectService = $reading->reader->objectService;
		$this->exportGate    = $reading->exportGate;
		$this->exportService = $rendering->exportService;
		$this->refusals      = new RecordPdfRefusals(logger: $rendering->logger);
	}//end __construct()
}//end class
