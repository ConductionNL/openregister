<?php

/**
 * OpenRegister FileTextEndpoints
 *
 * The helpers FileTextController hands parts of its routes to: the manual
 * entity endpoint, the PDF anonymisation failure answer and the anonymize
 * request options, built once from the request and the controller services.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCP\IRequest;

/**
 * The file-text controller's route helpers.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileTextEndpoints {
	/**
	 * Answers POST /api/files/{fileId}/manual-entities.
	 *
	 * @var ManualEntityEndpoint
	 */
	public readonly ManualEntityEndpoint $manualEntities;

	/**
	 * Answers a failed PDF anonymisation.
	 *
	 * @var PdfAnonymisationFailure
	 */
	public readonly PdfAnonymisationFailure $pdfFailures;

	/**
	 * Reads the anonymisation options from the request.
	 *
	 * @var AnonymizeRequestOptions
	 */
	public readonly AnonymizeRequestOptions $anonymizeOptions;

	/**
	 * Reads the text a caller provides for a file.
	 *
	 * @var ProvidedTextReader
	 */
	public readonly ProvidedTextReader $providedText;

	/**
	 * Plans an anonymisation from the request.
	 *
	 * @var AnonymizationPlanner
	 */
	public readonly AnonymizationPlanner $planner;

	/**
	 * Reports on an anonymisation.
	 *
	 * @var AnonymizationReport
	 */
	public readonly AnonymizationReport $report;

	/**
	 * Build the helpers.
	 *
	 * @param IRequest                   $request  The request.
	 * @param FileTextControllerServices $services The controller services.
	 */
	public function __construct(IRequest $request, FileTextControllerServices $services) {
		$this->manualEntities   = new ManualEntityEndpoint(request: $request, services: $services);
		$this->pdfFailures      = new PdfAnonymisationFailure(logger: $services->session->logger);
		$this->anonymizeOptions = new AnonymizeRequestOptions(request: $request);
		$this->providedText     = new ProvidedTextReader(request: $request);
		$this->planner          = new AnonymizationPlanner(request: $request, services: $services);
		$this->report           = new AnonymizationReport(fileService: $services->domain->fileService, logger: $services->session->logger);
	}//end __construct()
}//end class
