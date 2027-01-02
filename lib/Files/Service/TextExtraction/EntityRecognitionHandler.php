<?php

/**
 * EntityRecognitionHandler
 *
 * Handler for extracting named entities (persons, organizations, locations, etc.)
 * from text chunks for GDPR compliance and data classification.
 * This handler is invoked after chunks are created to detect and store entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use DateTime;
use Exception;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Kernel\Contracts\AnonymisationMethodsInterface;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use OCA\OpenRegister\Service\Anonymisation\CapacitySuggester;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterMatcher;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterRun;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;

/**
 * Entity Recognition Handler.
 *
 * Extracts named entities from text chunks using multiple detection methods:
 * - Local regex patterns (fast, privacy-friendly).
 * - External services (Presidio, etc.).
 * - LLM-based extraction (context-aware, accurate).
 * - Hybrid approach (combines multiple methods).
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Entity recognition integrates multiple extraction strategies
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Multiple detection strategies require per-strategy methods
 * @SuppressWarnings(PHPMD.TooManyMethods)           Interim: on main before #17398 touched this class; #17019 works it off.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */
class EntityRecognitionHandler implements TextEntityDetectorInterface, EntityVocabulary {

	// The ENTITY_TYPE_*, METHOD_* and CATEGORY_* constants are declared on EntityVocabulary.

	/**
	 * The enabled jurisdiction pattern set codes, once read.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $patternSetCodes = null;

	/**
	 * The result of a chunk without text or without detected entities.
	 *
	 * @var array{entities_found: int, relations_created: int, entities: array}
	 */
	private const NO_ENTITIES = [
		'entities_found' => 0,
		'relations_created' => 0,
		'entities' => [],
	];


	/**
	 * The organisation's detection threshold (REQ-ADI-007).
	 *
	 * @var RedactionSettingsInterface|null
	 */
	private readonly ?RedactionSettingsInterface $fileSettings;

	/**
	 * The jurisdiction pattern sets and their merge.
	 *
	 * @var JurisdictionPatternSets
	 */
	private readonly JurisdictionPatternSets $patternSets;

	/**
	 * The always and never-redact lists applied after every method (REQ-RPD-001).
	 *
	 * @var DetectionPolicyInterface|null
	 */
	private readonly ?DetectionPolicyInterface $policy;

	/**
	 * The HTTP client for the external detection services.
	 *
	 * @var AnalyzeServiceClient
	 */
	private AnalyzeServiceClient $analyzeClient;

	/**
	 * Entity type and result translation between us and an analyze backend.
	 *
	 * @var AnalyzeEntityMapping
	 */
	private AnalyzeEntityMapping $analyzeMapping;

	/**
	 * The OpenAnonymiser transport: analyze requests and the entity types it reports.
	 *
	 * @var OpenAnonymiserClient
	 */
	private OpenAnonymiserClient $openAnonymiser;

	/**
	 * Matches the generic regex patterns.
	 *
	 * @var RegexEntityDetector
	 */
	private RegexEntityDetector $regexDetector;

	/**
	 * Detects with the Presidio service, falling back to the regex patterns.
	 *
	 * @var PresidioDetector
	 */
	private PresidioDetector $presidio;

	/**
	 * Marks a relation with what its detection carries.
	 *
	 * @var DetectionMarker
	 */
	private DetectionMarker $marker;

	/**
	 * Builds and stores the relations of detected entities.
	 *
	 * @var RelationWriter
	 */
	private RelationWriter $relations;

	/**
	 * The person register and capacity lookups for detected persons.
	 *
	 * @var PersonDetectionLookups
	 */
	private PersonDetectionLookups $people;

	/**
	 * Finds or creates the catalogue entity a detection belongs to.
	 *
	 * @var DetectedEntityStore
	 */
	private DetectedEntityStore $entityStore;

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionStores   $stores       Chunk, entity and relation stores plus the DB connection.
	 * @param EntityRecognitionBackends $backends     Settings, anonymisation backend and the lazy app container.
	 * @param LoggerInterface           $logger       Logger.
	 * @param EntityRecognitionRules    $rules        The organisation's settings, the jurisdiction patterns,
	 *                                                the redaction policy and the person registers.
	 */
	public function __construct(
		private readonly EntityRecognitionStores $stores,
		private readonly EntityRecognitionBackends $backends,
		private readonly LoggerInterface $logger,
		EntityRecognitionRules $rules=new EntityRecognitionRules(),
	) {
		$this->fileSettings    = $rules->fileSettings;
		$this->patternSets     = $rules->patternSets;
		$this->policy          = $rules->policy;
		$this->wireAnalyzeCollaborators(people: $rules->people);
	}//end __construct()

