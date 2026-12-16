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
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use DateTime;
use Exception;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserRequestInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use OCA\OpenRegister\Service\Anonymisation\CapacitySuggester;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterMatcher;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterRun;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;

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
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */
class EntityRecognitionHandler implements TextEntityDetectorInterface {

	/**
	 * The longest archive member path a relation keeps (the `archive_member` column's length).
	 *
	 * @var integer
	 */
	private const MEMBER_LENGTH = 1024;

	/**
	 * Entity type constants.
	 */
	public const ENTITY_TYPE_PERSON = 'PERSON';
	public const ENTITY_TYPE_ORGANIZATION = 'ORGANIZATION';
	public const ENTITY_TYPE_LOCATION = 'LOCATION';
	public const ENTITY_TYPE_EMAIL = 'EMAIL';
	public const ENTITY_TYPE_PHONE = 'PHONE';
	public const ENTITY_TYPE_ADDRESS = 'ADDRESS';
	public const ENTITY_TYPE_DATE = 'DATE';
	public const ENTITY_TYPE_IBAN = 'IBAN';
	public const ENTITY_TYPE_SSN = 'SSN';
	public const ENTITY_TYPE_IP_ADDRESS = 'IP_ADDRESS';
	public const ENTITY_TYPE_LICENSE_PLATE = 'LICENSE_PLATE';

	/**
	 * Our entity types in anonymiq's (OpenAnonymiser's) own vocabulary.
	 *
	 * Anonymiq validates `entities` against its SUPPORTED_PII_ENTITIES_TO_ANONYMIZE
	 * (anonymiq `src/api/config.py`) and answers 422 to any other name, so the
	 * Presidio names (`EMAIL_ADDRESS`, `IBAN_CODE`, `US_SSN`) must not be sent
	 * to it (or#4115). A type it does not know is left out.
	 *
	 * @var array<string, string>
	 */
	private const OPENANONYMISER_ENTITY_NAMES = [
		self::ENTITY_TYPE_PERSON => 'PERSON',
		self::ENTITY_TYPE_LOCATION => 'LOCATION',
		self::ENTITY_TYPE_PHONE => 'PHONE_NUMBER',
		self::ENTITY_TYPE_EMAIL => 'EMAIL',
		self::ENTITY_TYPE_ORGANIZATION => 'ORGANIZATION',
		self::ENTITY_TYPE_IBAN => 'IBAN',
		self::ENTITY_TYPE_DATE => 'DATE_TIME',
		self::ENTITY_TYPE_ADDRESS => 'ADDRESS',
	];

	/**
	 * Detection method constants.
	 */
	public const METHOD_REGEX = 'regex';
	public const METHOD_PRESIDIO = 'presidio';
	public const METHOD_OPENANONYMISER = 'openanonymiser';
	public const METHOD_LLM = 'llm';
	public const METHOD_HYBRID = 'hybrid';
	public const METHOD_MANUAL = 'manual';

	/**
	 * Category constants.
	 */
	public const CATEGORY_PERSONAL_DATA = 'personal_data';
	public const CATEGORY_SENSITIVE_PII = 'sensitive_pii';
	public const CATEGORY_BUSINESS_DATA = 'business_data';
	public const CATEGORY_CONTEXTUAL_DATA = 'contextual_data';
	public const CATEGORY_TEMPORAL_DATA = 'temporal_data';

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
	 * The regex pattern definitions the regex method detects with: entity type, pattern,
	 * category and confidence.
	 *
	 * @var array<array{type: string, pattern: string, category: string, confidence: float}>
	 */
	private const REGEX_PATTERNS = [
		[
			'type' => self::ENTITY_TYPE_EMAIL,
			'pattern' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
			'category' => self::CATEGORY_PERSONAL_DATA,
			'confidence' => 0.9,
		],
		[
			'type' => self::ENTITY_TYPE_PHONE,
			// A phone number, not any run of digits: an international number
			// (+ or 00, a country code, 7-13 digits, an optional (0)), a Dutch
			// national one (0 and nine more digits) or a 3-3-4 number with
			// separators, each standing alone. The old `\+?[1-9]\d{1,14}` read
			// every year and amount as a phone (a PDF's CreationDate then
			// failed redaction) and cut '06-12345678' to '12345678'.
			'pattern' => '/(?<![\w+])(?:'
				.'(?:\+|00)[1-9]\d{0,2}(?:[\s.-]?\(0\))?(?:[\s.-]?\d){6,12}'
				.'|0(?:[\s.-]?\d){9}'
				.'|\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4}'
				.')(?!\w)/',
			'category' => self::CATEGORY_PERSONAL_DATA,
			'confidence' => 0.7,
		],
		[
			'type' => self::ENTITY_TYPE_IBAN,
			'pattern' => '/[A-Z]{2}\d{2}[A-Z0-9]{4}\d{7}([A-Z0-9]?){0,16}/',
			'category' => self::CATEGORY_SENSITIVE_PII,
			'confidence' => 0.8,
		],
	];

	/**
	 * Our entity types as Presidio names them.
	 *
	 * @var array<string, string>
	 */
	private const TO_PRESIDIO = [
		self::ENTITY_TYPE_PERSON => 'PERSON',
		self::ENTITY_TYPE_ORGANIZATION => 'ORGANIZATION',
		self::ENTITY_TYPE_LOCATION => 'LOCATION',
		self::ENTITY_TYPE_EMAIL => 'EMAIL_ADDRESS',
		self::ENTITY_TYPE_PHONE => 'PHONE_NUMBER',
		self::ENTITY_TYPE_DATE => 'DATE_TIME',
		self::ENTITY_TYPE_IBAN => 'IBAN_CODE',
		self::ENTITY_TYPE_SSN => 'US_SSN',
		self::ENTITY_TYPE_IP_ADDRESS => 'IP_ADDRESS',
	];

	/**
	 * Presidio's entity types as we name them; a type not listed keeps its Presidio name.
	 *
	 * @var array<string, string>
	 */
	private const FROM_PRESIDIO = [
		'PERSON' => self::ENTITY_TYPE_PERSON,
		'ORGANIZATION' => self::ENTITY_TYPE_ORGANIZATION,
		'LOCATION' => self::ENTITY_TYPE_LOCATION,
		'EMAIL_ADDRESS' => self::ENTITY_TYPE_EMAIL,
		'PHONE_NUMBER' => self::ENTITY_TYPE_PHONE,
		'DATE_TIME' => self::ENTITY_TYPE_DATE,
		'IBAN_CODE' => self::ENTITY_TYPE_IBAN,
		'US_SSN' => self::ENTITY_TYPE_SSN,
		'IP_ADDRESS' => self::ENTITY_TYPE_IP_ADDRESS,
		'CREDIT_CARD' => 'CREDIT_CARD',
		'CRYPTO' => 'CRYPTO',
		'URL' => 'URL',
		'NRP' => 'NRP',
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
	 * The register of officials a person's capacity is read from (REQ-DKP-001).
	 *
	 * @var OfficialsDirectory|null
	 */
	private readonly ?OfficialsDirectory $officials;

	/**
	 * The persons and place registers a person is matched against (REQ-DKP-003).
	 *
	 * @var PersonRegisterMatcher|null
	 */
	private readonly ?PersonRegisterMatcher $personRegisters;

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
		$this->officials       = $rules->people->officials;
		$this->personRegisters = $rules->people->personRegisters;
	}//end __construct()

