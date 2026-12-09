<?php

/**
 * FileSearchController
 *
 * Controller for file search operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-full-text-search-across-object-properties
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller;

use OCA\OpenRegister\Files\Controller\Support\FileSearchControllerServices;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\TextExtraction\TextSearchedMarker;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCA\OpenRegister\Search\Service\Vectorization\SemanticSearchRequest;

/**
 * FileSearchController
 *
 * Controller for file search operations (keyword, semantic, hybrid).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 * @author   OpenRegister Team
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The search handlers plus the textSearched marker on file hits.
 */
class FileSearchController extends Controller {
	/**
	 * Vectorization service.
	 *
	 * @var VectorizationServiceInterface
	 */
	private readonly VectorizationServiceInterface $vectorService;

	/**
	 * Chunk mapper (ranked keyword arm).
	 *
	 * @var ChunkMapperInterface
	 */
	private readonly ChunkMapperInterface $chunkMapper;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Keeps only the hits on files the caller may open.
	 *
	 * @var FileReadScope
	 */
	private readonly FileReadScope $readScope;

	/**
	 * Marks every file hit with whether its content was text-searched.
	 *
	 * @var TextSearchedMarker
	 */
	private readonly TextSearchedMarker $textSearched;

	/**
	 * Constructor
	 *
	 * @param IRequest                     $request  Request object
	 * @param FileSearchControllerServices $services Vectorization service, chunk mapper, the read scope and the logger
	 */
	public function __construct(
		IRequest $request,
		FileSearchControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->vectorService = $services->vectorService;
		$this->chunkMapper = $services->chunkMapper;
		$this->readScope = $services->readScope;
		$this->logger = $services->logger;
		$this->textSearched = new TextSearchedMarker(chunkMapper: $services->chunkMapper);
	}//end __construct()

	/**
	 * Semantic search in file contents (vector similarity search)
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt No caller-supplied id: free-text semantic search over the file vector index;
	 *   takes a query string, not an object or file id.
	 *
	 * @return JSONResponse JSON response with search results or error
	 *
	 * @psalm-return JSONResponse<200|400|500,
	 *     array{success: bool, message?: string, query?: string,
	 *     total?: int<0, max>, results?: array<int, array<string, mixed>>,
	 *     search_type?: 'semantic'},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#4.1
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-1-3
	 */
	public function semanticSearch(): JSONResponse {
		try {
			$query = $this->request->getParam('query', '');
			$limit = (int)$this->request->getParam('limit', 10);

			if (empty($query) === true) {
				return $this->queryRequired();
			}

			// File-only scope: `entity_type` (snake_case) is the key
			// VectorSearchHandler::fetchVectors() actually reads — the former
			// `entityType` key was silently ignored (or#277).
			// A chunk carries the file's text, so only files the caller can
			// open in Nextcloud are returned (openregister#4097).
			// Every file hit says whether its content was read (REQ-LFH-001):
			// a file above the extraction ceiling is found by name only.
			$results = $this->textSearched->mark(
				results: $this->readScope->readableResults(
					results: $this->vectorService->semanticSearch(
						request: new SemanticSearchRequest(query: $query, limit: $limit, filters: ['entity_type' => 'file'])
					)
				)
			);

			return new JSONResponse(
				data: [
					'success' => true,
					'query' => $query,
					'total' => count($results),
					'results' => $results,
					'search_type' => 'semantic',
				]
			);
		} catch (\Exception $e) {
			return $this->searchFailed(failure: 'Semantic search failed', e: $e);
		}//end try
	}//end semanticSearch()

	/**
	 * Hybrid search - fuses ranked keyword (tsvector/ts_rank) and semantic (vector) results
	 *
	 * The keyword arm is real (ChunkMapper::searchByKeyword() over file chunks,
	 * empty on non-PostgreSQL platforms) and is fused with the vector arm via
	 * Reciprocal Rank Fusion. The response is flat `{results, total, ...}`:
	 * `results` is the fused result list and `total` its count — not the nested
	 * service response with a wrong outer-key count (or#277).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with hybrid search results or error
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#4.2
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-1-3
	 */
	public function hybridSearch(): JSONResponse {
		try {
			$query = $this->request->getParam('query', '');
			$limit = (int)$this->request->getParam('limit', 10);
			$keywordWeight = (float)$this->request->getParam('keyword_weight', 0.5);
			$semanticWeight = (float)$this->request->getParam('semantic_weight', 0.5);

			if (empty($query) === true) {
				return $this->queryRequired();
			}

			// Real keyword arm: ranked ts_rank results over file chunks,
			// fetched with the same candidate-pool size as the vector leg.
			// Scoped before fusion, so an unreadable file cannot lift a readable
			// one's rank, and again after, because the vector arm searches every
			// entity type (openregister#4097).
			$keywordResults = $this->readScope->readableResults(
				results: $this->chunkMapper->searchByKeyword(
					search: new KeywordChunkSearch(query: $query, limit: $limit * HybridSearchRequest::CANDIDATE_FACTOR, filters: ['source_type' => 'file'])
				)
			);

			$serviceResponse = $this->vectorService->hybridSearch(
				request: new HybridSearchRequest(
					query: $query,
					keywordResults: $keywordResults,
					limit: $limit,
					weights: ['keyword' => $keywordWeight, 'vector' => $semanticWeight]
				)
			);

			$results = $this->textSearched->mark(
				results: $this->readScope->readableResults(results: ($serviceResponse['results'] ?? []))
			);

			return new JSONResponse(
				data: [
					'success' => true,
					'query' => $query,
					'results' => $results,
					'total' => count($results),
					'search_time_ms' => $serviceResponse['search_time_ms'] ?? null,
					'source_breakdown' => $serviceResponse['source_breakdown'] ?? [],
					'weights' => $serviceResponse['weights'] ?? [
						'keyword' => $keywordWeight,
						'vector' => $semanticWeight,
					],
					'search_type' => 'hybrid',
				]
			);
		} catch (\Exception $e) {
			return $this->searchFailed(failure: 'Hybrid search failed', e: $e);
		}//end try
	}//end hybridSearch()

	/**
	 * The 400 for a search without a query.
	 *
	 * @return JSONResponse
	 */
	private function queryRequired(): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => false,
				'message' => 'Query parameter is required',
			],
			statusCode: 400
		);
	}//end queryRequired()

	/**
	 * Log a failed search and answer 500.
	 *
	 * @param string     $failure What failed, as the log and the response name it.
	 * @param \Exception $e       The failure.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function searchFailed(string $failure, \Exception $e): JSONResponse {
		$this->logger->error(
			message: '[FileSearchController] '.$failure,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $e->getMessage(),
			]
		);

		return new JSONResponse(
			data: [
				'success' => false,
				'message' => $failure.': '.$e->getMessage(),
			],
			statusCode: 500
		);
	}//end searchFailed()
}//end class
