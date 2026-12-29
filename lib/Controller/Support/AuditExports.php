<?php

/**
 * OpenRegister audit exports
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

use OCA\OpenRegister\BackgroundJob\ComplianceJobHandlesInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\LogServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Exports the audit log: the whole filtered log in one answer, or the audit page's list as a file or a queued job.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
 */
final class AuditExports {

	/**
	 * The log service.
	 *
	 * @var LogServiceInterface
	 */
	private readonly LogServiceInterface $logService;

	/**
	 * The audit page's keyset list and export.
	 *
	 * @var AuditTrailPageServiceInterface
	 */
	private readonly AuditTrailPageServiceInterface $auditPage;

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Reads the list parameters from the request.
	 *
	 * @var AuditListParams
	 */
	private readonly AuditListParams $listParams;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 * @param IRequest                     $request  The request to read.
	 */
	public function __construct(AuditTrailControllerServices $services, IRequest $request) {
		$this->logService = $services->log->logService;
		$this->auditPage = $services->log->auditPage;
		$this->userSession = $services->platform->userSession;
		$this->request = $request;
		$this->listParams = new AuditListParams(request: $request, dates: $services->dates);
	}//end __construct()

	/**
	 * Export every matching entry in one answer.
	 *
	 * @param mixed $format         The export format.
	 * @param bool  $includeChanges Whether the changes are included.
	 *
	 * @return JSONResponse The export, or 400 for an unknown format; other failures are thrown.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	public function all(mixed $format, bool $includeChanges): JSONResponse {
		try {
			$exportResult = $this->logService->exportLogs(format: $format, config: $this->exportConfig(includeChanges: $includeChanges));
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => 'Invalid export format: ' . $e->getMessage()], statusCode: 400);
		}

		return new JSONResponse(data: ['success' => true, 'data' => $this->data(exportResult: $exportResult)]);
	}//end all()

	/**
	 * The export request: the page's list when the request asks for a cursor or filters, else everything.
	 *
	 * @return JSONResponse The export, or 400 for an unknown format; other failures are thrown.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	public function requested(): JSONResponse {
		$format = $this->request->getParam('format', 'csv');
		$includeChanges = filter_var($this->request->getParam('includeChanges', true), FILTER_VALIDATE_BOOLEAN);
		if ($this->listParams->wantsCursor() === true || $this->listParams->pageFilters() !== []) {
			return $this->page(format: (string)$format, includeChanges: $includeChanges);
		}

		return $this->all(format: $format, includeChanges: $includeChanges);
	}//end requested()

	/**
	 * The log service's export config for the request's filters and search.
	 *
	 * @param bool $includeChanges Whether the changes are included.
	 *
	 * @return array<string, mixed> The config.
	 */
	private function exportConfig(bool $includeChanges): array {
		$params = $this->listParams->extractRequestParameters();

		return [
			'filters' => $params['filters'],
			'search' => $params['search'],
			'includeChanges' => $includeChanges,
			'includeMetadata' => filter_var($this->request->getParam('includeMetadata', false), FILTER_VALIDATE_BOOLEAN),
		];
	}//end exportConfig()

	/**
	 * Export the audit page's filtered list, with the chain fields on every row.
	 *
	 * Up to AuditTrailExportJob::INLINE_LIMIT rows the file is answered in the
	 * request; past it the export is queued and the requester is notified
	 * when the file is in their Files (202).
	 *
	 * @param string $format         csv, json, xml or txt.
	 * @param bool   $includeChanges Whether to include the change summary.
	 *
	 * @return JSONResponse The file, a 202 for a queued export, or a refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	public function page(string $format, bool $includeChanges): JSONResponse {
		try {
			$outcome = $this->exported(format: $format, includeChanges: $includeChanges);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($outcome['queued'] === true) {
			return $this->queued();
		}

		return $this->inline(outcome: $outcome);
	}//end page()

	/**
	 * Export the audit page's filtered list through the page service.
	 *
	 * @param string $format         csv, json, xml or txt.
	 * @param bool   $includeChanges Whether to include the change summary.
	 *
	 * @return array The page service's outcome (queued or the inline file).
	 */
	private function exported(string $format, bool $includeChanges): array {
		return $this->auditPage->export(
			query: $this->auditPage->query(filters: $this->listParams->pageFilters(), search: $this->searchTerm()),
			format: $format,
			includeChanges: $includeChanges,
			actor: $this->userSession->getUser()?->getUID()
		);
	}//end exported()

	/**
	 * The search term of the request, or null.
	 *
	 * @return mixed The term.
	 */
	private function searchTerm(): mixed {
		return ($this->request->getParam('search') ?? $this->request->getParam('_search'));
	}//end searchTerm()

	/**
	 * The `data` of an export answer: the content, its file name, content type and size in bytes.
	 *
	 * @param array $exportResult The log service's export result.
	 *
	 * @return array{content: mixed, filename: mixed, contentType: mixed, size: int}
	 */
	private function data(array $exportResult): array {
		$content     = $exportResult['content'];
		$contentSize = 0;
		if (is_string($content) === true) {
			$contentSize = strlen($content);
		}

		return [
			'content' => $content,
			'filename' => $exportResult['filename'],
			'contentType' => $exportResult['contentType'],
			'size' => $contentSize,
		];
	}//end data()

	/**
	 * The 202 of an export too large to answer in the request.
	 *
	 * @return JSONResponse Says the file arrives in the requester's Files.
	 */
	private function queued(): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'queued' => true,
				'message' => sprintf(
					'More than %d entries match. The export runs in the background and you get a notification when the file is in your Files under "%s".',
					ComplianceJobHandlesInterface::AUDIT_TRAIL_EXPORT_INLINE_LIMIT,
					ComplianceJobHandlesInterface::AUDIT_TRAIL_EXPORT_FOLDER
				),
			],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end queued()

	/**
	 * The file of an export answered in the request.
	 *
	 * @param array $outcome The export outcome: its `file` and `rows`.
	 *
	 * @return JSONResponse The file content, name, type, size and row count.
	 */
	private function inline(array $outcome): JSONResponse {
		$file = $outcome['file'];

		return new JSONResponse(
			data: [
				'success' => true,
				'data' => [
					'content' => $file['content'],
					'filename' => $file['filename'],
					'contentType' => $file['contentType'],
					'size' => strlen((string)$file['content']),
					'rows' => $outcome['rows'],
				],
			]
		);
	}//end inline()
}//end class