	/**
	 * Build the collaborators that reach and translate for the external detection services.
	 *
	 * @param EntityRecognitionPeople $people The officials and the person registers.
	 *
	 * @return void
	 */
	private function wireAnalyzeCollaborators(EntityRecognitionPeople $people): void {
		$this->analyzeClient  = new AnalyzeServiceClient(backends: $this->backends, logger: $this->logger);
		$this->analyzeMapping = new AnalyzeEntityMapping();
		$this->regexDetector  = new RegexEntityDetector();
		$this->marker         = new DetectionMarker(logger: $this->logger);
		$this->people         = new PersonDetectionLookups(
			fileSettings: $this->fileSettings,
			people: $people,
			logger: $this->logger
		);
		$this->wireWriters();
		$this->wireDetectionServices();
	}//end wireAnalyzeCollaborators()

	/**
	 * Build the collaborators that write what a detection found: the relations and the entities.
	 *
	 * @return void
	 */
	private function wireWriters(): void {
		$this->relations   = new RelationWriter(
			stores: $this->stores,
			source: new RelationSource(container: $this->backends->container)
		);
		$this->entityStore = new DetectedEntityStore(stores: $this->stores);
	}//end wireWriters()

	/**
	 * Build the clients of the two external detection services, Presidio and OpenAnonymiser.
	 *
	 * Reads the analyze client, mapping and regex detector, so it runs after those are built.
	 *
	 * @return void
	 */
	private function wireDetectionServices(): void {
		$this->presidio       = new PresidioDetector(
			backends: $this->backends,
			logger: $this->logger,
			client: $this->analyzeClient,
			mapping: $this->analyzeMapping
		);
		$this->openAnonymiser = new OpenAnonymiserClient(
			backends: $this->backends,
			logger: $this->logger,
			client: $this->analyzeClient,
			mapping: $this->analyzeMapping
		);
	}//end wireDetectionServices()

