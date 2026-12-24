<?php

/**
 * OpenRegister File Settings Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Settings;

use Exception;
use OCA\OpenRegister\Files\Controller\Support\FileExtractionStatsReader;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsEndpoints;
use OCA\OpenRegister\Files\Controller\Support\ServiceConnectionChecks;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Container\ContainerInterface;

/**
 * Controller for file processing settings.
 *
 * Handles:
 * - File extraction configuration
 * - Text extraction services (Dolphin, etc.)
 * - File indexing operations
 * - File processing statistics
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Settings
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Service health check methods contribute inherent complexity
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 */
class FileSettingsController extends Controller {

	/**
	 * The file extraction statistics served when nothing could be measured, in response order.
	 *
	 * Extraction keeps no per-file queue state, so pendingFiles, failed and processing stay 0
	 * and extractedTextStorageMB is not measured.
	 *
	 * @var array<string, bool|int|string>
	 */
	private const EMPTY_EXTRACTION_STATS = [
		'success' => true,
		'totalFiles' => 0,
		'processedFiles' => 0,
		'pendingFiles' => 0,
		'untrackedFiles' => 0,
		'extractedTextStorageMB' => '0.00',
		'totalFilesStorageMB' => '0.00',
		'completed' => 0,
		'failed' => 0,
		'indexed' => 0,
		'processing' => 0,
		'vectorized' => 0,
	];

	/**
	 * Reads and saves the file settings.
	 *
	 * @var FileSettingsEndpoints
	 */
	private readonly FileSettingsEndpoints $endpoints;

	/**
	 * DI container, for the optional anonymisation backend.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * Health checks of the extraction and anonymisation services.
	 *
	 * @var ServiceConnectionChecks
	 */
	private readonly ServiceConnectionChecks $checks;

	/**
	 * Measures the file extraction statistics.
	 *
	 * @var FileExtractionStatsReader
	 */
	private readonly FileExtractionStatsReader $extractionStats;

	/**
	 * Constructor.
	 *
	 * @param IRequest                       $request  The request.
	 * @param FileSettingsControllerServices $services The container, the settings service and the logger.
	 */
	public function __construct(
		IRequest $request,
		FileSettingsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->container = $services->container;
		$this->endpoints = new FileSettingsEndpoints(services: $services);
		$this->checks = new ServiceConnectionChecks();
		$this->extractionStats = new FileExtractionStatsReader(container: $services->container);
	}//end __construct()

	/**
	 * Get File Management settings
	 *
	 * The settings carry `documentStore`: where the managed documents live. It is
	 * read from the storage on each call and never stored with the settings.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse File settings
	 *
	 * @psalm-return JSONResponse<200|500, array, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getFileSettings(): JSONResponse {
		return $this->endpoints->read();
	}//end getFileSettings()

	/**
	 * Update File Management settings
	 *
	 * @return JSONResponse JSON response with updated file settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateFileSettings(): JSONResponse {
		return $this->endpoints->update(params: $this->request->getParams());
	}//end updateFileSettings()

	/**
	 * Test Dolphin API connection
	 *
	 * @param string $apiEndpoint Dolphin API endpoint URL
	 * @param string $apiKey Dolphin API key
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<200|400|500, array{success: bool, error?: string,
	 *     message?: 'Dolphin connection successful'}, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testDolphinConnection(string $apiEndpoint, string $apiKey): JSONResponse {
		try {
			// Validate inputs.
			if (empty($apiEndpoint) === true || empty($apiKey) === true) {
				return $this->error(message: 'API endpoint and API key are required', status: 400);
			}

			return new JSONResponse(data: $this->checks->dolphin(apiEndpoint: $apiEndpoint, apiKey: $apiKey));
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testDolphinConnection()

	/**
	 * Test Presidio API connection
	 *
	 * @param string $apiEndpoint Presidio API endpoint URL
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<200|400|500, array{success: bool, error?: string,
	 *     message?: string, capabilities?: array}, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testPresidioConnection(string $apiEndpoint): JSONResponse {
		try {
			// Validate inputs.
			if (empty($apiEndpoint) === true) {
				return $this->error(message: 'API endpoint is required', status: 400);
			}

			return new JSONResponse(data: $this->checks->presidio(apiEndpoint: $apiEndpoint));
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testPresidioConnection()

	/**
	 * Test OpenAnonymiser ExApp availability.
	 *
	 * OpenAnonymiser is now detected via AppAPI, not an HTTP endpoint.
	 * Prefer the admin endpoint `POST /api/admin/anonymisation/test-connection`
	 * with `{method: "openanonymiser"}`. This route is retained for backward
	 * compatibility and delegates to AnonymisationBackendService; the
	 * $apiEndpoint parameter is ignored and no external HTTP request is issued.
	 *
	 * @param string $apiEndpoint Ignored; retained for backward compatibility.
	 *
	 * @return JSONResponse
	 *
	 * @deprecated OpenAnonymiser is now detected via AppAPI, not an HTTP endpoint.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The route keeps its old
	 *     parameter so existing callers still match; the probe no longer needs it.
	 *
	 * @psalm-return JSONResponse<200|500, array{success: bool, error?: string,
	 *     message?: string}, array{}>
	 *
	 * @spec openspec/changes/archive/2026-11-29-anonymiser-backend-selection/tasks.md#task-4.4
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testOpenAnonymiserConnection(string $apiEndpoint = ''): JSONResponse {
		try {
			$service = $this->container->get(AnonymisationBackendServiceInterface::class);
			$probe = $service->testConnection(method: BackendMethodsInterface::METHOD_OPENANONYMISER);

			return new JSONResponse(data: $this->checks->openAnonymiserResult(reachable: $probe->reachable, error: $probe->error));
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testOpenAnonymiserConnection()

	/**
	 * Get file extraction statistics
	 *
	 * Combines two data sources:
	 * - FileMapper: total files and their size in Nextcloud (oc_filecache, bypasses rights logic)
	 * - TextExtractionService and ChunkMapper: extraction state (oc_openregister_chunks)
	 *
	 * Extraction keeps no per-file queue state, so pendingFiles, failed and
	 * processing are always 0, and extractedTextStorageMB is not measured.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse File extraction statistics including:
	 *                      - totalFiles: all files in Nextcloud (from oc_filecache)
	 *                      - processedFiles, completed: files that have text chunks
	 *                      - untrackedFiles: user files without text chunks
	 *                      - indexed, vectorized: indexed and vectorized chunks
	 *                      - totalChunks, totalEntities: chunk and entity rows
	 *
	 * @psalm-return JSONResponse<200,
	 *     array{success: true, totalFiles: int, processedFiles: int,
	 *     pendingFiles: 0, untrackedFiles: int,
	 *     extractedTextStorageMB: string, totalFilesStorageMB: string,
	 *     completed: int, failed: 0, indexed: int,
	 *     processing: 0, vectorized: int, totalChunks?: int,
	 *     totalEntities?: int, error?: string},
	 *     array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function getFileExtractionStats(): JSONResponse {
		try {
			$stats = array_merge(self::EMPTY_EXTRACTION_STATS, $this->extractionStats->measure());
		} catch (Exception $e) {
			// Return zeros instead of error to avoid breaking UI.
			$stats = array_merge(self::EMPTY_EXTRACTION_STATS, ['error' => $e->getMessage()]);
		}

		return new JSONResponse(data: $stats);
	}//end getFileExtractionStats()

	/**
	 * A failed response: `success` false and the error.
	 *
	 * @param string $message The error.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function error(string $message, int $status=500): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'error' => $message], statusCode: $status);
	}//end error()
}//end class