	/**
	 * The minimum confidence a detection needs: the caller's, else the organisation's setting.
	 *
	 * @param array<string, mixed> $options Processing options; `confidence_threshold` wins when given.
	 *
	 * @return float The threshold.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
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
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid2/tasks.md#task-14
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
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid2/tasks.md#task-14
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
	 * The source's chunks, without the metadata chunks (chunk_index = -1).
	 *
	 * @param EntityExtractionRequest $request The source and the processing options.
	 *
	 * @return Chunk[]
	 */
	private function contentChunks(EntityExtractionRequest $request): array {
		$chunks = $this->stores->chunkMapper->findBySource(sourceType: $request->sourceType, sourceId: $request->sourceId);

		return array_filter(
			$chunks,
			fn ($chunk) => $chunk->getChunkIndex() !== -1
		);
	}//end contentChunks()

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
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid2/tasks.md#task-14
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
		$detectedEntities = $this->applyPolicy(detectedEntities: $detectedEntities, text: $scan->text, options: $options);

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
	 * @param array                $detectedEntities The method's detections.
	 * @param string               $text             The chunk's text.
	 * @param array<string, mixed> $options          Processing options; `policyContext.requestRef` scopes request rules.
	 *
	 * @return array The detections with the policy applied.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.2
	 */
	private function applyPolicy(array $detectedEntities, string $text, array $options): array {
		if ($this->policy === null) {
			return $detectedEntities;
		}

		return $this->policy->apply(detected: $detectedEntities, text: $text, requestRef: self::requestRef(options: $options));
	}//end applyPolicy()