	/**
	 * The minimum confidence a detection needs: the caller's, else the organisation's setting.
	 *
	 * @param array<string, mixed> $options Processing options; `confidence_threshold` wins when given.
	 *
	 * @return float The threshold.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	private function confidenceThreshold(array $options): float {
		if (isset($options['confidence_threshold']) === true) {
			return (float) $options['confidence_threshold'];
		}

		if ($this->fileSettings === null) {
			return RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD;
		}

		return $this->fileSettings->confidenceThreshold();
	}//end confidenceThreshold()

	/**
	 * Process chunks for a source and extract entities.
	 *
	 * This method is called after chunks are created to detect and store entities.
	 *
	 * @param string $sourceType Source type identifier (file, object, etc.).
	 * @param int $sourceId Source identifier.
	 * @param array $options Processing options:
	 *                       - method: 'regex', 'presidio', 'llm', 'hybrid' (default: 'hybrid').
	 *                       - entity_types: array of entity types to detect (default: all).
	 *                       - confidence_threshold: minimum confidence (default: the anonymisation.confidenceThreshold file setting).
	 *                       - context_window: characters around entity (default: 50).
	 *
	 * @return int[]
	 *
	 * @throws Exception When processing fails.
	 *
	 * @psalm-return array{chunks_processed: int<0, max>, entities_found: int<0, max>, relations_created: int<0, max>}
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function processSourceChunks(string $sourceType, int $sourceId, array $options = []): array {
		return $this->extractEntities(request: new EntityExtractionRequest(sourceType: $sourceType, sourceId: $sourceId, options: $options));
	}//end processSourceChunks()

	/**
	 * Extract the entities of every content chunk of one source.
	 *
	 * @param EntityExtractionRequest $request The source and the processing options.
	 *
	 * @return int[]
	 *
	 * @throws Exception When processing fails.
	 *
	 * @psalm-return array{chunks_processed: int<0, max>, entities_found: int<0, max>, relations_created: int<0, max>}
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function extractEntities(EntityExtractionRequest $request): array {
		$this->logExtractionStart(request: $request);

		$run = new EntityExtractionRun(request: $request);
		foreach ($this->contentChunks(request: $request) as $chunk) {
			$run->chunk = $chunk;
			$this->extractCounted(run: $run);
		}

		$this->logExtractionComplete(run: $run);

		return $run->totals();
	}//end extractEntities()

	/**
	 * Log the start of a source's entity extraction.
	 *
	 * @param EntityExtractionRequest $request The source and the processing options.
	 *
	 * @return void
	 */
	private function logExtractionStart(EntityExtractionRequest $request): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Processing chunks for entity extraction',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'source_type' => $request->sourceType,
				'source_id' => $request->sourceId,
			]
		);
	}//end logExtractionStart()

	/**
	 * The source's chunks, without the metadata chunks (chunk_index = -1); an object's by its uuid when the request names it.
	 *
	 * @param EntityExtractionRequest $request The source and the processing options.
	 *
	 * @return Chunk[]
	 */
	private function contentChunks(EntityExtractionRequest $request): array {
		$chunks = $this->sourceChunks(request: $request);

		return array_filter(
			$chunks,
			fn ($chunk) => $chunk->getChunkIndex() !== -1
		);
	}//end contentChunks()

	/**
	 * Every chunk of the request's source: an object's by its uuid when the request names it, since its numeric id
	 * may name another table's object too; otherwise by source type and id.
	 *
	 * @param EntityExtractionRequest $request The source.
	 *
	 * @return Chunk[]
	 */
	private function sourceChunks(EntityExtractionRequest $request): array {
		if ($request->objectUuid !== null) {
			return $this->stores->chunkMapper->findByObjectUuid(objectUuid: $request->objectUuid);
		}

		return $this->stores->chunkMapper->findBySource(sourceType: $request->sourceType, sourceId: $request->sourceId);
	}//end sourceChunks()

	/**
	 * Extract the run's current chunk and add its results to the totals; a failure is logged and skipped.
	 *
	 * @param EntityExtractionRun $run The extraction run, holding the chunk in hand.
	 *
	 * @return void
	 */
	private function extractCounted(EntityExtractionRun $run): void {
		try {
			$run->record(result: $this->extractFromChunk(chunk: $run->chunk, options: $run->request->options));
		} catch (Exception $e) {
			$this->logChunkFailure(run: $run, error: $e);
		}
	}//end extractCounted()

	/**
	 * Log a chunk whose extraction failed.
	 *
	 * @param EntityExtractionRun $run   The extraction run, holding the failed chunk.
	 * @param Exception           $error The failure.
	 *
	 * @return void
	 */
	private function logChunkFailure(EntityExtractionRun $run, Exception $error): void {
		$this->logger->error(
			message: '[EntityRecognitionHandler] Failed to process chunk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk_id' => $run->chunk->getId(),
				'source_type' => $run->request->sourceType,
				'source_id' => $run->request->sourceId,
				'error' => $error->getMessage(),
			]
		);
	}//end logChunkFailure()

	/**
	 * Log the end of a source's entity extraction with its totals.
	 *
	 * @param EntityExtractionRun $run The finished extraction run.
	 *
	 * @return void
	 */
	private function logExtractionComplete(EntityExtractionRun $run): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Source processing complete',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'source_type' => $run->request->sourceType,
				'source_id' => $run->request->sourceId,
				'chunks_processed' => $run->chunksProcessed,
				'entities_found' => $run->entitiesFound,
				'relations_created' => $run->relationsCreated,
			]
		);
	}//end logExtractionComplete()

	/**
	 * Extract entities from a text chunk.
	 *
	 * @param Chunk $chunk Chunk to process.
	 * @param array $options Processing options:
	 *                       - method: 'regex', 'presidio', 'llm', 'hybrid' (default: 'hybrid').
	 *                       - entity_types: array of entity types to detect (default: all).
	 *                       - confidence_threshold: minimum confidence (default: the anonymisation.confidenceThreshold file setting).
	 *                       - context_window: characters around entity (default: 50).
	 *
	 * @return array Extraction results with entities_found, relations_created, and entities list.
	 *
	 * @throws Exception When extraction fails.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function extractFromChunk(Chunk $chunk, array $options = []): array {
		$this->logChunkStart(chunk: $chunk);

		$text = $chunk->getTextContent();
		if (empty($text) === true || trim($text) === '') {
			return self::NO_ENTITIES;
		}

		return $this->detectAndStore(scan: $this->chunkScan(chunk: $chunk, options: $options), options: $options);
	}//end extractFromChunk()

	/**
	 * The scan of a chunk with text: the chunk, its text, the detection method and the context window.
	 *
	 * @param Chunk $chunk   The chunk, known to hold text.
	 * @param array $options Processing options: method, context_window.
	 *
	 * @return ChunkEntityScan
	 */
	private function chunkScan(Chunk $chunk, array $options): ChunkEntityScan {
		return new ChunkEntityScan(
			chunk: $chunk,
			text: $chunk->getTextContent(),
			method: $options['method'] ?? self::METHOD_HYBRID,
			contextWindow: (int)($options['context_window'] ?? 50)
		);
	}//end chunkScan()

	/**
	 * Log the start of one chunk's extraction.
	 *
	 * @param Chunk $chunk The chunk.
	 *
	 * @return void
	 */
	private function logChunkStart(Chunk $chunk): void {
		$this->logger->debug(
			message: '[EntityRecognitionHandler] Extracting entities from chunk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk_id' => $chunk->getId(),
				'source_type' => $chunk->getSourceType(),
				'source_id' => $chunk->getSourceId(),
			]
		);
	}//end logChunkStart()

	/**
	 * Detect the entities in a chunk's text and store them against the chunk.
	 *
	 * @param ChunkEntityScan $scan    The chunk, its text, the method and the context window.
	 * @param array           $options Processing options: entity_types, confidence_threshold.
	 *
	 * @return array Extraction results with entities_found, relations_created, and entities list.
	 *
	 * @throws Exception When detection fails.
	 */
	private function detectAndStore(ChunkEntityScan $scan, array $options): array {
		$detectedEntities = $this->detectEntities(query: $this->detectionQuery(scan: $scan, options: $options), method: $scan->method);
		$detectedEntities = $this->applyPolicy(found: new ChunkDetection(detected: $detectedEntities, scan: $scan), options: $options);

		if (empty($detectedEntities) === true) {
			return self::NO_ENTITIES;
		}

		return $this->storeDetectedEntities(detectedEntities: $detectedEntities, scan: $scan);
	}//end detectAndStore()

	/**
	 * The detection query for a scanned chunk: its text, the requested types and threshold, and its source.
	 *
	 * @param ChunkEntityScan $scan    The chunk, its text and the method.
	 * @param array           $options The detection options.
	 *
	 * @return EntityDetectionQuery The query.
	 */
	private function detectionQuery(ChunkEntityScan $scan, array $options): EntityDetectionQuery {
		return new EntityDetectionQuery(
			text: $scan->text,
			entityTypes: $options['entity_types'] ?? null,
			confidenceThreshold: $this->confidenceThreshold(options: $options),
			source: new TextDisclosureSource(sourceType: (string)$scan->chunk->getSourceType(), sourceId: (int)$scan->chunk->getSourceId())
		);
	}//end detectionQuery()

	/**
	 * Apply the term lists to a method's detections: the always terms it missed are added, every match is attached.
	 *
	 * Runs after every detection method, so no method can skip the lists. A
	 * failed read of the lists propagates: detection without the lists would
	 * release what an always rule protects.
	 *
	 * @param ChunkDetection       $found   The method's detections and the scan of the chunk they were found in.
	 * @param array<string, mixed> $options Processing options; `policyContext.requestRef` scopes request rules.
	 *
	 * @return array The detections with the policy applied.
	 *
	 * @spec openspec/specs/redaction-policy/spec.md
	 */
	private function applyPolicy(ChunkDetection $found, array $options): array {
		if ($this->policy === null) {
			return $found->detected;
		}

		return $this->policy->apply(detected: $found->detected, text: $found->scan->text, requestRef: self::requestRef(options: $options));
	}//end applyPolicy()

	/**
	 * The request a call is made for: `policyContext.requestRef` (or `policy_context.requestRef`), null for none.
	 *
	 * @param array<string, mixed> $options Processing options.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-002
	 */
	private static function requestRef(array $options): ?string {
		$context = ($options['policyContext'] ?? ($options['policy_context'] ?? []));
		if (is_array($context) === false) {
			return null;
		}

		$requestRef = trim((string) ($context['requestRef'] ?? ''));
		if ($requestRef === '') {
			return null;
		}

		return $requestRef;
	}//end requestRef()

	/**
	 * Store detected entities and create chunk-entity relations.
	 *
	 * Iterates over detected entities, finds or creates each entity record,
	 * creates a relation linking the entity to the chunk, and collects results.
	 *
	 * @param array           $detectedEntities Array of detected entity data from detection methods.
	 * @param ChunkEntityScan $scan             The chunk, its text, the method and the context window.
	 *
	 * @return array{entities_found: int, relations_created: int, entities: array, person_register: array} Storage results.
	 */
	private function storeDetectedEntities(array $detectedEntities, ChunkEntityScan $scan): array {
		$storedEntities = [];
		$capacity = $this->people->capacityRun(detectedEntities: $detectedEntities);
		$registers = $this->people->registerRun(detectedEntities: $detectedEntities);

		foreach ($detectedEntities as $detected) {
			// REQ-DKP-003: matched against the registers before it is stored, whatever method detected it.
			$found = new ChunkDetection(detected: $registers->apply(detected: $detected), scan: $scan);
			try {
				$storedEntities[] = $this->storeDetectedEntity(found: $found, capacity: $capacity);
			} catch (Exception $e) {
				$this->logStoreFailure(found: $found, error: $e);
			}//end try
		}//end foreach

		$this->people->logRegisterRun(run: $registers, scan: $scan);

		return self::storedSummary(storedEntities: $storedEntities, registers: $registers);
	}//end storeDetectedEntities()

	/**
	 * The result of storing a chunk's detections: one entity and one relation per stored detection.
	 *
	 * @param array             $storedEntities The stored entity summaries.
	 * @param PersonRegisterRun $registers      The persons register run the detections went through.
	 *
	 * @return array{entities_found: int, relations_created: int, entities: array, person_register: array}
	 */
	private static function storedSummary(array $storedEntities, PersonRegisterRun $registers): array {
		return [
			'entities_found' => count($storedEntities),
			'relations_created' => count($storedEntities),
			'entities' => $storedEntities,
			'person_register' => $registers->summary(),
		];
	}//end storedSummary()

	/**
	 * Log a detection that could not be stored: the chunk, the type, at most 50 characters
	 * of the value and the error.
	 *
	 * @param ChunkDetection $found The detection and the chunk scanned.
	 * @param Exception      $error Why it could not be stored.
	 *
	 * @return void
	 */
	private function logStoreFailure(ChunkDetection $found, Exception $error): void {
		$this->logger->error(
			message: '[EntityRecognitionHandler] Failed to store entity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk_id' => $found->scan->chunk->getId(),
				'type' => $found->detected['type'] ?? 'unknown',
				'value' => substr($found->detected['value'] ?? '', 0, 50),
				'error' => $error->getMessage(),
			]
		);
	}//end logStoreFailure()

	/**
	 * Store one detected entity and the relation linking it to the chunk.
	 *
	 * @param ChunkDetection $found    One detected entity and the scan of its chunk: its text, the method and the context window.
	 * @param array|null     $capacity The capacity policy and officials (capacityRun()), null when no person was detected.
	 *
	 * @return array{type: mixed, value: mixed, confidence: mixed} The stored entity summary.
	 *
	 * @throws Exception When the entity or the relation cannot be stored.
	 */
	private function storeDetectedEntity(ChunkDetection $found, ?array $capacity=null): array {
		[$detected, $scan] = [$found->detected, $found->scan];
		$chunk = $scan->chunk;

		// Find or create entity.
		$entity = $this->entityStore->findOrCreate(detected: $detected, organisation: $this->entityOrganisation(chunk: $chunk));

		// Create entity relation.
		$relation = $this->relations->build(entity: $entity, detected: $detected);
		$relation->setChunkId($chunk->getId());
		$relation->setDetectionMethod($this->relations->methodOf(detected: $detected, method: $scan->method));
		$context = $this->extractContext(detected: $detected, scan: $scan);
		$relation->setContext($this->entityStore->scrubUtf8(value: $context));
		$relation->setCreatedAt(new DateTime());
		$this->people->suggestCapacity(relation: $relation, detected: $detected, context: $context, capacity: $capacity);
		$this->marker->mark(relation: $relation, detected: $detected);
		$this->relations->store(relation: $relation, chunk: $chunk);

		return $this->relations->summaryOf(detected: $detected);
	}//end storeDetectedEntity()

	/**
	 * Detect entities in a text with one backend method, at the organisation's
	 * confidence threshold, without storing anything: what an evaluation run
	 * scores (REQ-ADI-002).
	 *
	 * @param string $text   The text.
	 * @param string $method The detection method.
	 *
	 * @return array<int, array> Detected entities with type, value, category, position and confidence.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	#[\Override]
	public function detectInText(string $text, string $method): array {
		$query = new EntityDetectionQuery(text: $text, entityTypes: null, confidenceThreshold: $this->confidenceThreshold(options: []));

		return array_values($this->detectEntities(query: $query, method: $method));
	}//end detectInText()

	/**
	 * Detect entities in text using specified method.
	 *
	 * @param EntityDetectionQuery $query  Text, entity filter (null = all) and minimum confidence.
	 * @param string               $method Detection method.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 */
	private function detectEntities(EntityDetectionQuery $query, string $method): array {
		$method = $this->resolveMethod(method: $method);
		$entities = $this->detectWithMethod(query: $query, method: $method);

		// Country-specific identifiers come from the enabled jurisdiction
		// pattern sets, under every method: a backend that does not know a
		// Dutch plate does not hide one. The backend's entity wins an overlap.
		return $this->patternSets->merge(
			entities: $entities,
			query: $query,
			codes: $this->enabledPatternSetCodes(),
			isRegex: $method === self::METHOD_REGEX
		);
	}//end detectEntities()

	/**
	 * The entities one concrete method detects in the query's text.
	 *
	 * @param EntityDetectionQuery $query  Text, entity filter and minimum confidence.
	 * @param string               $method A resolved method.
	 *
	 * @return array The detected entities.
	 *
	 * @throws Exception When the method is unknown.
	 */
	private function detectWithMethod(EntityDetectionQuery $query, string $method): array {
		return match ($method) {
			self::METHOD_REGEX => $this->detectWithRegex(query: $query),
			self::METHOD_PRESIDIO => $this->detectWithPresidio(query: $query),
			self::METHOD_OPENANONYMISER => $this->detectWithOpenAnonymiser(query: $query),
			self::METHOD_LLM => $this->detectWithLLM(query: $query),
			self::METHOD_HYBRID => $this->detectWithHybrid(query: $query),
			default => throw new Exception("Unknown detection method: {$method}")
		};//end match
	}//end detectWithMethod()

	/**
	 * The jurisdiction pattern set codes enabled in the file settings, read once per handler.
	 *
	 * A settings read that fails runs every known set: a needless redaction
	 * is the safe side, a missed BSN or plate leaks.
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JurisdictionPatternSets::codes() reads the registry constant.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	private function enabledPatternSetCodes(): array {
		if ($this->patternSetCodes !== null) {
			return $this->patternSetCodes;
		}

		$this->patternSetCodes = $this->readPatternSetCodes();

		return $this->patternSetCodes;
	}//end enabledPatternSetCodes()

	/**
	 * The pattern set codes the file settings enable; every known set when the settings cannot be read.
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JurisdictionPatternSets::codes() reads the registry constant.
	 */
	private function readPatternSetCodes(): array {
		try {
			$codes = ($this->backends->settingsService->getFileSettingsOnly()['entityPatternSets'] ?? []);
			return array_values(array_filter((array) $codes, 'is_string'));
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] Could not read the enabled pattern sets, running all: '.$e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return JurisdictionPatternSets::codes();
		}
	}//end readPatternSetCodes()

	/**
	 * Resolve the requested method to a concrete, runnable method.
	 *
	 * Guards against the removed `auto` sentinel (which legacy installs may still
	 * have stored) and any unknown/empty value by deferring to the single source
	 * of truth — `AnonymisationInterface::effectiveMethod()` — which
	 * applies the availability/precedence rules. Concrete known methods pass through.
	 *
	 * @param string $method The requested method.
	 *
	 * @return string A concrete method from AnonymisationMethodsInterface::METHODS.
	 */
	private function resolveMethod(string $method): string {
		if (in_array($method, AnonymisationMethodsInterface::METHODS, true) === true) {
			return $method;
		}

		try {
			return $this->backends->anonymiser->effectiveMethod();
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] Could not resolve method "' . $method . '", falling back to regex: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return self::METHOD_REGEX;
		}
	}//end resolveMethod()

	/**
	 * Detect entities using regex patterns.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 */
	private function detectWithRegex(EntityDetectionQuery $query): array {
		return $this->regexDetector->detect(query: $query);
	}//end detectWithRegex()

	/**
	 * Detect entities using Presidio service.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 *
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written.
	 */
	private function detectWithPresidio(EntityDetectionQuery $query): array {
		return $this->presidio->detect(query: $query);
	}//end detectWithPresidio()

	/**
	 * Detect entities using OpenAnonymiser service.
	 *
	 * OpenAnonymiser is a Dutch-focused PII detection service with an API similar
	 * to Presidio but with key differences: endpoint at /api/v1/analyze, response
	 * wrapped in {"pii_entities": [...]}, includes "text" field per entity, and
	 * defaults to Dutch language.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written.
	 */
	private function detectWithOpenAnonymiser(EntityDetectionQuery $query): array {
		try {
			return ($this->openAnonymiser->analyze(query: $query) ?? $this->detectWithRegex(query: $query));
		} catch (AnalyzeRequestRejectedException $e) {
			// Reached and refused: the request is wrong, not the network, and
			// the regex fallback would hide that behind e-mail/phone/IBAN only.
			$this->logRejectedAnalyze(rejection: $e);
			throw $e;
		} catch (TextDisclosureNotRecordedException $e) {
			// The text was not sent; the regex fallback would hide that.
			throw $e;
		} catch (Exception $e) {
			return $this->regexAfterFailure(query: $query, failure: $e);
		}//end try
	}//end detectWithOpenAnonymiser()

	/**
	 * The entity types the configured OpenAnonymiser can report, in our names.
	 *
	 * @return list<string>|null The types, or null when OpenAnonymiser cannot be reached or answers no list.
	 *
	 * @throws Exception When the stored credentials cannot be read.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function listOpenAnonymiserEntityTypes(): ?array {
		return $this->openAnonymiser->listEntityTypes();
	}//end listOpenAnonymiserEntityTypes()

	/**
	 * Log a failed OpenAnonymiser detection and detect with the regex patterns instead.
	 *
	 * @param EntityDetectionQuery $query   Text, entity filter and minimum confidence.
	 * @param Exception            $failure Why OpenAnonymiser failed.
	 *
	 * @return array The entities the regex patterns detect.
	 */
	private function regexAfterFailure(EntityDetectionQuery $query, Exception $failure): array {
		$this->logger->error(
			message: '[EntityRecognitionHandler] OpenAnonymiser detection failed: ' . $failure->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $this->detectWithRegex(query: $query);
	}//end regexAfterFailure()

	/**
	 * Log an analyze request the service refused as a request error.
	 *
	 * @param AnalyzeRequestRejectedException $rejection The refusal.
	 *
	 * @return void
	 */
	private function logRejectedAnalyze(AnalyzeRequestRejectedException $rejection): void {
		$this->logger->error(
			message: '[EntityRecognitionHandler] ' . $rejection->getMessage() . ' (a request error; the regex detector is not used for it)',
			context: ['file' => __FILE__, 'line' => __LINE__, 'status' => $rejection->getStatus()]
		);
	}//end logRejectedAnalyze()

	/**
	 * Detect entities using LLM.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 */
	private function detectWithLLM(EntityDetectionQuery $query): array {
		// TODO: Implement LLM-based entity extraction.
		// For now, fall back to regex.
		$this->logger->debug(
			message: '[EntityRecognitionHandler] LLM extraction not yet implemented, using regex fallback',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $this->detectWithRegex(query: $query);
	}//end detectWithLLM()

	/**
	 * The entities the local patterns and OpenAnonymiser find together.
	 *
	 * Each entity says which method found it (`detectionMethod`), an entity both find at the
	 * same place is kept once, and when OpenAnonymiser is not configured or does not answer the
	 * pattern results stand and the failure is logged.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array The merged entities.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	private function detectWithHybrid(EntityDetectionQuery $query): array {
		$found = self::taggedWith(entities: $this->detectWithRegex(query: $query), method: self::METHOD_REGEX);
		$model = $this->hybridModelEntities(query: $query);
		if ($model === null) {
			return $found;
		}

		return self::withoutDoubles(entities: [...$found, ...self::taggedWith(entities: $model, method: self::METHOD_OPENANONYMISER)]);
	}//end detectWithHybrid()

	/**
	 * What OpenAnonymiser finds for a hybrid run, or null when it is not configured or failed (logged).
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array|null The entities, null when the pattern results must stand alone.
	 */
	private function hybridModelEntities(EntityDetectionQuery $query): ?array {
		try {
			$model = $this->openAnonymiser->analyze(query: $query);
		} catch (Exception $e) {
			$this->logHybridFallback(level: 'error', reason: 'failed: ' . $e->getMessage());
			return null;
		}

		if ($model === null) {
			$this->logHybridFallback(level: 'warning', reason: 'is not configured or not reachable');
		}

		return $model;
	}//end hybridModelEntities()

	/**
	 * Say that a hybrid run continues on the pattern results alone.
	 *
	 * @param string $level  The log level, `error` or `warning`.
	 * @param string $reason What happened to OpenAnonymiser.
	 *
	 * @return void
	 */
	private function logHybridFallback(string $level, string $reason): void {
		$this->logger->{$level}(
			message: '[EntityRecognitionHandler] Hybrid detection: OpenAnonymiser ' . $reason . ', using the pattern results only',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logHybridFallback()

	/**
	 * The entities, each marked with the method that found it.
	 *
	 * @param array  $entities The detected entities.
	 * @param string $method   The method that found them.
	 *
	 * @return array The same entities with `detectionMethod` set.
	 */
	private static function taggedWith(array $entities, string $method): array {
		return array_map(static fn (array $entity): array => ($entity + ['detectionMethod' => $method]), array_values($entities));
	}//end taggedWith()

	/**
	 * One entity where several of the same type overlap; the more confident one stays, the earlier on a tie.
	 *
	 * @param array $entities Entities of both methods, patterns first.
	 *
	 * @return array The entities without doubles.
	 */
	private static function withoutDoubles(array $entities): array {
		$kept = [];
		foreach ($entities as $entity) {
			$twin = self::twinOf(entity: $entity, kept: $kept);
			if ($twin === null) {
				$kept[] = $entity;
			} elseif ((float)($entity['confidence'] ?? 0) > (float)($kept[$twin]['confidence'] ?? 0)) {
				$kept[$twin] = $entity;
			}
		}

		return $kept;
	}//end withoutDoubles()

	/**
	 * The index of the kept entity this one doubles, or null.
	 *
	 * @param array $entity The entity.
	 * @param array $kept   The entities kept so far.
	 *
	 * @return int|null
	 */
	private static function twinOf(array $entity, array $kept): ?int {
		foreach ($kept as $index => $other) {
			if (self::sameSpot(a: $entity, b: $other) === true) {
				return $index;
			}
		}

		return null;
	}//end twinOf()

	/**
	 * Whether two entities are the same type and their text ranges overlap.
	 *
	 * @param array $a One entity.
	 * @param array $b Another entity.
	 *
	 * @return bool
	 */
	private static function sameSpot(array $a, array $b): bool {
		if (($a['type'] ?? null) !== ($b['type'] ?? null)) {
			return false;
		}

		return ($a['position_start'] ?? 0) < ($b['position_end'] ?? 0) && ($b['position_start'] ?? 0) < ($a['position_end'] ?? 0);
	}//end sameSpot()

	/**
	 * The organisation a new entity found in a chunk belongs to: the chunk's, else the active one.
	 *
	 * @param Chunk $chunk The chunk.
	 *
	 * @return string|null The organisation UUID, or null.
	 */
	private function entityOrganisation(Chunk $chunk): ?string {
		$organisation = $chunk->getOrganisation();
		if ($organisation !== null && $organisation !== '') {
			return $organisation;
		}

		return $this->resolvedOrganisation(organisation: $organisation);
	}//end entityOrganisation()

	/**
	 * The organisation the resolver picks for a chunk without one, or the chunk's own value
	 * when there is no container or no resolver.
	 *
	 * @param string|null $organisation The chunk's organisation (null or empty).
	 *
	 * @return string|null The organisation UUID, or null.
	 */
	private function resolvedOrganisation(?string $organisation): ?string {
		if ($this->backends->container === null) {
			return $organisation;
		}

		try {
			$resolver = $this->backends->container->get(EntityOrganisationResolverInterface::class);
		} catch (\Throwable $e) {
			return $organisation;
		}

		return $resolver->forSource(sourceOrganisation: $organisation);
	}//end resolvedOrganisation()

	/**
	 * Get category for entity type.
	 *
	 * Lifted to `public static` so flows that produce GdprEntity rows
	 * outside the detector pipeline (notably the manual-entity endpoint
	 * in `ManualEntityService`) can derive the same category mapping
	 * without taking on this handler's DI graph. The `oc_openregister_entities.category`
	 * column is NOT NULL with no default — every insert path MUST set it,
	 * and consistency with detector-produced rows is desirable so the
	 * catalogue stays homogeneous.
	 *
	 * Delegates to {@see EntityCategory::forType()}.
	 *
	 * @param string $type Entity type tag (e.g. `PERSON`, `IBAN`).
	 *
	 * @return string One of the `CATEGORY_*` constants on this class.
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function getCategoryForType(string $type): string {
		return EntityCategory::forType(type: $type);
	}//end getCategoryForType()

	/**
	 * Extract context around entity position.
	 *
	 * @param array           $detected One detected entity: its start and end position.
	 * @param ChunkEntityScan $scan     The full text and the context window size.
	 *
	 * @return string Context string.
	 */
	private function extractContext(array $detected, ChunkEntityScan $scan): string {
		$start = max(0, $detected['position_start'] - $scan->contextWindow);
		$end = min(strlen($scan->text), $detected['position_end'] + $scan->contextWindow);

		return substr($scan->text, $start, $end - $start);
	}//end extractContext()

}//end class
