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
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\PolicyContextParam;
use OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;
use InvalidArgumentException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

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
	/**
	 * The HTTP status of each manual entity failure other than `forbidden`.
	 *
	 * An unknown reason answers 500.
	 *
	 * @var array<string,int>
	 */
	private const MANUAL_ENTITY_STATUS = [
		ManualEntityException::REASON_FILE_NOT_EXTRACTED => Http::STATUS_UNPROCESSABLE_ENTITY,
		ManualEntityException::REASON_REGEX_COMPILE_FAILURE => Http::STATUS_BAD_REQUEST,
		ManualEntityException::REASON_UNSUPPORTED_ENTITY_TYPE => Http::STATUS_BAD_REQUEST,
		ManualEntityException::REASON_INTERNAL_ERROR => Http::STATUS_INTERNAL_SERVER_ERROR,
	];

	use RequiresJsonBodyTrait;

	/**
	 * Text extraction service
	 *
	 * @var TextExtractionService
	 */
	private readonly TextExtractionService $textExtractor;

	/**
	 * File service for file operations
	 *
	 * @var FileServiceInterface
	 */
	private readonly FileServiceInterface $fileService;

	/**
	 * Entity relation mapper
	 *
	 * @var EntityRelationMapperInterface
	 */
	private readonly EntityRelationMapperInterface $entityRelationMapper;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Orchestrator for the manual-entity write path
	 *
	 * @var ManualEntityService
	 */
	private readonly ManualEntityService $manualEntityService;

	/**
	 * The redaction profile an anonymisation runs under; null when the policy is not wired.
	 *
	 * @var RedactionProfileApplierInterface|null
	 */
	private readonly ?RedactionProfileApplierInterface $profiles;

	/**
	 * The session bundle, which answers the admin check.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * Session user accessor (for the manual-entity endpoint)
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Whether the caller can open a file.
	 *
	 * @var CallerFileAccess
	 */
	private readonly CallerFileAccess $fileAccess;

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
		$this->textExtractor = $services->domain->textExtractor;
		$this->fileService = $services->domain->fileService;
		$this->entityRelationMapper = $services->mappers->entityRelationMapper;
		$this->logger = $services->session->logger;
		$this->manualEntityService = $services->domain->manualEntityService;
		$this->profiles = $services->domain->profiles;
		$this->userSession = $services->session->userSession;
		$this->session = $services->session;
		$this->fileAccess = new CallerFileAccess(
			fileReadScope: $services->domain->fileReadScope,
			userSession: $services->session->userSession,
			rootFolder: $services->platform->rootFolder,
			fileChangeScope: $services->domain->fileChangeScope
		);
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
		return $this->session->isAdmin();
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
				read: $this->textExtractor->readExtractedText(fileId: $fileId)
			);
		} catch (\Exception $e) {
			return $this->failed(action: 'Failed to get file text', message: 'Failed to retrieve file text', e: $e, fileId: $fileId);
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
			return $this->providedTextFailure(message: 'File not found.', fileId: $fileId, statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->fileAccess->mayChange(fileId: $fileId) === false) {
			return $this->providedTextFailure(message: 'You may not change this file.', fileId: $fileId, statusCode: Http::STATUS_FORBIDDEN);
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
			$this->textExtractor->extractFromProvidedText(request: $this->providedTextRequest(fileId: $fileId));
		} catch (InvalidArgumentException $e) {
			return $this->providedTextFailure(message: $e->getMessage(), fileId: $fileId, statusCode: Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException) {
			return $this->providedTextFailure(message: 'File not found.', fileId: $fileId, statusCode: Http::STATUS_NOT_FOUND);
		} catch (\Exception $e) {
			return $this->failed(action: 'Failed to store provided file text', message: 'Failed to store the provided text', e: $e, fileId: $fileId);
		}

		return null;
	}//end storeProvidedText()

	/**
	 * The request body's text, words and policy context as a provided-text request.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return ProvidedTextRequest The provided-text request; an invalid body throws InvalidArgumentException.
	 */
	private function providedTextRequest(int $fileId): ProvidedTextRequest {
		return (new ProvidedTextBody())->toRequest(
			fileId: $fileId,
			params: $this->request->getParams(),
			policyContext: (new PolicyContextParam())->from(request: $this->request)
		);
	}//end providedTextRequest()

	/**
	 * A refused provided-text request.
	 *
	 * @param string $message    The message for the caller.
	 * @param int    $fileId     The file.
	 * @param int    $statusCode The HTTP status.
	 *
	 * @return JSONResponse The response.
	 */
	private function providedTextFailure(string $message, int $fileId, int $statusCode): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'message' => $message, 'fileId' => $fileId], statusCode: $statusCode);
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
			$result = $this->textExtractor->extractPendingFiles($this->requestedBulkLimit());

			return new JSONResponse(data: self::bulkExtractSummary(result: $result));
		} catch (\Exception $e) {
			return $this->failed(action: 'Failed bulk extraction', message: 'Bulk extraction failed', e: $e);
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
			return self::statsResponse(stats: $this->textExtractor->getStats());
		} catch (\Exception $e) {
			return $this->failed(action: 'Failed to get stats', message: 'Failed to retrieve statistics', e: $e);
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
			return $this->failed(action: 'Failed to delete file text', message: 'Failed to delete file text', e: $e, fileId: $fileId);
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
			return $this->pdfAnonymisationFailure(exception: $e, fileId: $fileId);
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
		$this->logger->info(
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
		$this->logger->error(
			message: '[FileTextController] Failed to anonymize file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'file_id' => $fileId, 'error' => $exception->getMessage()]
		);

		return $this->anonymizeFailure(
			message: 'Failed to anonymize file: ' . $exception->getMessage(),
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
		$fileNode = $this->fileService->getFileById($fileId);
		$plan     = $this->anonymizationPlan(fileId: $fileId, fileNode: $fileNode);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		// The anonymizeDocument call marks the relation rows itself, so this controller MUST NOT
		// mark them again (a second UPDATE would overwrite anonymized_value).
		$anonymizedFile = $this->fileService->anonymizeDocument(node: $fileNode, anonymization: $this->documentAnonymization(plan: $plan));

		return $this->anonymizedFileResponse(
			responseData: $this->anonymizedResponseData(plan: $plan, fileIds: $this->anonymizedFileIds(fileId: $fileId, anonymizedFile: $anonymizedFile))
		);
	}//end anonymize()

	/**
	 * The anonymisation of a plan's entities under its profile and the requested options.
	 *
	 * @param array{0: array<int, array<string, mixed>>, 1: array<string, mixed>|null} $plan The entities and profile.
	 *
	 * @return DocumentAnonymization The anonymisation.
	 */
	private function documentAnonymization(array $plan): DocumentAnonymization {
		return new DocumentAnonymization(
			entities: $plan[0],
			scope: $this->requestedPlaceholderScope(),
			fileKey: $this->requestedDossierKey(),
			preserveStructure: $this->requestedPreserveStructure(),
			profile: $plan[1]
		);
	}//end documentAnonymization()

	/**
	 * The response body of a finished anonymisation, with what is left of its entities.
	 *
	 * @param array{0: array<int, array<string, mixed>>, 1: array<string, mixed>|null} $plan    The entities and profile.
	 * @param array<string, mixed>                                                      $fileIds The original and anonymised file ids.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function anonymizedResponseData(array $plan, array $fileIds): array {
		[$entities, $profile] = $plan;
		$residualEntities     = $this->fileService->getLastResidualEntities();
		$isComplete           = (count($residualEntities) === 0);

		return ['success' => true, 'complete' => $isComplete, 'message' => $this->anonymizedMessage(isComplete: $isComplete)]
			+ $fileIds
			+ ['entities_replaced' => count($entities), 'residual_count' => count($residualEntities), 'residual_entities' => $residualEntities]
			+ ['profile' => self::profileSummary(profile: $profile)];
	}//end anonymizedResponseData()

	/**
	 * Check that a file may be anonymised and pick the entities to replace under the requested profile.
	 *
	 * @param int       $fileId   The file id.
	 * @param File|null $fileNode The file node.
	 *
	 * @return JSONResponse|array The refusal, or [entities, profile].
	 */
	private function anonymizationPlan(int $fileId, ?File $fileNode): JSONResponse|array {
		$refusal = $this->anonymizeRefusal(fileNode: $fileNode);
		if ($refusal !== null) {
			return $refusal;
		}

		// The anonymised copy is a new file in the original's folder, so an
		// object's file needs the object's addFiles right, not only read.
		if ($this->fileAccess->objectAllowsAddingBeside(fileId: $fileId) === false) {
			return $this->anonymizeFailure(message: 'You may not add files to this file\'s folder', statusCode: Http::STATUS_FORBIDDEN);
		}

		return $this->detectedPlan(entities: $this->anonymizationEntities(fileId: $fileId));
	}//end anonymizationPlan()

	/**
	 * The plan for a file's detected entities, or the refusal when none were detected.
	 *
	 * @param array<int, array<string, mixed>> $entities The detected entities.
	 *
	 * @return JSONResponse|array The refusal, or [entities, profile].
	 */
	private function detectedPlan(array $entities): JSONResponse|array {
		if ($entities === []) {
			return $this->anonymizeFailure(
				message: 'No entities detected in this file. Run text extraction first.',
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->profiledPlan(entities: $entities);
	}//end detectedPlan()

	/**
	 * The entities the requested redaction profile replaces, with the profile, or the refusal.
	 *
	 * @param array<int, array<string, mixed>> $entities The detected entities.
	 *
	 * @return JSONResponse|array The refusal (unknown profile, or nothing left to replace), or [entities, profile].
	 */
	private function profiledPlan(array $entities): JSONResponse|array {
		try {
			[$entities, $profile] = $this->underProfile(entities: $entities);
		} catch (InvalidArgumentException $unknownProfile) {
			return $this->anonymizeFailure(message: $unknownProfile->getMessage(), statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		if ($entities === []) {
			return $this->anonymizeFailure(
				message: 'The redaction profile keeps every entity in this file visible; nothing to replace.',
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return [$entities, $profile];
	}//end profiledPlan()

	/**
	 * Log a failed file-text action and answer 500.
	 *
	 * @param string     $action  What failed, as the log names it.
	 * @param string     $message What failed, as the response names it.
	 * @param \Exception $e       The failure.
	 * @param int|null   $fileId  The file, when the action had one.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function failed(string $action, string $message, \Exception $e, ?int $fileId=null): JSONResponse {
		$context = ['file' => __FILE__, 'line' => __LINE__];
		if ($fileId !== null) {
			$context['file_id'] = $fileId;
		}

		$context['error'] = $e->getMessage();
		$this->logger->error(message: '[FileTextController] '.$action, context: $context);

		return new JSONResponse(
			data: ['success' => false, 'message' => $message.': '.$e->getMessage()],
			statusCode: 500
		);
	}//end failed()

	/**
	 * The response that refuses an anonymisation before it starts, if any.
	 *
	 * @param File|null $fileNode The file to anonymise, null when it was not found.
	 *
	 * @return JSONResponse|null 404 for a missing file, 400 for an anonymised copy, null to proceed.
	 */
	private function anonymizeRefusal(?File $fileNode): ?JSONResponse {
		if ($fileNode === null) {
			return $this->anonymizeFailure(message: 'File not found', statusCode: Http::STATUS_NOT_FOUND);
		}

		if (strpos($fileNode->getName(), '_anonymized') !== false) {
			return $this->anonymizeFailure(message: 'File is already anonymized', statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end anonymizeRefusal()

	/**
	 * A failed anonymisation response.
	 *
	 * @param string $message    The message for the caller.
	 * @param int    $statusCode The HTTP status.
	 *
	 * @return JSONResponse The response.
	 */
	private function anonymizeFailure(string $message, int $statusCode): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'message' => $message], statusCode: $statusCode);
	}//end anonymizeFailure()

	/**
	 * The entities under the redaction profile this call runs with, and that profile.
	 *
	 * The profile comes from the request's `policyContext` (`profile`, `documentType`),
	 * else a binding or the organisation default; without the redaction policy wired
	 * the entities stand as they are.
	 *
	 * @param array<int, array<string, mixed>> $entities The reviewed entities.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>|null}
	 *
	 * @throws InvalidArgumentException When the call names an unknown profile or two profiles bind its type.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function underProfile(array $entities): array {
		$profiles = $this->profiles;
		if ($profiles === null) {
			return [$entities, null];
		}

		$applied = $profiles->apply(entities: $entities, policyContext: (new PolicyContextParam())->from(request: $this->request));

		return [$applied['entities'], $applied['profile']];
	}//end underProfile()

	/**
	 * The profile as the answer names it: without its mask forms.
	 *
	 * @param array<string, mixed>|null $profile The profile the run was under.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function profileSummary(?array $profile): ?array {
		if ($profile === null) {
			return null;
		}

		unset($profile['maskForms']);

		return $profile;
	}//end profileSummary()

	/**
	 * The detected entities of a file, one per distinct value, in the shape anonymizeDocument expects.
	 *
	 * Rows the operator flagged with skip_anonymization=true are excluded by the mapper.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array<int, array{text: string, entityType: string, key: string}> The entities.
	 */
	private function anonymizationEntities(int $fileId): array {
		$entities        = [];
		$processedValues = [];
		foreach ($this->entityRelationMapper->findEntitiesForAnonymization($fileId) as $entity) {
			$value = $entity['entity_value'];
			if (isset($processedValues[$value]) === true) {
				continue;
			}

			$processedValues[$value] = true;
			$entities[] = self::anonymizationEntity(entity: $entity);
		}

		$this->logEntitiesFound(fileId: $fileId, entities: $entities);

		return $entities;
	}//end anonymizationEntities()

	/**
	 * Log how many entities a file has to anonymise, when it has any.
	 *
	 * @param int                              $fileId   The file id.
	 * @param array<int, array<string, mixed>> $entities The entities.
	 *
	 * @return void
	 */
	private function logEntitiesFound(int $fileId, array $entities): void {
		if ($entities === []) {
			return;
		}

		$this->logger->debug(
			message: '[FileTextController] Found entities to anonymize',
			context: ['file' => __FILE__, 'line' => __LINE__, 'file_id' => $fileId, 'entity_count' => count($entities)]
		);
	}//end logEntitiesFound()

	/**
	 * One stored entity row as the anonymiser takes it: text, type, policy match and a stable key.
	 *
	 * @param array<string, mixed> $entity The row: entity_value, entity_type and optionally policy_match.
	 *
	 * @return array{text: string, entityType: string, policyMatch: mixed, key: string}
	 */
	private static function anonymizationEntity(array $entity): array {
		$value = $entity['entity_value'];

		return [
			'text'       => $value,
			'entityType' => $entity['entity_type'],
			'policyMatch' => ($entity['policy_match'] ?? null),
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
			'key'        => substr(md5($value . $entity['entity_type']), 0, 8),
		];
	}//end anonymizationEntity()

	/**
	 * The placeholder-numbering scope from the request: 'dossier', or 'document' for anything else.
	 *
	 * @return string The scope.
	 */
	private function requestedPlaceholderScope(): string {
		if ((string)$this->request->getParam('scope', 'document') === 'dossier') {
			return 'dossier';
		}

		return 'document';
	}//end requestedPlaceholderScope()

	/**
	 * The stable dossier folder key from the request, null when absent or empty.
	 *
	 * @return string|null The key.
	 */
	private function requestedDossierKey(): ?string {
		$fileKeyParam = $this->request->getParam('dossierKey', null);
		if ($fileKeyParam === null || $fileKeyParam === '') {
			return null;
		}

		return (string)$fileKeyParam;
	}//end requestedDossierKey()

	/**
	 * The PDF-only preserveStructure option (REQ-ORTPR-004): null (auto) when absent or empty.
	 *
	 * @return bool|null The option.
	 */
	private function requestedPreserveStructure(): ?bool {
		$preserveOptionParam = $this->request->getParam('preserveStructure', null);
		if ($preserveOptionParam === null || $preserveOptionParam === '') {
			return null;
		}

		return filter_var($preserveOptionParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
	}//end requestedPreserveStructure()

	/**
	 * The result message of an anonymisation.
	 *
	 * @param bool $isComplete Whether every entity was removed.
	 *
	 * @return string The message.
	 */
	private function anonymizedMessage(bool $isComplete): string {
		if ($isComplete === true) {
			return 'File anonymized successfully';
		}

		return 'File anonymized, but some entities could not be fully removed — review the output'
			. ' and refine the entities (manual entities, skip unselected occurrences).';
	}//end anonymizedMessage()

	/**
	 * The ids and path of an original file and its anonymised copy.
	 *
	 * @param int  $fileId         The original file id.
	 * @param Node $anonymizedFile The anonymised copy.
	 *
	 * @return array{original_file_id: int, anonymized_file_id: mixed, anonymized_path: string} The ids.
	 */
	private function anonymizedFileIds(int $fileId, Node $anonymizedFile): array {
		return [
			'original_file_id'   => $fileId,
			'anonymized_file_id' => $anonymizedFile->getId(),
			'anonymized_path'    => $anonymizedFile->getPath(),
		];
	}//end anonymizedFileIds()

	/**
	 * Log a finished anonymisation and build its response.
	 *
	 * Best-effort policy: the file is produced even when some entity text could not be removed,
	 * and the residual TEXT is carried only in this authenticated response (the log holds the count).
	 * The structurePreservation block is present for PDF inputs only (REQ-ORTPR-003).
	 *
	 * @param array<string, mixed> $responseData The response body.
	 *
	 * @return JSONResponse The response.
	 */
	private function anonymizedFileResponse(array $responseData): JSONResponse {
		$this->logAnonymized(responseData: $responseData);

		$structureResult = $this->fileService->getLastStructurePreservation();
		if ($structureResult !== null) {
			$responseData['structurePreservation'] = $structureResult->jsonSerialize();
		}

		// Route and count only, never a value (REQ-RRS-001).
		$verification = $this->fileService->getLastVerification();
		if ($verification !== null) {
			$responseData['verification'] = $verification;
		}

		return new JSONResponse(data: $responseData);
	}//end anonymizedFileResponse()

	/**
	 * Log a finished anonymisation: its ids, counts and whether it was complete, never a value.
	 *
	 * @param array<string, mixed> $responseData The response body.
	 *
	 * @return void
	 */
	private function logAnonymized(array $responseData): void {
		$logSuffix = ' with residual entities';
		if ($responseData['complete'] === true) {
			$logSuffix = ' successfully';
		}

		$context = ['file' => __FILE__, 'line' => __LINE__];
		foreach (['original_file_id', 'anonymized_file_id', 'anonymized_path', 'entities_replaced', 'complete', 'residual_count'] as $key) {
			$context[$key] = $responseData[$key];
		}

		$this->logger->info(
			message: '[FileTextController] File anonymized' . $logSuffix,
			context: $context
		);
	}//end logAnonymized()

	/**
	 * Map a PDF anonymisation failure to its response (pdf-anonymisation spec).
	 *
	 * The reasons encrypted_pdf and text_layer_missing are caller-correctable (422); validation_failed,
	 * internal_error and anything else are pipeline failures (500). The exception's diagnostic
	 * surface is PII-free by construction and is the only detail forwarded (ADR-005).
	 *
	 * @param PdfAnonymisationException $exception The failure.
	 * @param int                       $fileId    The file id.
	 *
	 * @return JSONResponse The response.
	 */
	private function pdfAnonymisationFailure(PdfAnonymisationException $exception, int $fileId): JSONResponse {
		$reason = $exception->getReason();
		$this->logPdfFailure(exception: $exception, fileId: $fileId);

		return new JSONResponse(
			data: ['success' => false, 'error' => 'pdf_anonymisation_failed', 'reason' => $reason, 'details' => $exception->getDiagnostic()],
			statusCode: self::pdfFailureStatus(reason: $reason)
		);
	}//end pdfAnonymisationFailure()

	/**
	 * Log a PDF anonymisation failure with its reason and PII-free diagnostic.
	 *
	 * @param PdfAnonymisationException $exception The failure.
	 * @param int                       $fileId    The file id.
	 *
	 * @return void
	 */
	private function logPdfFailure(PdfAnonymisationException $exception, int $fileId): void {
		$this->logger->error(
			message: '[FileTextController] PDF anonymisation failed',
			context: [
				'file'       => __FILE__,
				'line'       => __LINE__,
				'file_id'    => $fileId,
				'reason'     => $exception->getReason(),
				'diagnostic' => $exception->getDiagnostic(),
			]
		);
	}//end logPdfFailure()

	/**
	 * The HTTP status of a PDF anonymisation failure: 422 when the caller can correct it, else 500.
	 *
	 * @param string $reason The failure reason.
	 *
	 * @return int The status.
	 */
	private static function pdfFailureStatus(string $reason): int {
		if ($reason === PdfAnonymisationException::REASON_ENCRYPTED_PDF
			|| $reason === PdfAnonymisationException::REASON_TEXT_LAYER_MISSING
		) {
			return Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end pdfFailureStatus()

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

		$manualEntity = $this->manualEntityRequest(fileId: $fileId);
		if ($manualEntity instanceof JSONResponse) {
			return $manualEntity;
		}

		$this->logManualEntityRequest(request: $manualEntity);

		return $this->runManualEntity(request: $manualEntity);
	}//end addManualEntity()

	/**
	 * The signed-in caller's manual entity request for a file, or the 401 / 400 that refuses it.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return ManualEntityRequest|JSONResponse The request, or the refusal.
	 */
	private function manualEntityRequest(int $fileId): ManualEntityRequest|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'unauthenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$input   = $this->manualEntityInput();
		$invalid = $this->invalidManualEntityField(input: $input);
		if ($invalid !== null) {
			return new JSONResponse(data: ['error' => 'invalid_request', 'field' => $invalid], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return (new ManualEntityRequest(fileId: $fileId, value: $input['value'], type: $input['type'], actor: $user))
			->withMatching(wholeWord: $input['wholeWord'], caseSensitive: $input['caseSensitive']);
	}//end manualEntityRequest()

	/**
	 * The first required manual entity field that is empty.
	 *
	 * @param array{value: string, type: string} $input The manual entity fields.
	 *
	 * @return string|null `value` or `type`, or null when both are given.
	 */
	private function invalidManualEntityField(array $input): ?string {
		foreach (['value', 'type'] as $field) {
			if ($input[$field] === '') {
				return $field;
			}
		}

		return null;
	}//end invalidManualEntityField()

	/**
	 * Log the shape of a manual entity request.
	 *
	 * ADR-005 PII rule: the request is logged WITHOUT the value, only its length.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return void
	 */
	private function logManualEntityRequest(ManualEntityRequest $request): void {
		$this->logger->info(
			message: '[FileTextController] addManualEntity request',
			context: [
				'file'          => __FILE__,
				'line'          => __LINE__,
				'fileId'        => $request->fileId,
				'type'          => $request->type,
				'wholeWord'     => $request->wholeWord(),
				'caseSensitive' => $request->caseSensitive(),
				'valueLength'   => strlen($request->value),
				'actor'         => $request->actor->getUID(),
			]
		);
	}//end logManualEntityRequest()

	/**
	 * Add a manual entity and answer with its matches, or with the failure.
	 *
	 * @param ManualEntityRequest $request The validated request.
	 *
	 * @return JSONResponse 201 / 200 with the entity and its matches, or 4xx / 5xx.
	 */
	private function runManualEntity(ManualEntityRequest $request): JSONResponse {
		try {
			$result = $this->manualEntityService->addManualEntity(request: $request);
		} catch (ManualEntityException $e) {
			return $this->mapManualEntityException(exception: $e, fileId: $request->fileId);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FileTextController] addManualEntity unexpected failure',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $request->fileId, 'error' => $e->getMessage()]
			);
			return new JSONResponse(data: ['error' => 'internal_error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return $this->formatManualEntityResponse(result: $result);
	}//end runManualEntity()


	/**
	 * The manual entity fields of the request body, with their defaults.
	 *
	 * @return array{value: string, type: string, wholeWord: bool, caseSensitive: bool} The fields.
	 */
	private function manualEntityInput(): array {
		$body  = $this->request->getParams();
		$input = ['value' => '', 'type' => '', 'wholeWord' => true, 'caseSensitive' => true];
		foreach (['value', 'type'] as $key) {
			if (isset($body[$key]) === true) {
				$input[$key] = (string)$body[$key];
			}
		}

		foreach (['wholeWord', 'caseSensitive'] as $key) {
			if (isset($body[$key]) === true) {
				$input[$key] = (bool)$body[$key];
			}
		}

		return $input;
	}//end manualEntityInput()

	/**
	 * Translate a `ManualEntityException` to the matching HTTP response.
	 *
	 * Per the spec:
	 *   file_not_extracted      → 422 (operator must run extraction first)
	 *   regex_compile_failure   → 400 (malformed needle)
	 *   unsupported_entity_type → 400
	 *   forbidden               → 403 (service-side write-access check failed)
	 *   internal_error          → 500
	 *
	 * @param ManualEntityException $exception Source exception.
	 * @param int $fileId Target file id (used for logging).
	 *
	 * @return JSONResponse Structured error body with no PII echo.
	 */
	private function mapManualEntityException(ManualEntityException $exception, int $fileId): JSONResponse {
		$reason = $exception->getReason();

		if ($reason === ManualEntityException::REASON_FORBIDDEN) {
			return self::manualEntityForbidden();
		}

		$status = (self::MANUAL_ENTITY_STATUS[$reason] ?? Http::STATUS_INTERNAL_SERVER_ERROR);
		$this->logger->info(
			message: '[FileTextController] addManualEntity translated exception',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'reason' => $reason, 'status' => $status]
		);

		return new JSONResponse(data: ['error' => $reason], statusCode: $status);
	}//end mapManualEntityException()

	/**
	 * The 403 of a manual entity the caller may not write to the file.
	 *
	 * @return JSONResponse The 403.
	 */
	private static function manualEntityForbidden(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'forbidden',
				'reason' => 'write access to file required',
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end manualEntityForbidden()

	/**
	 * Format the success response body per the proposal.
	 *
	 * 201 when one or more matches were found; 200 with a `message`
	 * field when zero matches were found (catalogue entry was still
	 * created or reused).
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return JSONResponse
	 */
	private function formatManualEntityResponse(ManualEntityResult $result): JSONResponse {
		$body = [
			'entity' => self::manualEntityPayload(result: $result),
			'relations' => self::manualRelationsPayload(result: $result),
			'matchCount' => $result->matchCount,
			'matchesSkipped' => $result->matchesSkipped,
		];

		if ($result->matchCount === 0) {
			$body['message'] = 'Text not found in file. Catalogue entry created (or reused) and is available for use on other files.';
			return new JSONResponse(data: $body, statusCode: Http::STATUS_OK);
		}

		return new JSONResponse(data: $body, statusCode: Http::STATUS_CREATED);
	}//end formatManualEntityResponse()

	/**
	 * The `entity` of a manual-entity answer: the catalogue entry and whether it was reused.
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return array{id: int, uuid: mixed, value: mixed, type: mixed, reused: bool}
	 */
	private static function manualEntityPayload(ManualEntityResult $result): array {
		return [
			'id' => (int)$result->entity->getId(),
			'uuid' => $result->entity->getUuid(),
			'value' => $result->entity->getValue(),
			'type' => $result->entity->getType(),
			'reused' => ($result->entityWasNew === false),
		];
	}//end manualEntityPayload()

	/**
	 * The `relations` of a manual-entity answer: one row per match in the file's chunks.
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return list<array{id: int, chunkId: mixed, positionStart: mixed, positionEnd: mixed, context: mixed}>
	 */
	private static function manualRelationsPayload(ManualEntityResult $result): array {
		$relations = [];
		foreach ($result->relations as $relation) {
			$relations[] = [
				'id' => (int)$relation->getId(),
				'chunkId' => $relation->getChunkId(),
				'positionStart' => $relation->getPositionStart(),
				'positionEnd' => $relation->getPositionEnd(),
				'context' => $relation->getContext(),
			];
		}

		return $relations;
	}//end manualRelationsPayload()
}//end class