	/**
	 * The request a call is made for: `policyContext.requestRef` (or `policy_context.requestRef`), null for none.
	 *
	 * @param array<string, mixed> $options Processing options.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-002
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
		$capacity = $this->capacityRun(detectedEntities: $detectedEntities);
		$registers = $this->personRegisterRun(detectedEntities: $detectedEntities);

		foreach ($detectedEntities as $detected) {
			// REQ-DKP-003: matched against the registers before it is stored, whatever method detected it.
			$detected = $registers->apply(detected: $detected);
			try {
				$storedEntities[] = $this->storeDetectedEntity(detected: $detected, scan: $scan, capacity: $capacity);
			} catch (Exception $e) {
				$this->logStoreFailure(detected: $detected, scan: $scan, error: $e);
			}//end try
		}//end foreach

		$this->logPersonRegisterRun(run: $registers, scan: $scan);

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
	 * @param array           $detected The detection.
	 * @param ChunkEntityScan $scan     The chunk scanned.
	 * @param Exception       $error    Why it could not be stored.
	 *
	 * @return void
	 */
	private function logStoreFailure(array $detected, ChunkEntityScan $scan, Exception $error): void {
		$this->logger->error(
			message: '[EntityRecognitionHandler] Failed to store entity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk_id' => $scan->chunk->getId(),
				'type' => $detected['type'] ?? 'unknown',
				'value' => substr($detected['value'] ?? '', 0, 50),
				'error' => $error->getMessage(),
			]
		);
	}//end logStoreFailure()

	/**
	 * The persons and place registers for one batch of detections, read once;
	 * a run that changes nothing when no person was detected or no register is configured.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return PersonRegisterRun
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.3
	 */
	private function personRegisterRun(array $detectedEntities): PersonRegisterRun {
		if ($this->personRegisters === null || $this->fileSettings === null || $this->hasPerson(detectedEntities: $detectedEntities) === false) {
			return PersonRegisterRun::notConfigured();
		}

		return $this->personRegisters->run(
			personRegister: $this->fileSettings->personRegister(),
			boost: $this->fileSettings->personRegisterBoost(),
			placeRegister: $this->fileSettings->placeRegister()
		);
	}//end personRegisterRun()

	/**
	 * Record a run's persons register, purpose and number of lookups (REQ-DKP-003).
	 *
	 * @param PersonRegisterRun $run  The run.
	 * @param ChunkEntityScan   $scan The chunk scanned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.3
	 */
	private function logPersonRegisterRun(PersonRegisterRun $run, ChunkEntityScan $scan): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Persons register lookup',
			context: ['chunk_id' => $scan->chunk->getId(), 'method' => $scan->method] + $run->summary()
		);
	}//end logPersonRegisterRun()

	/**
	 * Whether a batch of detections holds a PERSON.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return boolean
	 */
	private function hasPerson(array $detectedEntities): bool {
		foreach ($detectedEntities as $detected) {
			if (($detected['type'] ?? null) === self::ENTITY_TYPE_PERSON) {
				return true;
			}
		}

		return false;
	}//end hasPerson()

	/**
	 * Store one detected entity and the relation linking it to the chunk.
	 *
	 * @param array           $detected One detected entity.
	 * @param ChunkEntityScan $scan     The chunk, its text, the method and the context window.
	 * @param array|null      $capacity The capacity policy and officials (capacityRun()), null when no person was detected.
	 *
	 * @return array{type: mixed, value: mixed, confidence: mixed} The stored entity summary.
	 *
	 * @throws Exception When the entity or the relation cannot be stored.
	 */
	private function storeDetectedEntity(array $detected, ChunkEntityScan $scan, ?array $capacity=null): array {
		$chunk = $scan->chunk;

		// Find or create entity.
		$entity = $this->findOrCreateEntity(detected: $detected, organisation: $this->entityOrganisation(chunk: $chunk));

		// Create entity relation.
		$relation = self::relationAt(entity: $entity, detected: $detected);
		$relation->setChunkId($chunk->getId());
		$relation->setDetectionMethod(self::detectionMethodOf(detected: $detected, method: $scan->method));
		$context = $this->extractContext(detected: $detected, scan: $scan);
		$relation->setContext($this->sanitizeUtf8(value: $context));
		$relation->setCreatedAt(new DateTime());
		$this->suggestCapacity(relation: $relation, detected: $detected, context: $context, capacity: $capacity);
		$this->markDetection(relation: $relation, detected: $detected);
		$this->storeRelation(relation: $relation, chunk: $chunk);

		return self::storedEntitySummary(detected: $detected);
	}//end storeDetectedEntity()

	/**
	 * What the result names of a stored detection: its type, value and confidence.
	 *
	 * @param array $detected The detection.
	 *
	 * @return array{type: mixed, value: mixed, confidence: mixed} The summary.
	 */
	private static function storedEntitySummary(array $detected): array {
		return [
			'type' => $detected['type'],
			'value' => $detected['value'],
			'confidence' => $detected['confidence'],
		];
	}//end storedEntitySummary()

	/**
	 * Store a relation with the source and archive member of the chunk it was found in.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param Chunk          $chunk    The chunk.
	 *
	 * @return void
	 *
	 * @throws Exception When the relation cannot be stored.
	 */
	private function storeRelation(EntityRelation $relation, Chunk $chunk): void {
		$this->setRelationSource(relation: $relation, chunk: $chunk);
		$relation->setArchiveMember(self::memberOf(chunk: $chunk));
		$this->insertUnlessStored(relation: $relation);
	}//end storeRelation()

	/**
	 * Mark a relation with what its detection carries: the person match, uncertainty,
	 * the term-rule decision and the pattern's legal bases.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param array          $detected The detection.
	 *
	 * @return void
	 */
	private function markDetection(EntityRelation $relation, array $detected): void {
		$relation->setPersonMatch($detected['personMatch']['source'] ?? null);
		if (($detected['uncertain'] ?? false) === true) {
			$relation->setUncertain(true);
		}

		$this->presetFromPolicy(relation: $relation, detected: $detected);
		self::fillPatternBases(relation: $relation, detected: $detected);
	}//end markDetection()

	/**
	 * A new relation to an entity at the place, and with the confidence, of a detection.
	 *
	 * @param GdprEntity $entity   The entity found.
	 * @param array      $detected The detection: its position and confidence.
	 *
	 * @return EntityRelation The relation, not yet linked to a chunk.
	 */
	private static function relationAt(GdprEntity $entity, array $detected): EntityRelation {
		$relation = new EntityRelation();
		$relation->setEntityId($entity->getId());
		$relation->setPositionStart($detected['position_start']);
		$relation->setPositionEnd($detected['position_end']);
		$relation->setConfidence($detected['confidence']);

		return $relation;
	}//end relationAt()

	/**
	 * Insert a relation unless the same finding is already stored at the same place.
	 *
	 * A re-extract carries the existing relations onto the new chunks
	 * (ChunkRelationCarryOver): the same finding at the same place is not
	 * stored a second time.
	 *
	 * @param EntityRelation $relation The relation.
	 *
	 * @return void
	 *
	 * @throws Exception When the relation cannot be stored.
	 */
	private function insertUnlessStored(EntityRelation $relation): void {
		if ($this->alreadyStored(relation: $relation) === false) {
			$this->stores->entityRelationMapper->insert($relation);
		}
	}//end insertUnlessStored()

	/**
	 * Pre-set a relation from the term rule its detection matched: the decision, the rule and the grounds.
	 *
	 * An always match is pre-set to redact, a never-only match to release
	 * (`skipAnonymization` follows the decision, as a reviewer's PATCH sets it).
	 * The lowest-uuid rule of the winning list is recorded as `policyMatch`;
	 * every matching rule is logged. The rule's grounds fill `bases` only when
	 * the relation holds none, so a reviewer's grounds are never overwritten.
	 * A detection without a match is left exactly as before.
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $detected The detection, with `policyMatch` when a rule matched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.2
	 */
	private function presetFromPolicy(EntityRelation $relation, array $detected): void {
		$match = self::ruleMatch(detected: $detected);
		if ($match === []) {
			return;
		}

		$decision = self::policyDecision(match: $match);
		$relation->setRedactionDecision($decision);
		$relation->setSkipAnonymization($decision === EntityRelation::DECISION_RELEASE);
		$relation->setPolicyMatch((string) $match['rule']);
		self::fillPolicyBases(relation: $relation, match: $match);
		$this->logRuleMatch(detected: $detected, match: $match);
	}//end presetFromPolicy()

	/**
	 * Log which term rule decided a detection, and how.
	 *
	 * @param array                $detected The detection.
	 * @param array<string, mixed> $match    The term-rule match.
	 *
	 * @return void
	 */
	private function logRuleMatch(array $detected, array $match): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Term rule matched a detection',
			context: [
				'type' => ($detected['type'] ?? null),
				'decision' => self::policyDecision(match: $match),
				'policyMatch' => $match['rule'],
				'matchedRules' => ($match['matched'] ?? []),
			]
		);
	}//end logRuleMatch()

	/**
	 * The detection's term-rule match, or an empty array when no rule matched.
	 *
	 * @param array<string, mixed> $detected The detection.
	 *
	 * @return array<string, mixed> The match, with a non-empty `rule`, or [].
	 */
	private static function ruleMatch(array $detected): array {
		$match = ($detected['policyMatch'] ?? null);
		if (is_array($match) === false || (string) ($match['rule'] ?? '') === '') {
			return [];
		}

		return $match;
	}//end ruleMatch()

	/**
	 * The decision a rule match pre-sets: release for a never-only match, else redact.
	 *
	 * @param array<string, mixed> $match The rule match.
	 *
	 * @return string One of EntityRelation's decisions.
	 */
	private static function policyDecision(array $match): string {
		if (($match['decision'] ?? null) === EntityRelation::DECISION_RELEASE) {
			return EntityRelation::DECISION_RELEASE;
		}

		return EntityRelation::DECISION_REDACT;
	}//end policyDecision()

	/**
	 * Fill the relation's grounds from the rule, only when the relation holds none.
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $match    The rule match.
	 *
	 * @return void
	 */
	private static function fillPolicyBases(EntityRelation $relation, array $match): void {
		$bases = array_values(array_map('strval', (array) ($match['bases'] ?? [])));
		if (empty($relation->getBases()) === true && $bases !== []) {
			$relation->setBases($bases);
		}
	}//end fillPolicyBases()

	/**
	 * The method a relation records: a pattern's own `pattern:<slug>`, else the run's method.
	 *
	 * @param array<string, mixed> $detected The detection.
	 * @param string               $method   The run's detection method.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	private static function detectionMethodOf(array $detected, string $method): string {
		$own = ($detected['detectionMethod'] ?? null);
		if (is_string($own) === true && $own !== '') {
			return $own;
		}

		return $method;
	}//end detectionMethodOf()

	/**
	 * Fill a relation's grounds from the pattern that found it, only when no rule filled them.
	 *
	 * The matched rule's grounds come first (presetFromPolicy), then the pattern's (REQ-RPD-005).
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $detected The detection, with `bases` when a pattern found it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-a-rule-carries-the-ground-it-implies-req-rpd-005-carried-from-filinq-req-ddarw-005
	 */
	private static function fillPatternBases(EntityRelation $relation, array $detected): void {
		$bases = array_values(array_filter((array) ($detected['bases'] ?? []), 'is_string'));
		if ($bases !== [] && empty($relation->getBases()) === true) {
			$relation->setBases($bases);
		}
	}//end fillPatternBases()

	/**
	 * Whether this finding is already stored on the file at this chunk and position.
	 *
	 * @param EntityRelation $relation The relation about to be stored.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	private function alreadyStored(EntityRelation $relation): bool {
		$fileId = $relation->getFileId();
		if ($fileId === null) {
			return false;
		}

		return $this->stores->entityRelationMapper->existsForFileAtPosition(
			fileId: (int) $fileId,
			mention: new EntityMention(
				entityId: (int) $relation->getEntityId(),
				chunkId: (int) $relation->getChunkId(),
				positionStart: (int) $relation->getPositionStart(),
				positionEnd: (int) $relation->getPositionEnd()
			)
		);
	}//end alreadyStored()

	/**
	 * The capacity policy and the officials for one batch of detections, read once; null when no person was detected.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return array{policy: CapacityPolicy, officials: list<array<string, string>>}|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
	 */
	private function capacityRun(array $detectedEntities): ?array {
		if ($this->hasPerson(detectedEntities: $detectedEntities) === false) {
			return null;
		}

		$policy = CapacityPolicy::fromStored(stored: null);
		$source = null;
		if ($this->fileSettings !== null) {
			$policy = $this->fileSettings->capacityPolicy();
			$source = $this->fileSettings->officialsSource();
		}

		return ['policy' => $policy, 'officials' => $this->officialsOf(source: $source)];
	}//end capacityRun()

	/**
	 * The officials of the configured source, none when no directory is wired.
	 *
	 * @param mixed $source The officials source from the file settings, null for the default.
	 *
	 * @return array The officials.
	 */
	private function officialsOf(mixed $source): array {
		if ($this->officials === null) {
			return [];
		}

		return $this->officials->officials(source: $source);
	}//end officialsOf()

	/**
	 * Put the suggested capacity and its source on a PERSON relation (REQ-DKP-001).
	 *
	 * The suggestion never sets skipAnonymization: an unconfirmed suggestion is
	 * anonymised like any other occurrence until a reviewer confirms it (REQ-DKP-002).
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param array          $detected The detected entity.
	 * @param string         $context  The text around the occurrence.
	 * @param array|null     $capacity The capacity policy and officials (capacityRun()), null when no person was detected.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
	 */
	private function suggestCapacity(EntityRelation $relation, array $detected, string $context, ?array $capacity): void {
		if ($capacity === null || ($detected['type'] ?? null) !== self::ENTITY_TYPE_PERSON) {
			return;
		}

		$suggestion = (new CapacitySuggester())->suggest(
			name: (string) ($detected['value'] ?? ''),
			context: $context,
			officials: $capacity['officials'],
			policy: $capacity['policy']
		);
		$relation->setCapacity($suggestion['capacity']);
		$relation->setCapacitySource($suggestion['capacitySource']);
	}//end suggestCapacity()

	/**
	 * The archive member path a chunk belongs to, cut to the stored length; null outside an archive.
	 *
	 * Archive extraction writes each member's chunks under the archive file with
	 * `positionReference.member`, so detection over the archive runs member by
	 * member and each relation names the member its chunk came from.
	 *
	 * @param Chunk $chunk The chunk the entity was found in.
	 *
	 * @return string|null The member path, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private static function memberOf(Chunk $chunk): ?string {
		$member = ($chunk->getPositionReference()['member'] ?? null);
		if (is_string($member) === false || $member === '') {
			return null;
		}

		return mb_substr($member, 0, self::MEMBER_LENGTH);
	}//end memberOf()

	/**
	 * Set the source references on a relation from the chunk's source type.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param Chunk          $chunk    The chunk the entity was found in.
	 *
	 * @return void
	 */
	private function setRelationSource(EntityRelation $relation, Chunk $chunk): void {
		if ($chunk->getSourceType() === 'file') {
			$relation->setFileId($chunk->getSourceId());
			return;
		}

		if ($chunk->getSourceType() === 'object') {
			$relation->setObjectId($chunk->getSourceId());

			// Populate disambiguating columns so DSAR /
			// retention-enforcement composition can resolve the
			// owning object deterministically across magic-tables.
			// The int `object_id` alone collides because magic-table
			// sequences are scoped per-table.
			$this->populateObjectContextOnRelation(
				relation: $relation,
				objectId: $chunk->getSourceId()
			);
		}
	}//end setRelationSource()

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
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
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
	 * of truth — `AnonymisationBackendService::getState()->effectiveMethod` — which
	 * applies the availability/precedence rules. Concrete known methods pass through.
	 *
	 * @param string $method The requested method.
	 *
	 * @return string A concrete method from BackendMethodsInterface::METHODS.
	 */
	private function resolveMethod(string $method): string {
		if (in_array($method, BackendMethodsInterface::METHODS, true) === true) {
			return $method;
		}

		try {
			return $this->backends->anonymiser->getState()->effectiveMethod;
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
		// Country-specific identifiers (a BSN, a Dutch plate) are not here:
		// the enabled jurisdiction pattern sets run after every method
		// (or#4104), see detectEntities().
		$entities = $this->matchRegexPatterns(query: $query);

		// Filter by confidence threshold.
		$confidenceThreshold = $query->confidenceThreshold;
		return array_filter(
			$entities,
			fn ($e) => $e['confidence'] >= $confidenceThreshold
		);
	}//end detectWithRegex()

	/**
	 * Match the generic regex patterns the query asks for.
	 *
	 * @param EntityDetectionQuery $query Text and entity filter.
	 *
	 * @return array Matched entities, unfiltered by confidence.
	 */
	private function matchRegexPatterns(EntityDetectionQuery $query): array {
		$entities = [];
		foreach ($this->getRegexPatterns() as $patternDef) {
			// Skip entity types not requested.
			if ($query->wants(type: $patternDef['type']) === false) {
				continue;
			}

			$entities = array_merge($entities, $this->matchRegexPattern(patternDef: $patternDef, text: $query->text));
		}

		return $entities;
	}//end matchRegexPatterns()

	/**
	 * Match one regex pattern definition against the text.
	 *
	 * @param array  $patternDef Pattern definition (type, pattern, category, confidence).
	 * @param string $text       Text to analyse.
	 *
	 * @return array The entities the pattern matched.
	 */
	private function matchRegexPattern(array $patternDef, string $text): array {
		$entities = [];
		if (preg_match_all($patternDef['pattern'], $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
			foreach ($matches[0] as $match) {
				$entities[] = self::regexEntity(patternDef: $patternDef, match: $match);
			}
		}

		return $entities;
	}//end matchRegexPattern()

	/**
	 * One regex match as a detected entity.
	 *
	 * @param array $patternDef Pattern definition (type, pattern, category, confidence).
	 * @param array $match      The matched text and its byte offset.
	 *
	 * @return array The entity.
	 */
	private static function regexEntity(array $patternDef, array $match): array {
		return [
			'type' => $patternDef['type'],
			'value' => $match[0],
			'category' => $patternDef['category'],
			'position_start' => $match[1],
			'position_end' => $match[1] + strlen($match[0]),
			'confidence' => $patternDef['confidence'],
		];
	}//end regexEntity()

	/**
	 * Get regex pattern definitions for entity detection.
	 *
	 * Returns an array of pattern definitions, each containing the entity type,
	 * regex pattern, category, and confidence level.
	 *
	 * @return array<array{type: string, pattern: string, category: string, confidence: float}> Pattern definitions.
	 */
	private function getRegexPatterns(): array {
		return self::REGEX_PATTERNS;
	}//end getRegexPatterns()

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
		try {
			return $this->runPresidio(query: $query);
		} catch (TextDisclosureNotRecordedException $e) {
			// The text was not sent; the regex fallback would hide that.
			throw $e;
		} catch (Exception $e) {
			$this->logger->error(
				message: '[EntityRecognitionHandler] Presidio detection failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $this->detectWithRegex(query: $query);
		}//end try
	}//end detectWithPresidio()

	/**
	 * Ask Presidio for entities, falling back to regex when it is not configured or not reachable.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities.
	 *
	 * @throws Exception When settings or the request fail.
	 */
	private function runPresidio(EntityDetectionQuery $query): array {
		$presidioEndpoint = $this->presidioEndpoint();
		if ($presidioEndpoint === null) {
			return $this->detectWithRegex(query: $query);
		}

		$request = $this->presidioRequest(query: $query);
		$apiResults = $this->postToPresidio(request: $request, endpoint: $presidioEndpoint);
		if ($apiResults === null) {
			return $this->detectWithRegex(query: $query);
		}

		return $this->presidioEntities(apiResults: $apiResults, request: $request);
	}//end runPresidio()

	/**
	 * Convert Presidio's results to our format.
	 *
	 * @param array          $apiResults Presidio's results.
	 * @param AnalyzeRequest $request    The analyze request.
	 *
	 * @return array Detected entities.
	 */
	private function presidioEntities(array $apiResults, AnalyzeRequest $request): array {
		$this->logger->debug(
			message: '[EntityRecognitionHandler] Presidio found ' . count($apiResults) . ' entities',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		// Convert results to our format.
		return $this->convertApiResultsToEntities(apiResults: $apiResults, request: $request);
	}//end presidioEntities()

	/**
	 * The configured Presidio endpoint, or null (with a warning) when none is configured.
	 *
	 * @return string|null The endpoint without a trailing slash, or null.
	 *
	 * @throws Exception When the settings cannot be read.
	 */
	private function presidioEndpoint(): ?string {
		$fileSettings = $this->backends->settingsService->getFileSettingsOnly();
		// Strip a trailing slash to avoid a double-slash "//analyze" URL
		// (some servers 404, silently sending the run to the regex fallback).
		$presidioEndpoint = $this->endpointSetting(fileSettings: $fileSettings, key: 'presidioApiEndpoint');

		if (empty($presidioEndpoint) === true) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] Presidio endpoint not configured, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		return $presidioEndpoint;
	}//end presidioEndpoint()

	/**
	 * A configured endpoint setting, trimmed and without a trailing slash.
	 *
	 * @param array  $fileSettings The stored file settings.
	 * @param string $key          The setting holding the endpoint.
	 *
	 * @return string The endpoint, or '' when none is configured.
	 */
	private function endpointSetting(array $fileSettings, string $key): string {
		return rtrim(trim((string)($fileSettings[$key] ?? '')), '/');
	}//end endpointSetting()

	/**
	 * The analyze request for Presidio: English, Presidio's entity names, no default confidence.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return AnalyzeRequest
	 */
	private function presidioRequest(EntityDetectionQuery $query): AnalyzeRequest {
		return new AnalyzeRequest(
			query: $query,
			dialect: new AnalyzeDialect(
				language: 'en',
				nameMap: null,
				method: self::METHOD_PRESIDIO,
				defaultConfidence: 0
			)
		);
	}//end presidioRequest()

	/**
	 * Post an analyze request to Presidio's /analyze route.
	 *
	 * @param AnalyzeRequest $request  The analyze request.
	 * @param string         $endpoint The Presidio endpoint.
	 *
	 * @return array|null The results, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When Presidio answers with a request error.
	 */
	private function postToPresidio(AnalyzeRequest $request, string $endpoint): ?array {
		// Make HTTP request and parse response.
		return $this->postAnalyzeRequest(
			call: new AnalyzeCall(
				url: $endpoint . '/analyze',
				requestBody: $this->buildAnalyzeRequestBody(request: $request),
				serviceName: 'Presidio',
				source: $request->query->source
			)
		);
	}//end postToPresidio()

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
			return $this->runOpenAnonymiser(query: $query);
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
	 * Ask OpenAnonymiser for entities, falling back to regex when it cannot be reached.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 * @throws Exception                       When settings or the request fail.
	 */
	private function runOpenAnonymiser(EntityDetectionQuery $query): array {
		// Get OpenAnonymiser settings.
		$fileSettings = $this->backends->settingsService->getFileSettingsOnly();
		$request = $this->openAnonymiserRequest(query: $query);

		// Build request body (shared by both transports), in anonymiq's
		// own entity names: it rejects Presidio's (or#4115).
		$requestBody = $this->buildAnalyzeRequestBody(request: $request);

		// A filter anonymiq knows none of asks it for nothing. Sending no
		// `entities` list would ask it for EVERY type instead.
		if ($query->hasEntityFilter() === true && isset($requestBody['entities']) === false) {
			return [];
		}

		$transport    = $this->openAnonymiserTransport(fileSettings: $fileSettings);
		$responseData = $this->sendOpenAnonymiserRequest(
			call: self::openAnonymiserCall(requestBody: $requestBody, transport: $transport, source: $query->source),
			transport: $transport
		);

		return $this->openAnonymiserEntities(responseData: $responseData, request: $request);
	}//end runOpenAnonymiser()

	/**
	 * The entity types the configured OpenAnonymiser can report, in our names.
	 *
	 * Asks anonymiq's read-only `GET /api/v1/entity-types` over the same transport
	 * as an analyze call (the ExApp, else the configured external endpoint with its
	 * credentials). No document text is sent, so no disclosure is recorded. Each
	 * name is mapped the way detections are (PHONE_NUMBER to PHONE, DATE_TIME to
	 * DATE), so an app can key its own configuration on the types it will see.
	 *
	 * @return list<string>|null The types, or null when OpenAnonymiser cannot be reached or answers no list.
	 *
	 * @throws Exception When the stored credentials cannot be read.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function listOpenAnonymiserEntityTypes(): ?array {
		$transport = $this->openAnonymiserTransport(
			fileSettings: $this->backends->settingsService->getFileSettingsOnly()
		);

		$types = ($this->fetchOpenAnonymiserEntityTypes(transport: $transport)['entity_types'] ?? null);
		if (is_array($types) === false) {
			return null;
		}

		return $this->ourEntityTypes(types: $types);
	}//end listOpenAnonymiserEntityTypes()

	/**
	 * OpenAnonymiser's entity type names in ours, once each; anything but a non-empty name is skipped.
	 *
	 * @param array $types The names OpenAnonymiser reported.
	 *
	 * @return list<string> The types in our names.
	 */
	private function ourEntityTypes(array $types): array {
		$ours = [];
		foreach ($types as $type) {
			if (is_string($type) === true && $type !== '') {
				$ours[] = $this->mapFromPresidioEntityType(presidioType: $type);
			}
		}

		return array_values(array_unique($ours));
	}//end ourEntityTypes()

	/**
	 * The entity-types document of OpenAnonymiser: from the ExApp, else from the external endpoint.
	 *
	 * @param OpenAnonymiserTransport $transport Where and how OpenAnonymiser is reached.
	 *
	 * @return array|null The decoded answer, or null when neither answers.
	 *
	 * @throws Exception When the ExApp call fails other than by refusing the route.
	 */
	private function fetchOpenAnonymiserEntityTypes(OpenAnonymiserTransport $transport): ?array {
		$data = null;
		if ($transport->useExternal === false) {
			$data = $this->exAppEntityTypes();
		}

		if ($data === null && $transport->endpoint !== '') {
			$data = $this->getOpenAnonymiserJson(
				url: $transport->endpoint.'/api/v1/entity-types',
				extraHeaders: $transport->authHeaders
			);
		}

		return $data;
	}//end fetchOpenAnonymiserEntityTypes()

	/**
	 * The entity-types document from the OpenAnonymiser ExApp.
	 *
	 * @return array|null The decoded answer, or null when the ExApp gives none.
	 *
	 * @throws Exception When the ExApp call fails other than by refusing the route.
	 */
	private function exAppEntityTypes(): ?array {
		try {
			return $this->backends->anonymiser->requestOpenAnonymiser(
				call: new AnonymiserCall(route: '/api/v1/entity-types', params: [], method: 'GET')
			);
		} catch (AnalyzeRequestRejectedException $e) {
			// An ExApp without the route (an older anonymiq) refuses it: no list.
			return null;
		}
	}//end exAppEntityTypes()

	/**
	 * GET a JSON document from an external OpenAnonymiser; null on any failure.
	 *
	 * @param string            $url          The full URL.
	 * @param array<int, string> $extraHeaders `Name: value` header lines (credentials).
	 *
	 * @return array<string, mixed>|null The decoded body on a 2xx JSON answer, else null.
	 */
	private function getOpenAnonymiserJson(string $url, array $extraHeaders): ?array {
		$clientService = $this->backends->clientService;
		if ($clientService === null) {
			return null;
		}

		$call = new AnalyzeCall(url: $url, requestBody: [], serviceName: 'OpenAnonymiser', extraHeaders: $extraHeaders);
		try {
			$response = $clientService->newClient()->get($url, $this->analyzeGetOptions(call: $call));
		} catch (Exception $e) {
			$this->logConnectionError(serviceName: 'OpenAnonymiser', error: $e->getMessage());
			return null;
		}

		return self::successfulJson(response: $response);
	}//end getOpenAnonymiserJson()

	/**
	 * The HTTP options of a read from the anonymiser: the call's headers and a 10 second timeout.
	 *
	 * @param AnalyzeCall $call The call.
	 *
	 * @return array The request options.
	 */
	private function analyzeGetOptions(AnalyzeCall $call): array {
		return ['headers' => $this->analyzeHeaders(call: $call), 'timeout' => 10, 'http_errors' => false];
	}//end analyzeGetOptions()

	/**
	 * The decoded body of a 2xx JSON answer, else null.
	 *
	 * @param IResponse $response The answer.
	 *
	 * @return array<string, mixed>|null The decoded body, or null.
	 */
	private static function successfulJson(IResponse $response): ?array {
		if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
			return null;
		}

		$decoded = json_decode((string)$response->getBody(), true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end successfulJson()

	/**
	 * The analyze request for OpenAnonymiser: Dutch, anonymiq's entity names, 0.85 for a missing score.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return AnalyzeRequest
	 */
	private function openAnonymiserRequest(EntityDetectionQuery $query): AnalyzeRequest {
		return new AnalyzeRequest(
			query: $query,
			dialect: new AnalyzeDialect(
				language: 'nl',
				nameMap: self::OPENANONYMISER_ENTITY_NAMES,
				method: self::METHOD_OPENANONYMISER,
				defaultConfidence: 0.85
			)
		);
	}//end openAnonymiserRequest()

	/**
	 * The configured OpenAnonymiser transport: endpoint, internal or external, and credentials.
	 *
	 * @param array $fileSettings The stored file settings.
	 *
	 * @return OpenAnonymiserTransport
	 *
	 * @throws Exception When the password cannot be read.
	 */
	private function openAnonymiserTransport(array $fileSettings): OpenAnonymiserTransport {
		return new OpenAnonymiserTransport(
			// Strip a trailing slash: a configured endpoint like
			// "https://host/" would otherwise build "https://host//api/v1/analyze"
			// (double slash), which some servers 404 — sending the run silently
			// to the regex fallback.
			endpoint: $this->endpointSetting(fileSettings: $fileSettings, key: 'openAnonymiserApiEndpoint'),
			// Source: 'internal' (AppAPI ExApp, default) or 'external' (operator-entered URL).
			useExternal: (($fileSettings['openAnonymiserSource'] ?? 'internal') === 'external'),
			authHeaders: $this->openAnonymiserAuthHeaders(fileSettings: $fileSettings)
		);
	}//end openAnonymiserTransport()

	/**
	 * Convert OpenAnonymiser's answer, falling back to regex when it could not be reached.
	 *
	 * @param array|null     $responseData The response data, or null when OpenAnonymiser could not be reached.
	 * @param AnalyzeRequest $request      The analyze request.
	 *
	 * @return array Detected entities.
	 */
	private function openAnonymiserEntities(?array $responseData, AnalyzeRequest $request): array {
		if ($responseData === null) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] OpenAnonymiser unreachable, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $this->detectWithRegex(query: $request->query);
		}

		// OpenAnonymiser wraps results in {"pii_entities": [...]}.
		// If the response is a flat array of entities, use it directly.
		$anonymiserResults = $responseData['pii_entities'] ?? $responseData;

		$this->logger->debug(
			message: '[EntityRecognitionHandler] OpenAnonymiser found ' . count($anonymiserResults) . ' entities',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		// Convert results to our format.
		// OpenAnonymiser may return null score for NLP-detected entities (e.g. PERSON).
		// Treat null as high confidence (0.85) since these are spaCy NER detections.
		return $this->convertApiResultsToEntities(apiResults: $anonymiserResults, request: $request);
	}//end openAnonymiserEntities()

	/**
	 * Send an analyze request to OpenAnonymiser over the configured transport.
	 *
	 * Internal calls the ExApp through AppAPI and falls back to a configured
	 * external endpoint when the ExApp is unreachable; external posts to the
	 * operator-entered URL. A 4xx is thrown by either transport (or#4115).
	 *
	 * @param AnalyzeCall             $call      The external call: request body, endpoint, auth headers and source.
	 * @param OpenAnonymiserTransport $transport Endpoint, transport choice and credentials.
	 *
	 * @return array|null The response data, or null when OpenAnonymiser could not be reached.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 */
	private function sendOpenAnonymiserRequest(AnalyzeCall $call, OpenAnonymiserTransport $transport): ?array {
		$responseData = $this->analyzeViaExApp(requestBody: $call->requestBody, transport: $transport);
		if ($responseData !== null) {
			return $responseData;
		}

		if ($transport->endpoint === '') {
			$this->warnExternalEndpointMissing(transport: $transport);
			return null;
		}

		return $this->postAnalyzeRequest(call: $call);
	}//end sendOpenAnonymiserRequest()

	/**
	 * The call that posts an analyze request to the external OpenAnonymiser endpoint.
	 *
	 * @param array                     $requestBody The analyze request body.
	 * @param OpenAnonymiserTransport   $transport   The endpoint and its auth headers.
	 * @param TextDisclosureSource|null $source      The document the text is from, when known.
	 *
	 * @return AnalyzeCall The call.
	 */
	private static function openAnonymiserCall(array $requestBody, OpenAnonymiserTransport $transport, ?TextDisclosureSource $source): AnalyzeCall {
		return new AnalyzeCall(
			url: $transport->endpoint.'/api/v1/analyze',
			requestBody: $requestBody,
			serviceName: 'OpenAnonymiser',
			extraHeaders: $transport->authHeaders,
			source: $source
		);
	}//end openAnonymiserCall()

	/**
	 * The analyze answer from the OpenAnonymiser ExApp, when the internal transport is chosen.
	 *
	 * @param array                   $requestBody The analyze request body.
	 * @param OpenAnonymiserTransport $transport   The configured transport.
	 *
	 * @return array|null The response data, or null when external is chosen or the ExApp is unreachable.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 */
	private function analyzeViaExApp(array $requestBody, OpenAnonymiserTransport $transport): ?array {
		if ($transport->useExternal === true) {
			return null;
		}

		return $this->backends->anonymiser->requestOpenAnonymiser(
			call: new AnonymiserCall(route: '/api/v1/analyze', params: $requestBody, method: 'POST')
		);
	}//end analyzeViaExApp()

	/**
	 * Warn when the operator chose the external endpoint but configured none.
	 *
	 * @param OpenAnonymiserTransport $transport The configured transport.
	 *
	 * @return void
	 */
	private function warnExternalEndpointMissing(OpenAnonymiserTransport $transport): void {
		if ($transport->useExternal === true) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] OpenAnonymiser external endpoint not configured, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end warnExternalEndpointMissing()

	/**
	 * The HTTP Basic header for an external OpenAnonymiser, when configured.
	 *
	 * The anonymiq service can require HTTP Basic on its text routes. With no user name
	 * configured nothing is sent, which is the behaviour before credentials
	 * existed. The header is never logged.
	 *
	 * @param array $fileSettings The stored file settings.
	 *
	 * @return array<int, string> The header lines; empty when no user name is configured.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	private function openAnonymiserAuthHeaders(array $fileSettings): array {
		$username = trim((string) ($fileSettings['openAnonymiserUsername'] ?? ''));
		if ($username === '') {
			return [];
		}

		$password = $this->backends->settingsService->getOpenAnonymiserPassword();

		return ['Authorization: Basic '.base64_encode($username.':'.$password)];
	}//end openAnonymiserAuthHeaders()

	/**
	 * Build the request body for an analyze API call.
	 *
	 * Constructs the JSON request payload with text, language, and optional entity type filters.
	 *
	 * @param AnalyzeRequest $request Text and entity filter (null = all), language and the backend's entity names.
	 *
	 * @return array The request body array ready for JSON encoding.
	 */
	private function buildAnalyzeRequestBody(AnalyzeRequest $request): array {
		$query   = $request->query;
		$dialect = $request->dialect;
		$requestBody = [
			'text' => $query->text,
			'language' => $dialect->language,
		];

		// Add entity types filter if specified.
		if ($query->hasEntityFilter() === false) {
			return $requestBody;
		}

		$backendEntities = $this->backendEntityNames(entityTypes: $query->entityTypes, nameMap: $dialect->nameMap);
		if (empty($backendEntities) === false) {
			$requestBody['entities'] = $backendEntities;
		}

		return $requestBody;
	}//end buildAnalyzeRequestBody()

	/**
	 * Translate our entity types into the backend's names.
	 *
	 * @param array                      $entityTypes Our entity types.
	 * @param array<string, string>|null $nameMap     Our type to the backend's name; null uses Presidio's names.
	 *
	 * @return array The backend's entity names; types it does not know are dropped.
	 */
	private function backendEntityNames(array $entityTypes, ?array $nameMap): array {
		if ($nameMap === null) {
			return $this->mapToPresidioEntityTypes(entityTypes: $entityTypes);
		}

		return array_values(
			array_filter(
				array_map(static fn ($type) => ($nameMap[$type] ?? null), $entityTypes),
				static fn ($name) => $name !== null
			)
		);
	}//end backendEntityNames()

	/**
	 * Post an analyze request to an external entity detection service.
	 *
	 * Goes through Nextcloud's HTTP client, so the instance's outbound rules
	 * apply: an endpoint on a local or private address is refused unless the
	 * administrator set `allow_local_remote_servers`.
	 * Returns null on any failure (connection error, non-200, invalid JSON).
	 *
	 * @param AnalyzeCall $call URL, request body, service name and extra headers.
	 *
	 * @return array|null Parsed JSON response array, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException    When the service answers with a request error.
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written; nothing is sent.
	 */
	private function postAnalyzeRequest(AnalyzeCall $call): ?array {
		$serviceName = $call->serviceName;
		$clientService = $this->backends->clientService;
		if ($clientService === null) {
			$this->logConnectionError(serviceName: $serviceName, error: 'no HTTP client available');
			return null;
		}

		$body = $this->disclosedBody(call: $call);

		try {
			$response = $clientService->newClient()->post($call->url, $this->analyzePostOptions(call: $call, body: $body));
		} catch (Exception $e) {
			$this->logConnectionError(serviceName: $serviceName, error: $e->getMessage());
			return null;
		}

		return $this->acceptedHttpResponse(serviceName: $serviceName, response: $response);
	}//end postAnalyzeRequest()

	/**
	 * The decoded body of a service's HTTP answer when the service accepted the request.
	 *
	 * @param string    $serviceName The service, for the log.
	 * @param IResponse $response    The HTTP answer.
	 *
	 * @return array|null The decoded body, or null when it was not accepted or not readable.
	 *
	 * @throws AnalyzeRequestRejectedException When the service answers with a request error.
	 */
	private function acceptedHttpResponse(string $serviceName, IResponse $response): ?array {
		return $this->acceptedAnalyzeResponse(
			serviceName: $serviceName,
			response: new AnalyzeResponse(status: $response->getStatusCode(), body: $response->getBody())
		);
	}//end acceptedHttpResponse()

	/**
	 * A call's JSON body, recorded as disclosed before it is sent; when the record
	 * cannot be written this throws and nothing is sent.
	 *
	 * @param AnalyzeCall $call The call about to be made.
	 *
	 * @return string The JSON-encoded body.
	 *
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written.
	 */
	private function disclosedBody(AnalyzeCall $call): string {
		$body = (string)json_encode($call->requestBody);
		$this->recordDisclosure(call: $call, bytes: strlen($body));

		return $body;
	}//end disclosedBody()

	/**
	 * The HTTP options of an analyze post: the JSON body, the call's headers, a 30 second timeout.
	 *
	 * @param AnalyzeCall $call The call.
	 * @param string      $body The JSON-encoded request body.
	 *
	 * @return array The request options.
	 */
	private function analyzePostOptions(AnalyzeCall $call, string $body): array {
		return [
			'body' => $body,
			'headers' => $this->analyzeHeaders(call: $call),
			'timeout' => 30,
			'http_errors' => false,
		];
	}//end analyzePostOptions()

	/**
	 * Record that a call is about to send a document's text to an external service.
	 *
	 * A call without a known document is recorded under source type `unknown`, never skipped.
	 *
	 * @param AnalyzeCall $call  The call about to be made.
	 * @param int         $bytes The number of bytes it sends.
	 *
	 * @return void
	 *
	 * @throws TextDisclosureNotRecordedException When no recorder is wired or the record cannot be written.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
	 */
	private function recordDisclosure(AnalyzeCall $call, int $bytes): void {
		$recorder = $this->backends->disclosureRecorder;
		if ($recorder === null) {
			throw new TextDisclosureNotRecordedException(service: $call->serviceName);
		}

		$recorder->record(
			source: $call->source ?? new TextDisclosureSource(sourceType: 'unknown', sourceId: 0),
			service: $call->serviceName,
			url: $call->url,
			bytes: $bytes
		);
	}//end recordDisclosure()

	/**
	 * Log that the service could not be reached.
	 *
	 * @param string $serviceName Human-readable service name.
	 * @param string $error       Why the request did not get an answer.
	 *
	 * @return void
	 */
	private function logConnectionError(string $serviceName, string $error): void {
		$this->logger->error(
			message: "[EntityRecognitionHandler] {$serviceName} connection error: " . $error,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logConnectionError()

	/**
	 * The JSON content headers followed by the call's extra headers, by header name.
	 *
	 * @param AnalyzeCall $call The call, with its extra headers as `Name: value` lines.
	 *
	 * @return array<string, string>
	 */
	private function analyzeHeaders(AnalyzeCall $call): array {
		$headers = [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json',
		];

		foreach ($call->extraHeaders as $line) {
			$parts = explode(':', (string)$line, 2);
			if (count($parts) === 2) {
				$headers[trim($parts[0])] = trim($parts[1]);
			}
		}

		return $headers;
	}//end analyzeHeaders()

	/**
	 * The decoded body of an answered analyze request; a request error throws, any other non-200 is null.
	 *
	 * @param string          $serviceName Human-readable service name.
	 * @param AnalyzeResponse $response    The HTTP status and the raw response body.
	 *
	 * @return array|null The decoded array, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When the service answers with a request error.
	 */
	private function acceptedAnalyzeResponse(string $serviceName, AnalyzeResponse $response): ?array {
		$this->refuseRequestError(serviceName: $serviceName, response: $response);

		if ($response->status !== 200) {
			$this->logger->error(
				message: "[EntityRecognitionHandler] {$serviceName} returned HTTP " . $response->status,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		return $this->decodeAnalyzeResponse(serviceName: $serviceName, response: $response);
	}//end acceptedAnalyzeResponse()

	/**
	 * Throw when the service answered with a request (4xx) error.
	 *
	 * @param string          $serviceName Human-readable service name.
	 * @param AnalyzeResponse $response    The HTTP status and the raw response body.
	 *
	 * @return void
	 *
	 * @throws AnalyzeRequestRejectedException When the status is a request error.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AnalyzeRequestRejectedException is built through its named constructor.
	 */
	private function refuseRequestError(string $serviceName, AnalyzeResponse $response): void {
		$httpCode = $response->status;
		if (is_int($httpCode) === false || AnalyzeRequestRejectedException::isRequestError(status: $httpCode) === false) {
			return;
		}

		$detail = '';
		if (is_string($response->body) === true) {
			$detail = $response->body;
		}

		throw new AnalyzeRequestRejectedException(service: $serviceName, status: $httpCode, detail: $detail);
	}//end refuseRequestError()

	/**
	 * Decode a 200 analyze response body.
	 *
	 * @param string          $serviceName Human-readable service name for log messages.
	 * @param AnalyzeResponse $response    The raw response body.
	 *
	 * @return array|null The decoded array, or null when the body is not a JSON array.
	 */
	private function decodeAnalyzeResponse(string $serviceName, AnalyzeResponse $response): ?array {
		$body = $response->body;
		if (is_string($body) === false) {
			$this->logAnalyzeError(message: "{$serviceName} returned non-string response");
			return null;
		}

		$decoded = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			$this->logAnalyzeError(message: "Failed to parse {$serviceName} response");
			return null;
		}

		return $decoded;
	}//end decodeAnalyzeResponse()

	/**
	 * Log an analyze response that could not be read.
	 *
	 * @param string $message What was wrong with it.
	 *
	 * @return void
	 */
	private function logAnalyzeError(string $message): void {
		$this->logger->error(
			message: "[EntityRecognitionHandler] {$message}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logAnalyzeError()

	/**
	 * Convert API entity detection results to our internal entity format.
	 *
	 * Handles both Presidio-style and OpenAnonymiser-style result arrays, extracting
	 * entity type, value, position, and confidence for each detected entity.
	 *
	 * @param array          $apiResults Array of entity detection results from the API.
	 * @param AnalyzeRequest $request    The analysed text, the minimum confidence to include, the detection
	 *                                   method and the default confidence for a missing score.
	 *
	 * @return array Array of entities in our internal format.
	 */
	private function convertApiResultsToEntities(array $apiResults, AnalyzeRequest $request): array {
		$entities = [];
		foreach ($apiResults as $result) {
			$score = $result['score'] ?? $request->dialect->defaultConfidence;

			// Skip low confidence results.
			if ($score < $request->query->confidenceThreshold) {
				continue;
			}

			$entities[] = $this->apiResultEntity(result: ['score' => $score] + $result, request: $request);
		}//end foreach

		return $entities;
	}//end convertApiResultsToEntities()

	/**
	 * One API detection result, with its score settled, as an entity in our internal format.
	 *
	 * @param array          $result  The result: entity_type, start, end, optional text and its score.
	 * @param AnalyzeRequest $request The analysed text and the detection method.
	 *
	 * @return array The entity.
	 */
	private function apiResultEntity(array $result, AnalyzeRequest $request): array {
		$start = $result['start'] ?? 0;
		$end = $result['end'] ?? 0;
		$entityType = $this->mapFromPresidioEntityType(presidioType: $result['entity_type'] ?? 'UNKNOWN');

		return [
			'type' => $entityType,
			// Use 'text' field if available (OpenAnonymiser), otherwise extract from source text.
			'value' => $result['text'] ?? substr($request->query->text, $start, ($end - $start)),
			'category' => self::getCategoryForType(type: $entityType),
			'position_start' => $start,
			'position_end' => $end,
			'confidence' => $result['score'],
			'method' => $request->dialect->method,
		];
	}//end apiResultEntity()

	/**
	 * Map our entity types to Presidio entity types.
	 *
	 * @param array $entityTypes Our entity types.
	 *
	 * @return array Presidio entity types.
	 */
	private function mapToPresidioEntityTypes(array $entityTypes): array {
		$mapping = self::TO_PRESIDIO;

		$presidioTypes = [];
		foreach ($entityTypes as $type) {
			if (isset($mapping[$type]) === true) {
				$presidioTypes[] = $mapping[$type];
			}
		}

		return $presidioTypes;
	}//end mapToPresidioEntityTypes()

	/**
	 * Map Presidio entity type to our entity type.
	 *
	 * @param string $presidioType Presidio entity type.
	 *
	 * @return string Our entity type.
	 */
	private function mapFromPresidioEntityType(string $presidioType): string {
		return (self::FROM_PRESIDIO[$presidioType] ?? $presidioType);
	}//end mapFromPresidioEntityType()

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
	 * Detect entities using hybrid approach (combines multiple methods).
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 */
	private function detectWithHybrid(EntityDetectionQuery $query): array {
		// Start with regex for fast detection.
		$regexEntities = $this->detectWithRegex(query: $query);

		// TODO: Add Presidio validation for higher confidence.
		// TODO: Add LLM validation for ambiguous cases.
		return $regexEntities;
	}//end detectWithHybrid()

	/**
	 * Find or create an entity.
	 *
	 * @param array       $detected     One detected entity: its type, value and (optional) category.
	 * @param string|null $organisation The organisation of the chunk it was found in; looked up and stamped within it.
	 *
	 * @return GdprEntity Entity instance.
	 *
	 * @throws Exception When entity creation fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	private function findOrCreateEntity(array $detected, ?string $organisation=null): GdprEntity {
		$type = $detected['type'];
		// Scrub the value to valid UTF-8: text extracted from some PDFs
		// contains ill-formed byte sequences (e.g. a stray 0xC3 lead byte)
		// that PostgreSQL (UTF8) rejects with SQLSTATE[22021], aborting the
		// insert and losing the entity.
		$value    = $this->sanitizeUtf8(value: trim((string)($detected['value'] ?? '')));
		$category = ($detected['category'] ?? self::getCategoryForType(type: $type));
		$candidate = self::entityCandidate(type: $type, value: $value, organisation: $organisation);

		$existing = $this->existingEntity(candidate: $candidate);
		if ($existing !== null) {
			// Update timestamp.
			$existing->setUpdatedAt(new DateTime());
			$this->stores->entityMapper->update($existing);
			return $existing;
		}

		return $this->insertNewEntity(candidate: $candidate, category: $category);
	}//end findOrCreateEntity()

	/**
	 * An unsaved entity with a type, value and organisation, to look up or store.
	 *
	 * @param string      $type         The entity type.
	 * @param string      $value        The scrubbed value.
	 * @param string|null $organisation The organisation, null for none.
	 *
	 * @return GdprEntity The candidate.
	 */
	private static function entityCandidate(string $type, string $value, ?string $organisation): GdprEntity {
		$candidate = new GdprEntity();
		$candidate->setOrganisation($organisation);
		$candidate->setType($type);
		$candidate->setValue($value);

		return $candidate;
	}//end entityCandidate()

	/**
	 * Store a candidate no stored entity matched as a new entity of its category.
	 *
	 * @param GdprEntity $candidate The entity: its type, value and organisation.
	 * @param string     $category  Its category.
	 *
	 * @return GdprEntity The stored entity.
	 *
	 * @throws Exception When entity creation fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	private function insertNewEntity(GdprEntity $candidate, string $category): GdprEntity {
		$candidate->setUuid((string)Uuid::v4());
		$candidate->setCategory($category);
		$candidate->setDetectedAt(new DateTime());
		$candidate->setUpdatedAt(new DateTime());

		return $this->stores->entityMapper->insert($candidate);
	}//end insertNewEntity()

	/**
	 * The stored entity with a candidate's type and value, in the candidate's organisation.
	 *
	 * One organisation's entity row is never reused by another; an entity
	 * without organisation is only found by a candidate without one.
	 *
	 * @param GdprEntity $candidate The entity to look for: its type, value and organisation.
	 *
	 * @return GdprEntity|null The first match, or null when there is none.
	 */
	private function existingEntity(GdprEntity $candidate): ?GdprEntity {
		$qb = $this->existingEntityQuery(candidate: $candidate);

		try {
			/*
			 * @psalm-suppress InaccessibleMethod - findEntities is accessible via inheritance.
			 */

			$existingEntities = $this->stores->entityMapper->findEntitiesPublic($qb);
		} catch (DoesNotExistException $e) {
			return null;
		}

		return ($existingEntities[0] ?? null);
	}//end existingEntity()

	/**
	 * The query for the first stored entity with a candidate's type, value and organisation.
	 *
	 * @param GdprEntity $candidate The entity to look for.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryBuilder The query.
	 */
	private function existingEntityQuery(GdprEntity $candidate): \OCP\DB\QueryBuilder\IQueryBuilder {
		$qb = $this->stores->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_entities')
			->where($qb->expr()->eq('type', $qb->createNamedParameter($candidate->getType())))
			->andWhere($qb->expr()->eq('value', $qb->createNamedParameter($candidate->getValue())))
			->setMaxResults(1);
		// One organisation's entity row is never reused by another.
		$organisationMatch = $qb->expr()->isNull('organisation');
		if ($candidate->getOrganisation() !== null) {
			$organisationMatch = $qb->expr()->eq('organisation', $qb->createNamedParameter($candidate->getOrganisation()));
		}

		return $qb->andWhere($organisationMatch);
	}//end existingEntityQuery()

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

	/**
	 * Scrub a string to well-formed UTF-8 for safe PostgreSQL storage.
	 *
	 * Text extracted from some PDFs contains ill-formed UTF-8 byte sequences.
	 * PostgreSQL's UTF8 encoding rejects these on insert (SQLSTATE[22021]),
	 * which would abort the entity-relation insert and silently drop the
	 * entity — leaving residual PII in the anonymised output. Replacing the
	 * invalid bytes here keeps storage (and the downstream substitution map)
	 * intact. Operates on already-substringed context, so stored integer
	 * offsets are unaffected.
	 *
	 * @param string $value The (possibly ill-formed) input string.
	 *
	 * @return string A valid-UTF-8 string.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) iconv warns on the very ill-formed bytes it drops; @ silences that warning.
	 */
	private function sanitizeUtf8(string $value): string {
		if ($value === '') {
			return $value;
		}

		if (function_exists('mb_scrub') === true) {
			// The mb_scrub() call returns string, so no is_string() re-check.
			return mb_scrub($value, 'UTF-8');
		}

		$converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

		if ($converted === false) {
			return $value;
		}

		return $converted;
	}//end sanitizeUtf8()

	/**
	 * Populate the disambiguating object-context columns on a relation.
	 *
	 * Magic-table id sequences are scoped per-table, so the same
	 * `object_id` int can collide across tables. Storing the owning
	 * register slug + schema slug + object uuid makes downstream
	 * lookups (DSAR composition, retention enforcement) deterministic.
	 *
	 * Best-effort: on any failure (object not found, mapper throws,
	 * etc.) the legacy `object_id` is still set and the new columns
	 * stay null — preserves current behaviour.
	 *
	 * @param EntityRelation $relation Relation being persisted.
	 * @param int $objectId Magic-table object id.
	 *
	 * @return void
	 */
	private function populateObjectContextOnRelation(EntityRelation $relation, int $objectId): void {
		// Resolved lazily through the injected app container (the mapper's own
		// graph reaches back into this service's collaborators), never through
		// `\OC::$server`: outside a booted Nextcloud that autowires an unbounded
		// cycle and eats all memory (19 GB on 2026-09-08).
		if ($this->backends->container === null) {
			return;
		}

		$object = $this->contextObject(objectId: $objectId);
		if ($object === null) {
			// Best-effort enrichment; leave the new columns null.
			return;
		}

		$relation->setRegisterId((string)$object->getRegister());
		$relation->setSchemaId((string)$object->getSchema());
		$relation->setObjectUuid((string)$object->getUuid());

	}//end populateObjectContextOnRelation()

	/**
	 * The object a relation was found in, read without RBAC or multitenancy; null when it cannot be read.
	 *
	 * @param int $objectId The object id.
	 *
	 * @return mixed The object, or null.
	 */
	private function contextObject(int $objectId): mixed {
		try {
			$objectMapper = $this->backends->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);
			return $objectMapper->find(
				$objectId,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end contextObject()
}//end class
