<?php

/**
 * ObjectExportController
 *
 * Exports the objects of one register and schema as a file: the format
 * dispatch, the public path for a caller without a session, the export-right
 * refusal, and the audit and run recording of every export.
 *
 * Export is Configuration's work, so the endpoint lives with it rather than
 * in the object API. The URL and verb are unchanged:
 * `GET /api/objects/{register}/{schema}/export`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ExportCall;
use OCA\OpenRegister\Controller\Support\ExportServiceLookup;
use OCA\OpenRegister\Controller\Support\ObjectExportDesk;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Resilience\Sheddable;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Serves the export of a register and schema's objects.
 *
 * The checks, the public path, the formats and the bookkeeping live in
 * Controller/Support (ObjectExportDesk and its collaborators).
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ObjectExportController extends Controller {

	/**
	 * The export flow.
	 *
	 * @var ObjectExportDesk
	 */
	private ObjectExportDesk $desk;

	/**
	 * Constructor.
	 *
	 * @param string                  $appName       The app name.
	 * @param IRequest                $request       The request: filters and format.
	 * @param IUserSession            $userSession   Resolves the caller; none means the public path.
	 * @param ObjectExporterInterface $exportService Writes the rows in each format.
	 * @param ContainerInterface      $container     Resolves the right service, the recorders and the public export.
	 * @param LoggerInterface         $logger        Logs an unresolvable collaborator.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		ObjectExporterInterface $exportService,
		ContainerInterface $container,
		LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->desk = new ObjectExportDesk(
			lookup: new ExportServiceLookup(container: $container, logger: $logger),
			exporter: $exportService
		);
	}//end __construct()

	/**
	 * Export objects to specified format
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return DataDownloadResponse|JSONResponse The exported file as a download response, or a
	 *                                           400 JSON error when a `format=pdf` request exceeds
	 *                                           {@see \OCA\OpenRegister\Service\ExportService::MAX_PDF_EXPORT_ROWS}.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-return DataDownloadResponse<200,
	 *     'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'|'text/csv'|'application/pdf',
	 *     array{}>|JSONResponse
	 *
	 * @psalm-suppress NoValue
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/export-pdf-format/spec.md
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 10, period: 60)]
	#[Sheddable]
	public function export(string $register, string $schema, ObjectOperationsInterface $objectService): DataDownloadResponse|JSONResponse {
		// Set the register and schema context; the desk reuses what they resolved.
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		return $this->desk->serve(
			objectService: $objectService,
			call: new ExportCall(request: $this->request, user: $this->userSession->getUser())
		);
	}//end export()
}//end class
