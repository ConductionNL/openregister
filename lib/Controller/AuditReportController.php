<?php

/**
 * AuditReportController — the downloadable audit report of a register, an actor and a period.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\AuditReportServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Audit\AuditReportFile;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * GET /api/reports/audit: administrators only.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class AuditReportController extends Controller {

	/**
	 * The format a request without one gets.
	 *
	 * @var string
	 */
	private const DEFAULT_FORMAT = 'xlsx';

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request      The request.
	 * @param IUserSession        $userSession  The caller.
	 * @param IGroupManager       $groupManager Tells an administrator from anyone else.
	 * @param AuditReportServices $services     Resolves the register, builds and writes the report, logs a failure.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly AuditReportServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The audit report as a file: `register` (slug or id), `userId`, `from`, `to`, `format` (xlsx, ods or csv).
	 *
	 * The in-body check admits only an administrator; anyone else gets 403 before anything is read.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or 400/401/403/404/500.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function audit(): DataDownloadResponse|JSONResponse {
		$refusal = $this->callerRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$format = strtolower(trim((string)$this->request->getParam('format', self::DEFAULT_FORMAT)));
		if (isset(AuditReportFile::FORMATS[$format]) === false) {
			return $this->unsupportedFormat(format: $format);
		}

		return $this->downloadFor(register: trim((string)$this->request->getParam('register', '')), format: $format);
	}//end audit()

	/**
	 * The report of the register a request names, or 404 when there is no such register.
	 *
	 * @param string $register The requested register, by id or slug; empty for all.
	 * @param string $format The report format.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function downloadFor(string $register, string $format): DataDownloadResponse|JSONResponse {
		try {
			$registerId = $this->registerId(register: $register);
		} catch (Throwable) {
			return new JSONResponse(data: ['error' => sprintf('Register "%s" not found.', $register)], statusCode: 404);
		}

		return $this->download(registerId: $registerId, format: $format);
	}//end downloadFor()

	/**
	 * The refusal of a caller who may not generate the report: 401 when nobody is signed in, 403 for a non-administrator.
	 *
	 * @return JSONResponse|null The refusal, or null for an administrator.
	 */
	private function callerRefusal(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
		}

		if ($this->groupManager->isAdmin($user->getUID()) === false) {
			return new JSONResponse(data: ['error' => 'Only administrators may generate audit reports.'], statusCode: 403);
		}

		return null;
	}//end callerRefusal()

	/**
	 * The 400 for a format the report cannot be written in.
	 *
	 * @param string $format The requested format.
	 *
	 * @return JSONResponse The refusal, naming the supported formats.
	 */
	private function unsupportedFormat(string $format): JSONResponse {
		return new JSONResponse(
			data: ['error' => sprintf('Unsupported format "%s"; use %s.', $format, implode(', ', array_keys(AuditReportFile::FORMATS)))],
			statusCode: 400
		);
	}//end unsupportedFormat()

	/**
	 * The id of the requested register, or null when none was asked for.
	 *
	 * @param string $register The register's slug or id, '' for every register.
	 *
	 * @return integer|null The register id.
	 *
	 * @throws Throwable When the register cannot be found.
	 */
	private function registerId(string $register): ?int {
		if ($register === '') {
			return null;
		}

		return (int)$this->services->registers->find(id: $register, _rbac: false, _multitenancy: false)->getId();
	}//end registerId()

	/**
	 * Build and write the report, turning a bad period into 400 and any other failure into a logged 500.
	 *
	 * @param integer|null $registerId The register, or null for every register.
	 * @param string       $format     A supported format.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or 400/500.
	 */
	private function download(?int $registerId, string $format): DataDownloadResponse|JSONResponse {
		try {
			$written = $this->writtenReport(registerId: $registerId, format: $format);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		} catch (Throwable $e) {
			$this->services->logger->error('[AuditReportController] audit report failed', ['exception' => $e]);

			return new JSONResponse(data: ['error' => 'The audit report could not be generated.'], statusCode: 500);
		}

		return new DataDownloadResponse(data: $written['bytes'], filename: $written['filename'], contentType: $written['mime']);
	}//end download()

	/**
	 * The report for the requested actor and period, written in the format.
	 *
	 * @param integer|null $registerId The register, or null for every register.
	 * @param string       $format     A supported format.
	 *
	 * @return array{bytes: string, filename: string, mime: string} The written file.
	 */
	private function writtenReport(?int $registerId, string $format): array {
		$built = $this->services->report->build(
			registerId: $registerId,
			userId: $this->param(name: 'userId'),
			from: $this->param(name: 'from'),
			to: $this->param(name: 'to')
		);

		return $this->services->file->write(report: $built, format: $format);
	}//end writtenReport()

	/**
	 * A text parameter, or null when absent or blank.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null The trimmed value.
	 */
	private function param(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end param()
}//end class
