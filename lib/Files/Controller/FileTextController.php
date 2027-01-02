<?php

/**
 * OpenRegister File Text Controller
 *
 * Controller for file text management operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller;

use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use InvalidArgumentException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use OCP\IRequest;

/**
 * FileTextController
 *
 * Controller for file text management operations.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 * @author   OpenRegister Team
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class FileTextController extends Controller {

	use RequiresJsonBodyTrait;

	/**
	 * The controller's injected services.
	 *
	 * @var FileTextControllerServices
	 */
	private readonly FileTextControllerServices $services;

	/**
	 * Whether the caller can open a file.
	 *
	 * @var CallerFileAccess
	 */
	private readonly CallerFileAccess $fileAccess;

	/**
	 * The helpers that answer parts of the routes: manual entities, PDF failures, anonymize options.
	 *
	 * @var FileTextEndpoints
	 */
	private readonly FileTextEndpoints $endpoints;




	/**
	 * Constructor
	 *
	 * @param IRequest $request Request object
	 * @param FileTextControllerServices $services The file text controller services.
	 */
	public function __construct(
		IRequest $request,
		FileTextControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->fileAccess = new CallerFileAccess(
			fileReadScope: $services->domain->options->scopes->read,
			userSession: $services->session->userSession,
			rootFolder: $services->platform->rootFolder,
			fileChangeScope: $services->domain->options->scopes->change
		);
		$this->endpoints = new FileTextEndpoints(request: $request, services: $services);
	}//end __construct()


	/**
	 * Whether the current session user can access the given Nextcloud file.
	 *
	 * Resolves the file through the caller's own user folder so Nextcloud's
	 * share/permission ACLs apply. A file the user cannot access resolves to
	 * no node — preventing IDOR where a caller forces (re-)extraction of
	 * arbitrary file IDs they do not own.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return bool True when the file is reachable in the caller's user folder.
	 */
	private function hasFileAccess(int $fileId): bool {
		return $this->fileAccess->mayOpen(fileId: $fileId);
	}//end hasFileAccess()

	/**
	 * Check whether the currently authenticated user is a Nextcloud administrator.
	 *
	 * The bulk extraction endpoint processes pending files across the whole
	 * instance, so it is admin-only.
	 *
	 * @return bool True if a user is signed in and belongs to the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		return $this->services->session->isAdmin();
	}//end isCurrentUserAdmin()

	/**
	 * Get extracted text for a file
	 *
	 * @param int $fileId Nextcloud file ID
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with file text or error
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md
	 * @spec openspec/changes/archive/2026-11-29-search-file-text-and-vector-facade/tasks.md#task-1.1
	 */
	public function getFileText(int $fileId): JSONResponse {
		// IDOR guard: the text of a file is its content, so it is served only
		// to a caller who can open the file. 404 either way, so the answer
		// does not tell a stranger which file ids exist.
		if ($this->hasFileAccess(fileId: $fileId) === false) {
			return self::fileTextNotFound(fileId: $fileId);
		}

		try {
			return $this->extractedTextResponse(
				fileId: $fileId,
				read: $this->services->domain->textExtractor->readExtractedText(fileId: $fileId)
			);
		} catch (\Exception $e) {
			return $this->failed(failure: ['action' => 'Failed to get file text', 'message' => 'Failed to retrieve file text', 'fileId' => $fileId], e: $e);
		}//end try
	}//end getFileText()

	/**
	 * The 404 for a file whose text the caller may not read, or that does not exist.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The 404.
	 */
	private static function fileTextNotFound(int $fileId): JSONResponse {
		return new JSONResponse(
			data: ['success' => false, 'message' => 'File not found.', 'fileId' => $fileId, 'file_id' => $fileId],
			statusCode: 404
		);
	}//end fileTextNotFound()

	/**
	 * The answer to a read of a file's extracted text.
	 *
	 * @param int        $fileId The file id.
	 * @param array|null $read   The extracted text, chunk count and time, or null when none yet.
	 *
	 * @return JSONResponse The text, or 404 when nothing has been extracted.
	 */
	private function extractedTextResponse(int $fileId, ?array $read): JSONResponse {
		if ($read === null) {
			return self::noExtractedText(fileId: $fileId);
		}

		return new JSONResponse(data: self::extractedTextBody(fileId: $fileId, read: $read));
	}//end extractedTextResponse()

	/**
	 * The body of a read of a file's extracted text.
	 *
	 * `fileId`, `text`, `chunkCount` and `extractedAt` are the published
	 * shape; `file_id` and `length` stay for callers of the earlier answer.
	 *
	 * @param int   $fileId The file id.
	 * @param array $read   The extracted text, chunk count and time.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function extractedTextBody(int $fileId, array $read): array {
		return [
			'success'     => true,
			'fileId'      => $fileId,
			'text'        => $read['text'],
			'chunkCount'  => $read['chunkCount'],
			'extractedAt' => $read['extractedAt'],
			'file_id'     => $fileId,
			'length'      => strlen($read['text']),
		];
	}//end extractedTextBody()

	/**
	 * The 404 for a file nothing has been extracted from yet.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The 404.
	 */
	private static function noExtractedText(int $fileId): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => false,
				'message' => 'No text has been extracted from this file yet.',
				'fileId'  => $fileId,
				'file_id' => $fileId,
			],
			statusCode: 404
		);
	}//end noExtractedText()

	/**
	 * Store text a caller already extracted as the content of a file, with its word boxes.
	 *
	 * Body `{text, words?, entityTypes?}`: `words` is `[{text, page, box: {x, y, w, h}}]`
	 * with the box relative to the image (0 to 1). The text is chunked and searched
	 * like extracted text, entities are detected in it, and the words let a finding
	 * on a scan or a photo be placed and burned when the file is anonymised. The
	 * caller must be able to change the file; the answer is the stored text's shape,
	 * as `GET` gives it.
	 *
	 * @param int $fileId Nextcloud file ID
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse 200 with the stored text, 400 on a bad body, 403 or 404 without access.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function provideFileText(int $fileId): JSONResponse {
		$refusal = $this->refuseNonJsonBody(route: 'PUT /api/files/{fileId}/text');
		if ($refusal !== null) {
			return $refusal;
		}

		// Same 404 as GET for a file the caller cannot open, so ids are not probed.
		if ($this->hasFileAccess(fileId: $fileId) === false) {
			return $this->providedTextFailure(refusal: ['message' => 'File not found.', 'fileId' => $fileId], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->fileAccess->mayChange(fileId: $fileId) === false) {
			$refusal = ['message' => 'You may not change this file.', 'fileId' => $fileId];
			return $this->providedTextFailure(refusal: $refusal, statusCode: Http::STATUS_FORBIDDEN);
		}

		return ($this->storeProvidedText(fileId: $fileId) ?? $this->getFileText(fileId: $fileId));
	}//end provideFileText()

	/**
	 * Store the request body's text as the file's content; null when stored, else the refusal or the 500.
	 *
	 * @param int $fileId The file id the caller may change.
	 *
	 * @return JSONResponse|null Null when the text was stored.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	private function storeProvidedText(int $fileId): ?JSONResponse {
		try {
			$this->services->domain->textExtractor->extractFromProvidedText(request: $this->endpoints->providedText->requestFor(fileId: $fileId));
		} catch (InvalidArgumentException $e) {
			return $this->providedTextFailure(refusal: ['message' => $e->getMessage(), 'fileId' => $fileId], statusCode: Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException) {
			return $this->providedTextFailure(refusal: ['message' => 'File not found.', 'fileId' => $fileId], statusCode: Http::STATUS_NOT_FOUND);
		} catch (\Exception $e) {
			$failure = ['action' => 'Failed to store provided file text', 'message' => 'Failed to store the provided text', 'fileId' => $fileId];
			return $this->failed(failure: $failure, e: $e);
		}

		return null;
	}//end storeProvidedText()


	/**
	 * A refused provided-text request.
	 *
	 * @param array{message: string, fileId: int} $refusal    The message for the caller and the file.
	 * @param int                                 $statusCode The HTTP status.
	 *
	 * @return JSONResponse The response.
	 */
	private function providedTextFailure(array $refusal, int $statusCode): JSONResponse {
		return new JSONResponse(data: ['success' => false] + $refusal, statusCode: $statusCode);
	}//end providedTextFailure()

	/**
	 * Bulk extract text from multiple files
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with bulk extraction result
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function bulkExtract(): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['success' => false, 'message' => 'Admin privileges required'], 403);
		}

		try {
			$result = $this->services->domain->textExtractor->extractPendingFiles($this->requestedBulkLimit());

			return new JSONResponse(data: self::bulkExtractSummary(result: $result));
		} catch (\Exception $e) {
			return $this->failed(failure: ['action' => 'Failed bulk extraction', 'message' => 'Bulk extraction failed'], e: $e);
		}//end try
	}//end bulkExtract()

	/**
	 * The number of pending files a bulk extraction may take, from 1 to 500.
	 *
	 * Floor as well as ceiling: `?limit=0` used to reach the service, which
	 * then walked nothing and answered `processed 0, failed 0, total 0` — a
	 * success indistinguishable from "the queue is empty". Max 500 at once.
	 *
	 * @return int The limit.
	 */
	private function requestedBulkLimit(): int {
		$limit = (int)$this->request->getParam('limit', 100);

		return max(1, min($limit, 500));
	}//end requestedBulkLimit()

	/**
	 * The answer of a bulk extraction.
	 *
	 * @param array<string, mixed> $result The counters of the extraction run.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private static function bulkExtractSummary(array $result): array {
		return [
			'success' => true,
			'processed' => $result['processed'],
			'failed' => $result['failed'],
			'total' => $result['total'],
			// True when the walk stopped on MAX_PENDING_WINDOWS rather than
			// on an empty queue. Without it a truncated run is
			// indistinguishable from a finished one in the counters alone.
			'truncated' => ($result['truncated'] ?? false),
		];
	}//end bulkExtractSummary()

	/**
	 * Get file text extraction statistics
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with extraction stats, or 403 for a non-administrator
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function getStats(): JSONResponse {
		// The instance-wide extraction counters are for administrators, as on
		// GET /api/files/stats (FileExtractionController::stats()).
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['success' => false, 'message' => 'Admin privileges required'], 403);
		}

		try {
			return self::statsResponse(stats: $this->services->domain->textExtractor->getStats());
		} catch (\Exception $e) {
			return $this->failed(failure: ['action' => 'Failed to get stats', 'message' => 'Failed to retrieve statistics'], e: $e);
		}//end try
	}//end getStats()

	/**
	 * The answer carrying the extraction statistics.
	 *
	 * @param array<string, mixed> $stats The statistics.
	 *
	 * @return JSONResponse The response.
	 */
	private static function statsResponse(array $stats): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'stats' => $stats,
			]
		);
	}//end statsResponse()

	/**
	 * Delete file text by file ID
	 *
	 * @param int $fileId Nextcloud file ID
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with deletion result
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function deleteFileText(int $fileId): JSONResponse {
		// IDOR guard: deletion targets a file by id — only permit it for files
		// the caller can access (guards the stub before it is implemented).
		if ($this->hasFileAccess(fileId: $fileId) === false) {
			return self::fileNotFoundOrDenied();
		}

		try {
			// TextExtractionService works with chunks.
			// TODO: Implement chunk deletion for file.
			return self::chunkDeletionNotImplemented();
		} catch (\Exception $e) {
			return $this->failed(failure: ['action' => 'Failed to delete file text', 'message' => 'Failed to delete file text', 'fileId' => $fileId], e: $e);
		}//end try
	}//end deleteFileText()

	/**
	 * The 501 that says file text is deleted per chunk, not per file, for now.
	 *
	 * @return JSONResponse The 501.
	 */
	private static function chunkDeletionNotImplemented(): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => false,
				'message' => 'Chunk deletion not yet implemented. Use chunk-based endpoints.',
			],
			statusCode: 501
		);
	}//end chunkDeletionNotImplemented()

	/**
	 * Anonymize a file by replacing detected entities with placeholders
	 *
	 * Creates a new anonymized copy of the file with all detected PII entities
	 * replaced by placeholders in the format [ENTITY_TYPE: key].
	 * The original file remains unchanged.
	 *
	 * Accepts an optional `preserveStructure` request param (REQ-ORTPR-004):
	 * PDF only, tri-state (absent/empty = auto — preserve iff the input is a
	 * tagged PDF). The response carries a `structurePreservation` block for
	 * PDF inputs (REQ-ORTPR-003) — omitted for DOCX/ODT/text.
	 *
	 * @param int $fileId Nextcloud file ID to anonymize
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with anonymization result
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) Sequential independent request-param guards
	 *                                          (scope, dossierKey, preserveStructure) and a
	 *                                          response-shape guard — not nested branching.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function anonymizeFile(int $fileId): JSONResponse {
		if ($this->hasFileAccess(fileId: $fileId) === false) {
			return self::fileNotFoundOrDenied();
		}

		try {
			$this->logAnonymizing(fileId: $fileId);

			return $this->anonymize(fileId: $fileId);
		} catch (ReviewRequiredException $e) {
			return new JSONResponse(data: $e->toRefusal(), statusCode: Http::STATUS_CONFLICT);
		} catch (PdfAnonymisationException $e) {
			return $this->endpoints->pdfFailures->respond(exception: $e, fileId: $fileId);
		} catch (\Exception $e) {
			return $this->unexpectedAnonymizeFailure(exception: $e, fileId: $fileId);
		}//end try
	}//end anonymizeFile()

	/**
	 * Log the start of an anonymisation.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 */
	private function logAnonymizing(int $fileId): void {
		$this->services->session->logger->info(
			message: '[FileTextController] Anonymizing file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'file_id' => $fileId]
		);
	}//end logAnonymizing()

	/**
	 * The 404 for a file the caller cannot open, which does not tell whether it exists.
	 *
	 * @return JSONResponse The 404.
	 */
	private static function fileNotFoundOrDenied(): JSONResponse {
		return new JSONResponse(
			data: ['success' => false, 'message' => 'File not found or access denied'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end fileNotFoundOrDenied()

	/**
	 * The 500 of an anonymisation that failed for a reason no other answer covers.
	 *
	 * @param \Exception $exception The failure.
	 * @param int        $fileId    The file id.
	 *
	 * @return JSONResponse The failure, with the exception message only.
	 */
	private function unexpectedAnonymizeFailure(\Exception $exception, int $fileId): JSONResponse {
		// PII-redacted (ADR-005): only the exception message and the file id are surfaced.
		$this->services->session->logger->error(
			message: '[FileTextController] Failed to anonymize file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'file_id' => $fileId, 'error' => $exception->getMessage()]
		);

		return new JSONResponse(
			data: ['success' => false, 'message' => 'Failed to anonymize file: ' . $exception->getMessage()],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end unexpectedAnonymizeFailure()

	/**
	 * Anonymise a file the caller may open, under the requested profile, scope and key.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The anonymised file and what is left of its entities, or a refusal.
	 *
	 * @throws ReviewRequiredException   When the profile asks for a review first.
	 * @throws PdfAnonymisationException When a PDF cannot be anonymised.
	 * @throws \Exception                When anonymisation fails otherwise.
	 */
	private function anonymize(int $fileId): JSONResponse {
		$fileNode = $this->services->domain->fileService->getFileById($fileId);
		$plan     = $this->endpoints->planner->plan(fileId: $fileId, fileNode: $fileNode);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		// The anonymizeDocument call marks the relation rows itself, so this controller MUST NOT
		// mark them again (a second UPDATE would overwrite anonymized_value).
		$anonymizedFile = $this->services->domain->fileService->anonymizeDocument(
			node: $fileNode,
			anonymization: $this->endpoints->anonymizeOptions->documentFor(plan: $plan)
		);

		$report = $this->endpoints->report;
		return $report->response(
			responseData: $report->responseData(plan: $plan, fileIds: $report->fileIds(fileId: $fileId, anonymizedFile: $anonymizedFile))
		);
	}//end anonymize()


	/**
	 * Log a failed file-text action and answer 500.
	 *
	 * @param array{action: string, message: string, fileId?: int} $failure What failed, as the log and as the response name it,
	 *                                                              and the file when the action had one.
	 * @param \Exception                                           $e       The failure.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function failed(array $failure, \Exception $e): JSONResponse {
		$context = ['file' => __FILE__, 'line' => __LINE__];
		if (isset($failure['fileId']) === true) {
			$context['file_id'] = $failure['fileId'];
		}

		$context['error'] = $e->getMessage();
		$this->services->session->logger->error(message: '[FileTextController] '.$failure['action'], context: $context);

		return new JSONResponse(
			data: ['success' => false, 'message' => $failure['message'].': '.$e->getMessage()],
			statusCode: 500
		);
	}//end failed()

	/**
	 * Add an operator-supplied manual entity to a file.
	 *
	 * Implements `manual-entity-anonymisation`: takes an operator-typed
	 * value + type, performs chunk-aware string matching against the
	 * file's extracted text, creates (or reuses) the catalogue entry,
	 * and inserts one `EntityRelation` row per occurrence found.
	 *
	 * Idempotent: re-calling for the same value on the same file does
	 * NOT create duplicate relation rows. Zero-match responses are
	 * non-errors (HTTP 200 with a `message` field).
	 *
	 * Request body:
	 *
	 *     {
	 *         "value":         "Jan Jansen",     // required
	 *         "type":          "PERSON",          // required
	 *         "category":      "name",            // optional
	 *         "wholeWord":     true,              // optional, default true
	 *         "caseSensitive": true               // optional, default true
	 *     }
	 *
	 * @param int $fileId Nextcloud file ID the manual entity applies to.
	 *
	 * @return JSONResponse 201 on matches found, 200 on zero matches, 4xx/5xx on failure.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function addManualEntity(int $fileId): JSONResponse {
		$refusal = $this->refuseNonJsonBody(route: 'POST /api/files/{fileId}/manual-entities');
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->endpoints->manualEntities->add(fileId: $fileId);
	}//end addManualEntity()

}//end class
