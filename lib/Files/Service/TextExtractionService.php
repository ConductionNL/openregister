<?php

/**
 * TextExtractionService
 *
 * This service handles all text extraction logic for files in the system.
 * It consolidates extraction workflows, file tracking, and re-extraction detection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use Exception;
use JsonException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\ChunkRelationCarryOver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveExtraction;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionTarget;
use OCA\OpenRegister\Files\Service\TextExtraction\SourceText;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkSource;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityExtractionRequest;
use OCA\OpenRegister\Files\Db\MailHeader;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Files\Service\TextExtraction\ObjectHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\OpenedFile;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionAnalysis;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionObjects;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionReaders;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionStorage;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionSources;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor;
use OCA\OpenRegister\Service\File\OcrWords;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use Symfony\Component\Uid\Uuid;
use Throwable;

// Document parsing libraries.

/**
 * TextExtractionService
 *
 * Handles text extraction from files with intelligent re-extraction detection.
 * Includes chunking logic for better document processing.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Text extraction requires comprehensive document parsing methods.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex multi-format document extraction logic.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires multiple document parsing libraries and mapper types for multi-format extraction.
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)    Individual extraction methods for PDF/DOCX/XLSX/EML each require format-specific logic.
 * @SuppressWarnings(PHPMD.TooManyMethods)           One private extraction method per supported MIME group
 * (PDF/DOCX/XLSX/EML/text/object/file) plus chunking strategies; splitting into sub-services would
 * break the encapsulated extraction workflow.
 */
class TextExtractionService implements TextExtractionServiceInterface, TextExtractionRunsInterface {
	/**
	 * Default chunk size in characters
	 *
	 * @var int
	 */
	private const DEFAULT_CHUNK_SIZE = DocumentChunker::DEFAULT_CHUNK_SIZE;

	/**
	 * Default overlap size in characters
	 *
	 * @var int
	 */
	private const DEFAULT_CHUNK_OVERLAP = DocumentChunker::DEFAULT_CHUNK_OVERLAP;

	/**
	 * Maximum number of findUntrackedFiles() windows a single extractPendingFiles()
	 * call will walk while stepping over files that keep failing (WOO-576). Caps
	 * the work done by one cron tick when a large block of files is unreadable.
	 *
	 * @var int
	 */
	private const MAX_PENDING_WINDOWS = 10;

	/**
	 * Shortest shared run read as chunk overlap when text is stitched back.
	 *
	 * @var integer
	 */
	private const MIN_OVERLAP_MATCH = 16;

	/**
	 * Recursive character splitting strategy
	 *
	 * @var string
	 */
	private const RECURSIVE_CHARACTER = DocumentChunker::RECURSIVE_CHARACTER;

	/**
	 * How a single file is chunked.
	 *
	 * @var array<string, int|string>
	 */
	private const FILE_CHUNKING = [
		'chunk_size' => self::DEFAULT_CHUNK_SIZE, 'chunk_overlap' => self::DEFAULT_CHUNK_OVERLAP, 'strategy' => self::RECURSIVE_CHARACTER,
	];

	/**
	 * How each archive member is chunked: as a single file is.
	 *
	 * @var array<string, int|string>
	 */
	private const ARCHIVE_CHUNKING = self::FILE_CHUNKING;

	/**
	 * Chunk metadata summary keys and the payload key each one is read from.
	 *
	 * `extraction_method` says how the text was obtained: `llphant` when this service
	 * read the file, or what the caller named, such as `ocr` (#2033).
	 *
	 * @var array<string, string>
	 */
	private const METADATA_SUMMARY_KEYS = [
		'source_type'       => 'source_type',
		'source_id'         => 'source_id',
		'chunk_checksum'    => 'checksum',
		'text_length'       => 'length',
		'language'          => 'language',
		'language_level'    => 'language_level',
		'organisation'      => 'organisation',
		'owner'             => 'owner',
		'extraction_method' => 'method',
	];

	/**
	 * Splits extracted text into chunks.
	 *
	 * @var DocumentChunker
	 */
	public readonly DocumentChunker $chunker;

	/**
	 * Constructor
	 *
	 * @param TextExtractionSources  $sources     The file stores and the object mappers.
	 * @param ChunkMapper            $chunkMapper The chunk store, passed on to ObjectHandler.
	 * @param TextExtractionAnalysis $analysis    Entity recognition, settings, risk level and logging.
	 * @param TextExtractionReaders  $readers     The document readers.
	 */
	public function __construct(
		private readonly TextExtractionSources $sources,
		private readonly ChunkMapper $chunkMapper,
		private readonly TextExtractionAnalysis $analysis,
		private readonly TextExtractionReaders $readers,
	) {
		$this->chunker = new DocumentChunker(logger: $analysis->logger);
	}//end __construct()

	/**
	 * Extract text from a file, chunk it and detect entities, unless its chunks are up to date.
	 *
	 * @param int                   $fileId  The Nextcloud file id.
	 * @param FileExtractionOptions $options Whether to ignore up-to-date chunks and which entity types to detect.
	 *
	 * @throws NotFoundException If the file does not exist.
	 * @throws Exception If the extraction fails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	#[\Override]
	public function extractFile(int $fileId, FileExtractionOptions $options=new FileExtractionOptions()): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Starting file extraction',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId]
		);

		$ncFile = $this->requireNcFile(fileId: $fileId);
		$stamp  = new SourceStamp(sourceType: 'file', sourceId: $fileId, timestamp: (int)($ncFile['mtime'] ?? time()));
		$source = new ExtractionSource(sourceType: 'file', sourceId: $fileId, sourceMeta: $ncFile, method: 'llphant');
		if ($this->isFileUpToDate(stamp: $stamp, forceReExtract: $options->forceReExtract) === true
			|| $this->skippedAboveCeiling(source: $source) === true
		) {
			return;
		}

		$this->indexOpenedFile(file: new OpenedFile(source: $source, timestamp: $stamp->timestamp), options: $options);
	}//end extractFile()

	/**
	 * Index a file that is due for extraction: an archive member by member, any other file as one text.
	 *
	 * An archive is indexed member by member (REQ-AMS-002), or reported when its
	 * type is not opened (REQ-AMS-003).
	 *
	 * @param OpenedFile            $file    The file, its row and its mtime.
	 * @param FileExtractionOptions $options Which entity types to detect and the policy context.
	 *
	 * @return void
	 */
	private function indexOpenedFile(OpenedFile $file, FileExtractionOptions $options): void {
		if ($this->readers->archives?->handles(mimeType: (string)($file->source->sourceMeta['mimetype'] ?? '')) === true) {
			$this->indexArchive(file: $file, options: $options);
			return;
		}

		// Extract and sanitize the source text payload (includes language metadata).
		$this->indexFilePayload(
			text: $file->text(payload: $this->extractSourceText(source: $file->source)),
			options: $options
		);
	}//end indexOpenedFile()

	/**
	 * The Nextcloud file row of a file id.
	 *
	 * @param int $fileId The Nextcloud file ID.
	 *
	 * @return array<string, mixed> The file row.
	 *
	 * @throws NotFoundException If the file does not exist.
	 */
	private function requireNcFile(int $fileId): array {
		$ncFile = $this->sources->storage->fileMapper->getFile($fileId);
		if ($ncFile === null) {
			throw new NotFoundException("File with ID {$fileId} not found in Nextcloud");
		}

		return $ncFile;
	}//end requireNcFile()

	/**
	 * Whether the file is above the extraction ceiling, in which case it was recorded as skipped.
	 *
	 * A file above the ceiling is never opened: it keeps its metadata chunk,
	 * so it stays findable by name, and says why it holds no text.
	 *
	 * @param ExtractionSource $source The file and its row.
	 *
	 * @return bool True when the file was skipped.
	 */
	private function skippedAboveCeiling(ExtractionSource $source): bool {
		$ceiling = $this->extractionCeiling();
		if ($ceiling->admits(size: ($source->sourceMeta['size'] ?? null)) === true) {
			return false;
		}

		$this->persistSkippedFile(source: $source, ceiling: $ceiling);
		return true;
	}//end skippedAboveCeiling()

	/**
	 * Whether the file's chunks are up to date and still valid, so extraction is skipped.
	 *
	 * @param SourceStamp $stamp          The file and its mtime.
	 * @param bool        $forceReExtract Whether up-to-date chunks are ignored.
	 *
	 * @return bool True when the file is skipped.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller's force flag, passed on unchanged.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isFileUpToDate(SourceStamp $stamp, bool $forceReExtract): bool {
		$isUpToDate = $this->isSourceUpToDate(stamp: $stamp, forceReExtract: $forceReExtract);
		if ($forceReExtract === true || $isUpToDate === false) {
			return false;
		}

		$this->analysis->logger->debug(
			message: '[TextExtractionService] File already processed and up-to-date',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $stamp->sourceId]
		);
		return true;
	}//end isFileUpToDate()

	/**
	 * The extraction ceiling the file settings state; the default when they cannot be read.
	 *
	 * @return ExtractionCeiling
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExtractionCeiling::fromSettings is a pure named constructor.
	 */
	private function extractionCeiling(): ExtractionCeiling {
		try {
			return ExtractionCeiling::fromSettings(fileSettings: $this->analysis->settingsService->getFileSettingsOnly());
		} catch (Throwable $e) {
			$this->analysis->logger->warning(
				message: '[TextExtractionService] File settings unreadable, using the default extraction ceiling',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return new ExtractionCeiling(maxBytes: ExtractionCeiling::DEFAULT_BYTES);
		}
	}//end extractionCeiling()

	/**
	 * Store only the metadata chunk of a file above the ceiling, with the status and the ceiling that applied.
	 *
	 * @param ExtractionSource  $source  The file: its Nextcloud id and its row.
	 * @param ExtractionCeiling $ceiling The ceiling that kept it closed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-text-extraction-has-a-stated-ceiling-and-a-file-above-it-stays-findable-req-lfh-001
	 */
	private function persistSkippedFile(ExtractionSource $source, ExtractionCeiling $ceiling): void {
		$fileId = $source->sourceId;
		$ncFile = $source->sourceMeta;
		$payload = ['source_type' => 'file', 'source_id' => $fileId] + $this->skippedFileFields(ncFile: $ncFile, ceiling: $ceiling);
		$this->persistChunksForSource(text: new SourceText(payload: $payload, sourceTimestamp: (int)($ncFile['mtime'] ?? time())), chunks: []);

		$this->analysis->logger->info(
			message: '[TextExtractionService] File above the extraction ceiling; stored its metadata only',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'size' => $ncFile['size'] ?? null, 'ceiling' => $ceiling->maxBytes]
		);
	}//end persistSkippedFile()

	/**
	 * The payload fields of a file kept closed by the ceiling, after its source type and id.
	 *
	 * @param array<string, mixed> $ncFile  The file row.
	 * @param ExtractionCeiling    $ceiling The ceiling that kept it closed.
	 *
	 * @return array<string, mixed>
	 */
	private function skippedFileFields(array $ncFile, ExtractionCeiling $ceiling): array {
		return [
			'length' => 0,
			'method' => 'llphant',
			'owner' => $ncFile['owner'] ?? null,
			'organisation' => $ncFile['organisation'] ?? null,
			'extraction_status' => ExtractionCeiling::SKIPPED_TOO_LARGE,
			'ceiling_bytes' => $ceiling->maxBytes,
			'metadata' => self::fileMetadata(sourceMeta: $ncFile),
		];
	}//end skippedFileFields()

	/**
	 * Index text a caller already extracted as the content of a file.
	 *
	 * @param ProvidedTextRequest $request The file, the text, the entity types to detect and the method to record.
	 *
	 * @throws NotFoundException If the file does not exist.
	 * @throws \InvalidArgumentException If the OCR words are not valid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function extractFromProvidedText(ProvidedTextRequest $request): void {
		$ncFile = $this->sources->storage->fileMapper->getFile($request->fileId);
		if ($ncFile === null) {
			throw new NotFoundException("File with ID {$request->fileId} not found in Nextcloud");
		}

		$payload = $this->payloadFromText(
			source: new ExtractionSource(sourceType: 'file', sourceId: $request->fileId, sourceMeta: $ncFile, method: $request->method),
			rawText: $request->text
		);
		if ($request->words !== null) {
			// Kept on the metadata chunk, beside the text, for the image seam to locate entities by.
			$payload['ocr_words'] = OcrWords::normalise(words: $request->words);
		}

		$text = new SourceText(payload: $payload, sourceTimestamp: (int)($ncFile['mtime'] ?? time()));
		$this->indexFilePayload(text: $text, options: $request->extractionOptions());
	}//end extractFromProvidedText()

	/**
	 * Chunk, store and run entity recognition over a file's text payload
	 *
	 * @param SourceText            $text    The file's text payload and mtime.
	 * @param FileExtractionOptions $options The entity types to detect (null for all) and the redaction policy context.
	 *
	 * @return void
	 */
	private function indexFilePayload(SourceText $text, FileExtractionOptions $options): void {
		$fileId = $text->payload['source_id'];
		$chunks = $this->textToChunks(payload: $text->payload, options: self::FILE_CHUNKING);

		// Persist textual chunks and include the metadata chunk at the end.
		$this->persistChunksForSource(text: $text, chunks: $chunks);
		$this->sources->storage->signatures?->store(fileId: (int)$fileId, text: (string)($text->payload['text'] ?? ''));

		if ($this->extractFileEntities(fileId: $fileId, options: $options) === false) {
			return;
		}

		$this->analysis->logger->debug(
			message: '[TextExtractionService] File extraction complete',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'chunkCount' => count($chunks) + 1]
		);
	}//end indexFilePayload()

	/**
	 * Index an archive: each readable member chunked on its own, its chunks
	 * stored under the archive file with `positionReference.member` set to the
	 * member path, and the archive report kept on the metadata chunk.
	 *
	 * @param OpenedFile            $file    The archive file, its row and its mtime.
	 * @param FileExtractionOptions $options The entity types to detect and the redaction policy context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private function indexArchive(OpenedFile $file, FileExtractionOptions $options): void {
		$source     = $file->source;
		$extraction = $this->archiveExtraction(source: $source);
		[$chunks, $texts] = $this->archiveMemberChunks(source: $source, extraction: $extraction);

		$payload = [...$this->archivePayload(source: $source, text: implode("\n\n", $texts)), 'archive' => $extraction->report()];
		$this->persistChunksForSource(text: $file->text(payload: $payload), chunks: $chunks);
		$this->sources->storage->signatures?->store(fileId: $source->sourceId, text: (string)($payload['text'] ?? ''));

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Archive indexed',
			context: [...self::archiveLogContext(source: $source, extraction: $extraction), 'chunkCount' => count($chunks)]
		);

		if ($chunks !== []) {
			$this->extractFileEntities(fileId: $source->sourceId, options: $options);
		}
	}//end indexArchive()

	/**
	 * What the archive-indexed log line says about the archive: its file, its
	 * extraction status, and how many members were read and left unread.
	 *
	 * @param ExtractionSource  $source     The archive file.
	 * @param ArchiveExtraction $extraction What was read from it.
	 *
	 * @return array<string, mixed> The log context, without the chunk count.
	 */
	private static function archiveLogContext(ExtractionSource $source, ArchiveExtraction $extraction): array {
		return [
			'file' => __FILE__, 'line' => __LINE__, 'fileId' => $source->sourceId, 'status' => $extraction->status(),
			'members' => count($extraction->texts()), 'unread' => count($extraction->unread()),
		];
	}//end archiveLogContext()

	/**
	 * Open the archive when its type is opened; otherwise an empty, unsupported extraction that reports it.
	 *
	 * @param ExtractionSource $source The archive file.
	 *
	 * @return ArchiveExtraction The members read, and the report.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 */
	private function archiveExtraction(ExtractionSource $source): ArchiveExtraction {
		$ncFile = $source->sourceMeta;
		$mimeType = (string)($ncFile['mimetype'] ?? '');
		if ($this->readers->archives?->opens(mimeType: $mimeType) !== true) {
			return new ArchiveExtraction(archiveType: $mimeType, supported: false);
		}

		$file = $this->resolveFileNode(fileId: $source->sourceId, owner: $this->homeStorageOwner(storageId: $ncFile['storage_id'] ?? null));
		return $this->readers->archives->extractFile(file: $file);
	}//end archiveExtraction()

	/**
	 * Chunk each readable member on its own, numbered across the archive, with
	 * `positionReference.member` set to the member path.
	 *
	 * @param ExtractionSource  $source     The archive file.
	 * @param ArchiveExtraction $extraction The members read.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} The chunks, and each member's text.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private function archiveMemberChunks(ExtractionSource $source, ArchiveExtraction $extraction): array {
		$chunks = [];
		$texts = [];
		foreach ($extraction->texts() as $member) {
			if ($this->sanitizeText(text: $member['text']) === '') {
				continue;
			}

			$memberPayload = $this->payloadFromText(source: $source, rawText: $member['text']);
			$texts[] = $memberPayload['text'];
			array_push($chunks, ...$this->memberChunks(payload: $memberPayload, placement: ['path' => $member['path'], 'offset' => count($chunks)]));
		}

		return [$chunks, $texts];
	}//end archiveMemberChunks()

	/**
	 * One archive member's chunks, numbered on from the chunks before it and
	 * each naming the member it came from.
	 *
	 * @param array<string, mixed>                $payload   The member's text payload.
	 * @param array{path: string, offset: int} $placement The member's path in the archive and the index of its first chunk.
	 *
	 * @return array<int, array<string, mixed>> The member's chunks.
	 */
	private function memberChunks(array $payload, array $placement): array {
		$chunks = [];
		foreach ($this->textToChunks(payload: $payload, options: self::ARCHIVE_CHUNKING) as $chunk) {
			$chunk['chunk_index'] = ($placement['offset'] + count($chunks));
			$chunk['position_reference']['member'] = $placement['path'];
			$chunks[] = $chunk;
		}

		return $chunks;
	}//end memberChunks()

	/**
	 * The payload of an archive: its members' text joined, or an empty text
	 * when no member could be read, so the metadata chunk still records it.
	 *
	 * @param ExtractionSource $source The archive file.
	 * @param string           $text   The members' text joined.
	 *
	 * @return array<string, mixed>
	 */
	private function archivePayload(ExtractionSource $source, string $text): array {
		if ($text !== '') {
			return $this->payloadFromText(source: $source, rawText: $text);
		}

		return self::emptyArchivePayload(source: $source);
	}//end archivePayload()

	/**
	 * The payload of an archive none of whose members could be read.
	 *
	 * @param ExtractionSource $source The archive file.
	 *
	 * @return array<string, mixed>
	 */
	private static function emptyArchivePayload(ExtractionSource $source): array {
		$sourceMeta = $source->sourceMeta;
		return [
			'source_type' => $source->sourceType, 'source_id' => $source->sourceId, 'text' => '', 'length' => 0,
			'checksum' => hash('sha256', ''), 'method' => $source->method, 'owner' => $sourceMeta['owner'] ?? null,
			'organisation' => $sourceMeta['organisation'] ?? null, 'language' => null, 'language_level' => null,
			'language_confidence' => null, 'detection_method' => null,
			'metadata' => [
				'file_path' => $sourceMeta['path'] ?? null, 'file_name' => $sourceMeta['name'] ?? null,
				'mime_type' => $sourceMeta['mimetype'] ?? null, 'file_size' => $sourceMeta['size'] ?? null,
			],
		];
	}//end emptyArchivePayload()

	/**
	 * Run entity recognition over a file's stored chunks when it is enabled, then update the
	 * file's risk level. A failure is logged, not thrown.
	 *
	 * @param int                   $fileId  The file id.
	 * @param FileExtractionOptions $options The entity types to detect (null for all) and the redaction policy
	 *                                       context, passed to recognition as `policyContext`.
	 *
	 * @return bool False when entity recognition is disabled.
	 */
	private function extractFileEntities(int $fileId, FileExtractionOptions $options): bool {
		// Extract entities from chunks.
		try {
			return $this->recogniseWhenEnabled(
				fileId: $fileId,
				request: new FileExtractionOptions(entityTypes: $options->entityTypes, policyContext: $options->policyContext)
			);
		} catch (Exception $e) {
			$this->analysis->logger->error(
				message: '[TextExtractionService] Entity extraction failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
			);
		}//end try

		return true;
	}//end extractFileEntities()

	/**
	 * Run entity recognition over a file's stored chunks when the file settings enable it.
	 *
	 * @param int                   $fileId  The file id.
	 * @param FileExtractionOptions $request The entity types to detect and the policy context.
	 *
	 * @return bool False when entity recognition is disabled.
	 */
	private function recogniseWhenEnabled(int $fileId, FileExtractionOptions $request): bool {
		$fileSettings = $this->analysis->settingsService->getFileSettingsOnly();
		if ($this->entityRecognitionEnabled(fileSettings: $fileSettings, fileId: $fileId) === false) {
			return false;
		}

		$entityOptions = $this->recognitionOptions(fileSettings: $fileSettings, request: $request);
		$this->recogniseFileEntities(fileId: $fileId, entityOptions: $entityOptions);
		return true;
	}//end recogniseWhenEnabled()

	/**
	 * The options entity recognition runs a file's chunks with.
	 *
	 * @param array<string, mixed>  $fileSettings The file settings.
	 * @param FileExtractionOptions $request      The entity types to detect and the policy context.
	 *
	 * @return array<string, mixed>
	 */
	private function recognitionOptions(array $fileSettings, FileExtractionOptions $request): array {
		// No confidence_threshold: the handler reads the organisation's setting at request time.
		$entityOptions = ['method' => $fileSettings['entityRecognitionMethod'] ?? 'hybrid'];
		if ($request->entityTypes !== null) {
			$entityOptions['entity_types'] = array_values($request->entityTypes);
		}

		// The policy context reaches recognition, where `requestRef` scopes request rules (REQ-RPD-002).
		if ($request->policyContext !== []) {
			$entityOptions['policyContext'] = $request->policyContext;
		}

		return $entityOptions;
	}//end recognitionOptions()

	/**
	 * Whether the file settings enable entity recognition; logs the skip when they do not.
	 *
	 * @param array<string, mixed> $fileSettings The file settings.
	 * @param int                  $fileId       The file id.
	 *
	 * @return bool
	 */
	private function entityRecognitionEnabled(array $fileSettings, int $fileId): bool {
		if (($fileSettings['entityRecognitionEnabled'] ?? false) !== false) {
			return true;
		}

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Entity recognition disabled, skipping',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId]
		);
		return false;
	}//end entityRecognitionEnabled()

	/**
	 * Run entity recognition over a file's stored chunks, then update its risk level.
	 *
	 * @param int                  $fileId        The file id.
	 * @param array<string, mixed> $entityOptions The recognition method, entity types and policy context.
	 *
	 * @return void
	 *
	 * @throws Exception When recognition fails.
	 */
	private function recogniseFileEntities(int $fileId, array $entityOptions): void {
		$entityResult = $this->analysis->entityHandler->processSourceChunks(
			sourceType: 'file',
			sourceId: $fileId,
			options: $entityOptions
		);

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Entity extraction complete',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'entities_found' => $entityResult['entities_found'],
				'relations_created' => $entityResult['relations_created'],
			]
		);

		// Compute and persist risk level based on detected entities.
		$this->updateFileRiskLevel(fileId: $fileId);
	}//end recogniseFileEntities()

	/**
	 * Compute and store a file's risk level from its detected entities; a failure is logged as a warning.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 */
	private function updateFileRiskLevel(int $fileId): void {
		try {
			$riskLevel = $this->analysis->riskLevelService->updateRiskLevel(fileId: $fileId);
			// Info: a risk level changing is a compliance-relevant state
			// change on the document, not a step in extracting it.
			$this->analysis->logger->info(
				'[TextExtractionService] Risk level updated',
				['fileId' => $fileId, 'riskLevel' => $riskLevel]
			);
		} catch (Exception $e) {
			$this->analysis->logger->warning(
				'[TextExtractionService] Failed to update risk level',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);
		}
	}//end updateFileRiskLevel()

	/**
	 * The text extracted from a file, read back from its stored chunks.
	 *
	 * Extraction keeps no copy of the whole text, only the chunks, so the text
	 * is stitched back together here. Chunks overlap by design, and the
	 * recursive chunker's offsets do not count the separators it drops, so
	 * the overlap is removed by content rather than by offset: each chunk
	 * contributes what follows the longest stretch its start shares with the
	 * end of the text so far. Whitespace a chunk was trimmed of at a boundary
	 * comes back as a single newline. The metadata chunk is not text and is
	 * left out.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return string|null The extracted text, or null when the file has no text chunks.
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md
	 */
	public function getExtractedText(int $fileId): ?string {
		$read = $this->readExtractedText(fileId: $fileId);
		if ($read === null) {
			return null;
		}

		return $read['text'];
	}//end getExtractedText()

	/**
	 * The text extracted from a file, with how many chunks it came from and when.
	 *
	 * The text is assembled exactly as {@see self::getExtractedText()} does.
	 * `chunkCount` counts the content chunks (the metadata chunk is not text),
	 * and `extractedAt` is the latest time one of them was written, as an
	 * ISO 8601 string, or null when no chunk carries a time.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return array{text: string, chunkCount: int, extractedAt: string|null}|null Null when the file has no text chunks.
	 *
	 * @spec openspec/changes/archive/2026-11-29-search-file-text-and-vector-facade/tasks.md#task-1.1
	 */
	public function readExtractedText(int $fileId): ?array {
		$chunks = $this->contentChunksOf(fileId: $fileId);
		if ($chunks === []) {
			return null;
		}

		$text   = null;
		$latest = null;
		foreach ($chunks as $chunk) {
			$text   = $this->joinChunk(text: $text, content: (string)$chunk->getTextContent());
			$latest = self::later(a: $latest, b: $this->writtenAt(chunk: $chunk));
		}

		return ['text' => $text, 'chunkCount' => count($chunks), 'extractedAt' => $latest?->format(DATE_ATOM)];
	}//end readExtractedText()

	/**
	 * A file's content chunks (its metadata chunk is not text), in stored order.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return array<int, Chunk>
	 */
	private function contentChunksOf(int $fileId): array {
		$chunks = [];
		foreach ($this->chunkMapper->findBySource(sourceType: 'file', sourceId: $fileId) as $chunk) {
			if ($this->isContentChunk(chunk: $chunk) === true) {
				$chunks[] = $chunk;
			}
		}

		return $chunks;
	}//end contentChunksOf()

	/**
	 * The later of two optional moments; null only when both are null.
	 *
	 * @param DateTimeInterface|null $a One moment.
	 * @param DateTimeInterface|null $b The other moment.
	 *
	 * @return DateTimeInterface|null The later one.
	 */
	private static function later(?DateTimeInterface $a, ?DateTimeInterface $b): ?DateTimeInterface {
		$moments = array_filter([$a, $b]);
		if ($moments === []) {
			return null;
		}

		// On an equal instant max() keeps the first argument, so $a wins a tie.
		return max($moments);
	}//end later()

	/**
	 * When a chunk was last written: its update time, else its creation time.
	 *
	 * @param Chunk $chunk The chunk.
	 *
	 * @return \DateTimeInterface|null Null when the chunk carries neither.
	 */
	private function writtenAt(Chunk $chunk): ?\DateTimeInterface {
		$updated = $chunk->getUpdatedAt();
		if ($updated instanceof \DateTimeInterface) {
			return $updated;
		}

		$created = $chunk->getCreatedAt();
		if ($created instanceof \DateTimeInterface) {
			return $created;
		}

		return null;
	}//end writtenAt()

	/**
	 * Whether a stored chunk holds file content, not metadata.
	 *
	 * @param Chunk $chunk The chunk.
	 *
	 * @return bool True for a content chunk.
	 */
	private function isContentChunk(Chunk $chunk): bool {
		$position = ($chunk->getPositionReference() ?? []);

		return ($chunk->getChunkIndex() >= 0 && ($position['type'] ?? null) !== 'metadata');
	}//end isContentChunk()

	/**
	 * Add a chunk's content to the text so far, without repeating the overlap they share.
	 *
	 * @param string|null $text    The text so far.
	 * @param string      $content The chunk's content.
	 *
	 * @return string The joined text.
	 */
	private function joinChunk(?string $text, string $content): string {
		if ($text === null) {
			return $content;
		}

		$shared = $this->sharedOverlapLength(before: $text, after: $content);
		if ($shared === 0) {
			return $text . "\n" . $content;
		}

		return $text . substr($content, $shared);
	}//end joinChunk()

	/**
	 * How many leading bytes of the next chunk repeat the end of the text so far.
	 *
	 * A match shorter than {@see self::MIN_OVERLAP_MATCH} is treated as no
	 * overlap: a handful of shared characters is a coincidence, and dropping
	 * them would cut real text.
	 *
	 * @param string $before The text so far.
	 * @param string $after  The next chunk.
	 *
	 * @return int The overlap length in bytes, 0 when there is none.
	 */
	private function sharedOverlapLength(string $before, string $after): int {
		$longest = min(strlen($before), strlen($after));
		for ($length = $longest; $length >= self::MIN_OVERLAP_MATCH; $length--) {
			if (substr($before, -$length) === substr($after, 0, $length)) {
				return $length;
			}
		}

		return 0;
	}//end sharedOverlapLength()

	/**
	 * Extract a file's text again, chunk it and detect entities, even when its chunks are up to date.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return void
	 *
	 * @throws NotFoundException If the file does not exist.
	 * @throws Exception If the extraction fails.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	#[\Override]
	public function reextractFile(int $fileId): void {
		$this->extractFile(fileId: $fileId, options: new FileExtractionOptions(forceReExtract: true));
	}//end reextractFile()

	/**
	 * Extract text from an object by object ID
	 *
	 * This method:
	 * 1. Looks up object in the database
	 * 2. Checks if re-extraction is needed (object modified since last extraction)
	 * 3. Performs extraction if needed using ObjectHandler
	 *
	 * @param int|string $objectId Object ID, or object UUID (unique across magic tables)
	 * @param bool $forceReExtract Force re-extraction even if object hasn't changed
	 *
	 * @return void
	 *
	 * @throws Exception If extraction fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Boolean flag needed for force re-extraction behavior
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function extractObject(int|string $objectId, bool $forceReExtract = false): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Starting object extraction',
			context: ['file' => __FILE__, 'line' => __LINE__, 'objectId' => $objectId]
		);

		$object = $this->findObjectToExtract(identifier: $objectId);
		if ($object === null) {
			return;
		}

		$this->extractFound(target: new ExtractionTarget(object: $object, requested: $objectId), forceReExtract: $forceReExtract);
	}//end extractObject()

	/**
	 * Extract the found object's text and index it; nothing when it is gone or up to date.
	 *
	 * The object is read once and handed on, so the text and the stamp are
	 * that object's own, not a second lookup of its numeric id.
	 *
	 * @param ExtractionTarget $target         The object found, with the id its text is indexed under.
	 * @param bool             $forceReExtract Force re-extraction even if object hasn't changed
	 *
	 * @return void
	 *
	 * @throws Exception If extraction fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller's force flag, passed on unchanged.
	 */
	private function extractFound(ExtractionTarget $target, bool $forceReExtract): void {
		$stamp = $this->dueObjectStamp(target: $target, forceReExtract: $forceReExtract);
		if ($stamp === null) {
			return;
		}

		$objectId      = $target->objectId();
		$extractedData = $this->newObjectHandler()->extractFromObject(object: $target->object, sourceId: $objectId);
		$payload       = $this->objectPayload(objectId: $objectId, extractedData: $extractedData);
		$this->indexObjectPayload(text: new SourceText(payload: $payload, sourceTimestamp: $stamp->timestamp));
	}//end extractFound()

	/**
	 * The object's stamp when it is due for extraction; null when it is up to date.
	 *
	 * @param ExtractionTarget $target         The object, with the id its text is indexed under.
	 * @param bool             $forceReExtract Whether re-extraction is forced.
	 *
	 * @return SourceStamp|null
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller's force flag, passed on unchanged.
	 */
	private function dueObjectStamp(ExtractionTarget $target, bool $forceReExtract): ?SourceStamp {
		$sourceTimestamp = $target->object->getUpdated()?->getTimestamp() ?? time();
		$stamp           = new SourceStamp(sourceType: 'object', sourceId: $target->objectId(), timestamp: $sourceTimestamp);
		// A forced re-extraction ignores the stored chunks, so they are not read.
		if ($forceReExtract === false && $this->isObjectUpToDate(target: $target, stamp: $stamp) === true) {
			return null;
		}

		return $stamp;
	}//end dueObjectStamp()

	/**
	 * Whether the object's chunks are up to date, so extraction is skipped.
	 *
	 * @param ExtractionTarget $target The object to extract.
	 * @param SourceStamp      $stamp  The object and the time it was last updated.
	 *
	 * @return bool True when the object is skipped.
	 */
	private function isObjectUpToDate(ExtractionTarget $target, SourceStamp $stamp): bool {
		if ($this->objectChunksCurrent(target: $target, timestamp: $stamp->timestamp) === false) {
			return false;
		}

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Object already processed and up-to-date',
			context: ['file' => __FILE__, 'line' => __LINE__, 'objectId' => $stamp->sourceId]
		);
		return true;
	}//end isObjectUpToDate()

	/**
	 * Whether an object's chunks are at least as new as the object, read by its uuid.
	 *
	 * An object without a uuid falls back to its numeric id, which is all it has.
	 *
	 * @param ExtractionTarget $target    The object to extract.
	 * @param int              $timestamp The object's modification timestamp.
	 *
	 * @return bool True when its newest chunk is not older than the object.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private function objectChunksCurrent(ExtractionTarget $target, int $timestamp): bool {
		$objectUuid = (string) ($target->object->getUuid() ?? '');
		if ($objectUuid === '') {
			$latest = $this->chunkMapper->getLatestUpdatedTimestamp(sourceType: 'object', sourceId: $target->objectId());
			return $latest !== null && $latest >= $timestamp;
		}

		$latest = $this->chunkMapper->objectChunks()->latestUpdate(objectUuid: $objectUuid);
		return $latest !== null && $latest >= $timestamp;
	}//end objectChunksCurrent()

	/**
	 * Load the object to extract, or null when it was deleted after the job was queued.
	 *
	 * @param int|string $identifier Object ID or UUID.
	 *
	 * @return ObjectEntity|null The object, or null when it no longer exists.
	 */
	private function findObjectToExtract(int|string $identifier): ?ObjectEntity {
		try {
			return $this->sources->objects->objectEntityMapper->find($identifier);
		} catch (DoesNotExistException $e) {
			// Info, deliberately: this explains why queued work did NOT happen
			// — the object was deleted between queueing and extraction. Silence
			// there looks like the job never ran. TextExtractionServiceDeepTest
			// asserts the level, so the intent is recorded rather than assumed.
			$this->analysis->logger->info(
				message: '[TextExtractionService] Object no longer exists, skipping extraction',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectId' => $identifier]
			);
			return null;
		}
	}//end findObjectToExtract()

	/**
	 * A text handler for objects, over this service's mappers.
	 *
	 * @return ObjectHandler The handler.
	 */
	private function newObjectHandler(): ObjectHandler {
		return new ObjectHandler(
			objects: $this->sources->objects,
			chunkMapper: $this->chunkMapper,
			logger: $this->analysis->logger
		);
	}//end newObjectHandler()

	/**
	 * Build the chunk payload for an object's extracted text: sanitized, with language metadata.
	 *
	 * @param int   $objectId      Object ID.
	 * @param array $extractedData ObjectHandler's extraction result.
	 *
	 * @return array The payload.
	 *
	 * @throws Exception If the sanitized text is empty.
	 */
	private function objectPayload(int $objectId, array $extractedData): array {
		$cleanText = $this->sanitizeText(text: $extractedData['text']);
		if ($cleanText === '') {
			throw new Exception('Text extraction resulted in an empty payload for object.');
		}

		$languageSignals = $this->detectLanguageSignals(text: $cleanText);

		return [
			'source_type' => 'object', 'source_id' => $objectId, 'text' => $cleanText, 'length' => strlen($cleanText),
			'checksum' => hash('sha256', $cleanText), 'method' => 'object_extraction', 'owner' => $extractedData['owner'] ?? null,
			'organisation' => $extractedData['organisation'] ?? null, 'language' => $languageSignals['language'],
			'language_level' => $languageSignals['language_level'], 'language_confidence' => $languageSignals['language_confidence'],
			'detection_method' => $languageSignals['detection_method'], 'metadata' => $extractedData['metadata'] ?? [],
		];
	}//end objectPayload()

	/**
	 * Chunk and store an object's payload, then run entity recognition over the chunks.
	 *
	 * @param SourceText $text The object's text payload and modification time.
	 *
	 * @return void
	 */
	private function indexObjectPayload(SourceText $text): void {
		$objectId = $text->payload['source_id'];
		$chunks = $this->textToChunks(
			payload: $text->payload,
			options: ['source_type' => $text->payload['source_type'], 'source_id' => $objectId]
		);

		$this->persistChunksForSource(text: $text, chunks: $chunks);

		$this->extractObjectEntities(objectId: $objectId, objectUuid: $text->chunkSource()->objectUuid());

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Object extraction completed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'objectId' => $objectId, 'chunkCount' => count($chunks) + 1]
		);
	}//end indexObjectPayload()

	/**
	 * Run entity recognition over an object's stored chunks; a failure is logged, not thrown.
	 *
	 * The chunks are read by the object's uuid when the payload names one, since its numeric id may name another
	 * table's object too.
	 *
	 * @param int         $objectId   Object ID.
	 * @param string|null $objectUuid The object's uuid, or null when the payload names none.
	 *
	 * @return void
	 */
	private function extractObjectEntities(int $objectId, ?string $objectUuid): void {
		try {
			$entityResult = $this->analysis->entityHandler->extractEntities(
				request: new EntityExtractionRequest(sourceType: 'object', sourceId: $objectId, options: ['method' => 'hybrid'], objectUuid: $objectUuid)
			);
			$this->logObjectEntities(objectId: $objectId, entityResult: $entityResult);
		} catch (Exception $e) {
			$this->analysis->logger->error(
				message: '[TextExtractionService] Entity extraction failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectId' => $objectId, 'error' => $e->getMessage()]
			);
		}
	}//end extractObjectEntities()

	/**
	 * Log what entity recognition found in an object's chunks.
	 *
	 * @param int                  $objectId     Object ID.
	 * @param array<string, mixed> $entityResult The recognition result.
	 *
	 * @return void
	 */
	private function logObjectEntities(int $objectId, array $entityResult): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Entity extraction complete',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'objectId' => $objectId, 'entities_found' => $entityResult['entities_found'],
				'relations_created' => $entityResult['relations_created'],
			]
		);
	}//end logObjectEntities()

	/**
	 * Determine whether the latest chunks already reflect the current source state.
	 *
	 * True when the newest chunk stored for the source is not older than the
	 * source, and the caller did not force a re-extraction.
	 *
	 * @param SourceStamp $stamp          The source and the time it last changed.
	 * @param bool        $forceReExtract Force flag coming from the caller.
	 *
	 * @return bool
	 */
	private function isSourceUpToDate(SourceStamp $stamp, bool $forceReExtract): bool {
		if ($forceReExtract === true) {
			// Caller explicitly asked to ignore cached data.
			return false;
		}

		// Look at the newest chunk timestamp for this source.
		$latestChunkTimestamp = $this->chunkMapper->getLatestUpdatedTimestamp(sourceType: $stamp->sourceType, sourceId: $stamp->sourceId);
		if ($latestChunkTimestamp === null) {
			return false;
		}

		return $latestChunkTimestamp >= $stamp->timestamp;
	}//end isSourceUpToDate()

	/**
	 * Extract and sanitize text for a given source.
	 *
	 * @param ExtractionSource $source Source type, id, raw metadata and extraction method.
	 *
	 * @return array{
	 *     source_type: string,
	 *     source_id: int,
	 *     text: string,
	 *     length: int,
	 *     checksum: string,
	 *     method: string,
	 *     owner: string|null,
	 *     organisation: string|null,
	 *     language: string|null,
	 *     language_level: string|null,
	 *     language_confidence: float|null,
	 *     detection_method: string|null,
	 *     metadata: array<string, mixed>
	 * }
	 *
	 * @throws Exception When the text cannot be extracted.
	 */
	private function extractSourceText(ExtractionSource $source): array {
		$rawText = $this->performTextExtraction(fileId: $source->sourceId, ncFile: $source->sourceMeta);
		if ($rawText === null) {
			throw new Exception('Text extraction returned no result for source.');
		}

		return $this->payloadFromText(source: $source, rawText: $rawText);
	}//end extractSourceText()

	/**
	 * Build the source payload from text, however it was obtained
	 *
	 * @param ExtractionSource $source  Source type, id, metadata (file row) and how the text was obtained.
	 * @param string           $rawText The text, before sanitising.
	 *
	 * @return array The payload.
	 *
	 * @throws Exception When the sanitised text is empty.
	 */
	private function payloadFromText(ExtractionSource $source, string $rawText): array {
		$cleanText = $this->requireSanitizedText(rawText: $rawText);

		return [
			'source_type' => $source->sourceType,
			'source_id' => $source->sourceId,
			...self::textFields(cleanText: $cleanText),
			'method' => $source->method,
			'owner' => $source->sourceMeta['owner'] ?? null,
			'organisation' => $source->sourceMeta['organisation'] ?? null,
			...$this->languageFields(text: $cleanText),
			'metadata' => self::fileMetadata(sourceMeta: $source->sourceMeta),
		];
	}//end payloadFromText()

	/**
	 * The sanitised text; an empty one is refused.
	 *
	 * @param string $rawText The text, before sanitising.
	 *
	 * @return string
	 *
	 * @throws Exception When the sanitised text is empty.
	 */
	private function requireSanitizedText(string $rawText): string {
		$cleanText = $this->sanitizeText(text: $rawText);
		if ($cleanText === '') {
			throw new Exception('Text extraction resulted in an empty payload.');
		}

		return $cleanText;
	}//end requireSanitizedText()

	/**
	 * The text, its length and its checksum, as payload fields.
	 *
	 * @param string $cleanText The sanitised text.
	 *
	 * @return array{text: string, length: int, checksum: string}
	 */
	private static function textFields(string $cleanText): array {
		return [
			'text' => $cleanText,
			'length' => strlen($cleanText),
			// Stable checksum to detect text mutations.
			'checksum' => hash('sha256', $cleanText),
		];
	}//end textFields()

	/**
	 * The file metadata a payload carries: path, name, mime type and size.
	 *
	 * @param array<string, mixed> $sourceMeta The file row.
	 *
	 * @return array{file_path: mixed, file_name: mixed, mime_type: mixed, file_size: mixed}
	 */
	private static function fileMetadata(array $sourceMeta): array {
		return [
			'file_path' => $sourceMeta['path'] ?? null, 'file_name' => $sourceMeta['name'] ?? null,
			'mime_type' => $sourceMeta['mimetype'] ?? null, 'file_size' => $sourceMeta['size'] ?? null,
		];
	}//end fileMetadata()

	/**
	 * Lightweight language metadata of a text, to enrich chunk storage.
	 *
	 * @param string $text The sanitised text.
	 *
	 * @return array{language: mixed, language_level: mixed, language_confidence: mixed, detection_method: mixed}
	 */
	private function languageFields(string $text): array {
		$languageSignals = $this->detectLanguageSignals(text: $text);

		return [
			'language' => $languageSignals['language'],
			'language_level' => $languageSignals['language_level'],
			'language_confidence' => $languageSignals['language_confidence'],
			'detection_method' => $languageSignals['detection_method'],
		];
	}//end languageFields()

	/**
	 * Lightweight placeholder for language detection.
	 *
	 * @param string $text Input text.
	 *
	 * @return array Language detection result with confidence.
	 */
	private function detectLanguageSignals(string $text): array {
		$language = null;
		$confidence = null;

		// Extremely naive heuristic as a placeholder until dedicated detection is plugged in.
		if (preg_match('/\b(de|het|een)\b/i', $text) === 1) {
			$language = 'nl';
			$confidence = 0.35;
		} elseif (preg_match('/\b(the|and|of)\b/i', $text) === 1) {
			$language = 'en';
			$confidence = 0.35;
		}

		return [
			'language' => $language, 'language_level' => null, 'language_confidence' => $confidence,
			'detection_method' => $this->getDetectionMethod(language: $language),
		];
	}//end detectLanguageSignals()

	/**
	 * Convert a text payload into chunk DTOs ready for persistence.
	 *
	 * @param array<string, mixed> $payload Sanitized payload coming from extractSourceText().
	 * @param array<string, mixed> $options Chunking options.
	 *
	 * @return (array|int|mixed|null)[][]
	 *
	 * @psalm-return list<array{
	 *     checksum: mixed|null,
	 *     chunk_index: int<0, max>,
	 *     detection_method: mixed|null,
	 *     end_offset: int<0, max>|mixed,
	 *     language: mixed|null,
	 *     language_confidence: mixed|null,
	 *     language_level: mixed|null,
	 *     overlap_size: int,
	 *     position_reference: array{end?: 0|mixed, path?: mixed|null, start?: 0|mixed, type: 'property-path'|'text-range'},
	 *     start_offset: 0|mixed,
	 *     text_content: mixed
	 * }>
	 */
	private function textToChunks(array $payload, array $options = []): array {
		$chunkOptions = $this->chunkingOptions(options: $options);
		$rawChunks = $this->chunker->chunkDocument(text: $payload['text'], options: $chunkOptions);

		$mappedChunks = [];
		$recordPayload = array_merge($payload, ['overlap_size' => $chunkOptions['chunk_overlap']]);

		foreach (array_values($rawChunks) as $index => $chunk) {
			$mappedChunks[] = ['chunk_index' => $index] + $this->chunkRecord(chunk: $chunk, payload: $recordPayload);
		}

		return $mappedChunks;
	}//end textToChunks()

	/**
	 * The chunking options with their defaults filled in.
	 *
	 * @param array<string, mixed> $options The caller's chunking options.
	 *
	 * @return array{chunk_size: int, chunk_overlap: int, strategy: string} The options chunkDocument() reads.
	 */
	private function chunkingOptions(array $options): array {
		return [
			'chunk_size' => (int)($options['chunk_size'] ?? self::DEFAULT_CHUNK_SIZE),
			'chunk_overlap' => (int)($options['chunk_overlap'] ?? self::DEFAULT_CHUNK_OVERLAP),
			'strategy' => (string)($options['strategy'] ?? self::RECURSIVE_CHARACTER),
		];
	}//end chunkingOptions()

	/**
	 * Translate one chunk's metadata to a persistence-friendly structure (without its index).
	 *
	 * @param array $chunk   The chunk: text and optional start and end offsets.
	 * @param array $payload The extraction payload, with the run's overlap_size.
	 *
	 * @return array The chunk record, in textToChunks()' key order after chunk_index.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function chunkRecord(array $chunk, array $payload): array {
		return [
			'text_content' => $chunk['text'], 'start_offset' => $chunk['start_offset'] ?? 0,
			'end_offset' => $chunk['end_offset'] ?? strlen($chunk['text']), 'language' => $payload['language'] ?? null,
			'language_level' => $payload['language_level'] ?? null, 'language_confidence' => $payload['language_confidence'] ?? null,
			'detection_method' => $payload['detection_method'] ?? null, 'overlap_size' => $payload['overlap_size'],
			'position_reference' => $this->buildPositionReference(sourceType: $payload['source_type'], chunk: $chunk),
			'checksum' => $payload['checksum'] ?? null,
		];
	}//end chunkRecord()

	/**
	 * Build a structured position reference for traceability.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param array<string,mixed> $chunk Chunk metadata from chunkDocument.
	 *
	 * @phpstan-param non-empty-string $sourceType
	 *
	 * @psalm-param non-empty-string $sourceType
	 *
	 * @return (int|mixed|null|string)[]
	 *
	 * @psalm-return array{type: 'property-path'|'text-range', start?: 0|mixed, end?: 0|mixed, path?: mixed|null}
	 */
	private function buildPositionReference(string $sourceType, array $chunk): array {
		if ($sourceType === 'object') {
			return ['type' => 'property-path', 'path' => $chunk['property_path'] ?? null];
		}

		return ['type' => 'text-range', 'start' => $chunk['start_offset'] ?? 0, 'end' => $chunk['end_offset'] ?? 0];
	}//end buildPositionReference()

	/**
	 * Persist textual chunks for a source.
	 *
	 * @param SourceText                     $text   The source's text payload (also the metadata chunk's) and timestamp.
	 * @param array<int,array<string,mixed>> $chunks Chunk payloads.
	 *
	 * @return void
	 */
	private function persistChunksForSource(SourceText $text, array $chunks): void {
		$source = $text->chunkSource();
		$this->sources->storage->db->beginTransaction();

		try {
			$this->replaceChunksOf(text: $text, chunks: $chunks);
			$this->sources->storage->db->commit();
		} catch (Throwable $throwable) {
			$this->sources->storage->db->rollBack();
			throw $throwable;
		}//end try

		$this->forgetSignatureOf(source: $source);
	}//end persistChunksForSource()

	/**
	 * Replace a source's chunks, inside the caller's transaction.
	 *
	 * All existing chunks are removed to avoid stale data. Their entity relations
	 * follow the replacements (ChunkRelationCarryOver), so a re-extract neither
	 * strands them nor adds a second set.
	 *
	 * @param SourceText                     $text   The source's text payload, for the metadata chunk; names the source.
	 * @param array<int,array<string,mixed>> $chunks Chunk payloads.
	 *
	 * @return void
	 */
	private function replaceChunksOf(SourceText $text, array $chunks): void {
		$source   = $text->chunkSource();
		$previous = $this->takeChunksOf(source: $source);

		$current   = $this->insertChunks(source: $source, chunks: $chunks);
		$current[] = $this->persistMetadataChunk(source: $source, payload: $text->payload);

		(new ChunkRelationCarryOver(db: $this->sources->storage->db))->carry(previous: $previous, current: $current);
	}//end replaceChunksOf()

	/**
	 * Delete a source's chunks, returning them.
	 *
	 * @param ChunkSource $source The source.
	 *
	 * @return array<int, Chunk> The chunks that were stored.
	 */
	private function takeChunksOf(ChunkSource $source): array {
		$objectUuid = $source->objectUuid();
		if ($objectUuid !== null) {
			// An object's chunks are replaced by its uuid: its numeric id may name another table's object too.
			$byObject = $this->chunkMapper->objectChunks();
			$previous = $byObject->find(objectUuid: $objectUuid);
			$byObject->delete(objectUuid: $objectUuid);
			return $previous;
		}

		$previous = $this->chunkMapper->findBySource(sourceType: $source->sourceType, sourceId: $source->sourceId);
		$this->chunkMapper->deleteBySource(sourceType: $source->sourceType, sourceId: $source->sourceId);
		return $previous;
	}//end takeChunksOf()

	/**
	 * Forget a file's text signature: it belongs to the text just replaced, so it goes with the chunks.
	 *
	 * @param ChunkSource $source The source.
	 *
	 * @return void
	 */
	private function forgetSignatureOf(ChunkSource $source): void {
		if ($source->sourceType === 'file') {
			$this->sources->storage->signatures?->forget(fileId: $source->sourceId);
		}
	}//end forgetSignatureOf()

	/**
	 * Insert a source's text chunks.
	 *
	 * @param ChunkSource                    $source The source the chunks belong to.
	 * @param array<int,array<string,mixed>> $chunks Chunk payloads.
	 *
	 * @return array<int, Chunk> The inserted chunks, in order.
	 */
	private function insertChunks(ChunkSource $source, array $chunks): array {
		$inserted = [];
		foreach ($chunks as $chunkData) {
			$chunkEntity = $this->hydrateChunkEntity(source: $source, chunkData: $chunkData);
			$this->chunkMapper->insert($chunkEntity);
			$inserted[] = $chunkEntity;
		}

		return $inserted;
	}//end insertChunks()

	/**
	 * Create a Chunk entity from an array payload.
	 *
	 * @param ChunkSource $source The source the chunk belongs to.
	 * @param array<string,mixed> $chunkData Chunk payload.
	 *
	 * @return Chunk
	 */
	private function hydrateChunkEntity(ChunkSource $source, array $chunkData): Chunk {
		$chunk = new Chunk();
		$chunk->setUuid(Uuid::v4()->toRfc4122());
		self::applyChunkSource(chunk: $chunk, source: $source);
		self::applyChunkPosition(chunk: $chunk, chunkData: $chunkData);
		self::applyChunkAnalysis(chunk: $chunk, chunkData: $chunkData);
		$chunk->setOwner($source->owner);
		$chunk->setOrganisation($source->organisation);
		$chunk->setChecksum($chunkData['checksum'] ?? null);

		$createdAt = (new DateTime())->setTimestamp($source->sourceTimestamp);
		$chunk->setCreatedAt($createdAt);
		$chunk->setUpdatedAt(new DateTime());

		return $chunk;
	}//end hydrateChunkEntity()

	/**
	 * Mark a chunk with its source: its type and id, and for an object's chunk the object's uuid.
	 *
	 * @param Chunk       $chunk  The chunk entity.
	 * @param ChunkSource $source The source it belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private static function applyChunkSource(Chunk $chunk, ChunkSource $source): void {
		$chunk->setSourceType($source->sourceType);
		$chunk->setSourceId($source->sourceId);
		$chunk->setSourceUuid($source->objectUuid());
	}//end applyChunkSource()

	/**
	 * Set a new chunk's index, text and where in its source the text sits.
	 *
	 * @param Chunk               $chunk     The chunk being hydrated.
	 * @param array<string,mixed> $chunkData Chunk payload.
	 *
	 * @return void
	 */
	private static function applyChunkPosition(Chunk $chunk, array $chunkData): void {
		$chunk->setChunkIndex((int)($chunkData['chunk_index'] ?? 0));
		$chunk->setTextContent((string)$chunkData['text_content']);
		$chunk->setStartOffset((int)($chunkData['start_offset'] ?? 0));
		$chunk->setEndOffset((int)($chunkData['end_offset'] ?? strlen($chunkData['text_content'])));
		$chunk->setPositionReference($chunkData['position_reference'] ?? null);
	}//end applyChunkPosition()

	/**
	 * Set a new chunk's language signals, its not-yet-indexed state, embedding provider and overlap.
	 *
	 * @param Chunk               $chunk     The chunk being hydrated.
	 * @param array<string,mixed> $chunkData Chunk payload.
	 *
	 * @return void
	 */
	private static function applyChunkAnalysis(Chunk $chunk, array $chunkData): void {
		$chunk->setLanguage($chunkData['language'] ?? null);
		$chunk->setLanguageLevel($chunkData['language_level'] ?? null);
		$chunk->setLanguageConfidence($chunkData['language_confidence'] ?? null);
		$chunk->setDetectionMethod($chunkData['detection_method'] ?? null);
		$chunk->setIndexed(false);
		$chunk->setVectorized(false);
		$chunk->setEmbeddingProvider($chunkData['embedding_provider'] ?? null);
		$chunk->setOverlapSize((int)($chunkData['overlap_size'] ?? 0));
	}//end applyChunkAnalysis()

	/**
	 * Persist the metadata chunk that stores provenance details.
	 *
	 * @param ChunkSource         $source  The source, owned as the payload says.
	 * @param array<string,mixed> $payload Extraction payload.
	 *
	 * @return Chunk The stored metadata chunk.
	 */
	private function persistMetadataChunk(ChunkSource $source, array $payload): Chunk {
		$metadataText = $this->encodeMetadataText(source: $source, payload: $payload);
		$chunkData = [
			'chunk_index' => -1, 'text_content' => $metadataText, 'start_offset' => 0, 'end_offset' => strlen($metadataText), 'language' => null,
			'language_level' => null, 'language_confidence' => null, 'detection_method' => null, 'overlap_size' => 0,
			'position_reference' => $this->metadataPositionReference(payload: $payload), 'checksum' => $payload['checksum'] ?? null,
		];

		$chunkEntity = $this->hydrateChunkEntity(source: $source, chunkData: $chunkData);

		$this->chunkMapper->insert($chunkEntity);

		return $chunkEntity;
	}//end persistMetadataChunk()

	/**
	 * The metadata chunk's text: the summarised payload as pretty JSON, or a marker when it does not encode.
	 *
	 * @param ChunkSource         $source  The source, for the log.
	 * @param array<string,mixed> $payload Extraction payload.
	 *
	 * @return string The chunk text.
	 */
	private function encodeMetadataText(ChunkSource $source, array $payload): string {
		try {
			return json_encode(
				$this->summarizeMetadataPayload(payload: $payload),
				JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
			);
		} catch (JsonException $exception) {
			$this->logMetadataEncodingFailure(source: $source, exception: $exception);
			return 'metadata_encoding_failed';
		}
	}//end encodeMetadataText()

	/**
	 * Log a metadata chunk payload that could not be encoded.
	 *
	 * @param ChunkSource   $source    The source whose metadata chunk failed.
	 * @param JsonException $exception Why encoding failed.
	 *
	 * @return void
	 */
	private function logMetadataEncodingFailure(ChunkSource $source, JsonException $exception): void {
		$this->analysis->logger->warning(
			message: '[TextExtractionService] Failed to encode metadata chunk payload',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'sourceType' => $source->sourceType, 'sourceId' => $source->sourceId,
				'error' => $exception->getMessage(),
			]
		);
	}//end logMetadataEncodingFailure()

	/**
	 * The metadata chunk's position reference, with the OCR words when the provider gave them.
	 *
	 * @param array<string,mixed> $payload Extraction payload.
	 *
	 * @return array<string,mixed> The position reference.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	private function metadataPositionReference(array $payload): array {
		$reference = ['type' => 'metadata'];
		if (isset($payload['ocr_words']) === true) {
			$reference['ocrWords'] = $payload['ocr_words'];
		}

		if (isset($payload['archive']) === true) {
			// What an archive's extraction could not read (REQ-AMS-003).
			$reference['archive'] = $payload['archive'];
		}

		return $reference;
	}//end metadataPositionReference()

	/**
	 * Prepare metadata content for the metadata chunk.
	 *
	 * @param array<string,mixed> $payload Extraction payload.
	 *
	 * @return (array|mixed|null)[]
	 *
	 * @psalm-return array{
	 *     source_type: mixed|null,
	 *     source_id: mixed|null,
	 *     chunk_checksum: mixed|null,
	 *     text_length: mixed|null,
	 *     language: mixed|null,
	 *     language_level: mixed|null,
	 * organisation: mixed|null,
	 *     owner: mixed|null,
	 *     file_metadata: array<never, never>|mixed
	 * }
	 */
	private function summarizeMetadataPayload(array $payload): array {
		$summary = [];
		foreach (self::METADATA_SUMMARY_KEYS as $summaryKey => $payloadKey) {
			$summary[$summaryKey] = ($payload[$payloadKey] ?? null);
		}

		$summary['file_metadata'] = ($payload['metadata'] ?? []);
		$summary += array_intersect_key($payload, array_flip(['extraction_status', 'ceiling_bytes']));
		if (isset($payload['archive']) === true) {
			// Member paths and what could not be read stay findable by metadata.
			$summary['archive'] = $payload['archive'];
		}

		return $summary;
	}//end summarizeMetadataPayload()

	/**
	 * Perform actual text extraction from a file
	 *
	 * This method handles the actual text extraction from files based on their type.
	 * Currently supports simple text-based files. Will be extended to support
	 * PDF, DOCX, and other formats via LLPhant or Dolphin extractors.
	 *
	 * @param int $fileId Nextcloud file ID
	 * @param array $ncFile Nextcloud file metadata
	 *
	 * @return string|null Extracted text content, or null if extraction not possible
	 *
	 * @throws Exception If file cannot be read
	 *
	 */
	private function performTextExtraction(int $fileId, array $ncFile): ?string {
		$mimeType = $ncFile['mimetype'] ?? '';
		$context = ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'mimeType' => $mimeType];
		$this->analysis->logger->debug(message: '[TextExtractionService] Attempting extraction', context: $context + ['filePath' => $ncFile['path'] ?? '']);

		try {
			$text = $this->readFileText(fileId: $fileId, ncFile: $ncFile);
		} catch (Exception $e) {
			$this->analysis->logger->error(message: '[TextExtractionService] Failed to read file', context: $context + ['error' => $e->getMessage()]);
			throw $e;
		}

		if ($text === null) {
			$this->analysis->logger->debug(message: '[TextExtractionService] Unsupported file type', context: $context);
		}

		return $text;
	}//end performTextExtraction()

	/**
	 * Read a file's text, the way its mime type asks.
	 *
	 * The node is resolved with an explicit filesystem context; see resolveFileNode().
	 * Deliberately not $ncFile['owner']: getFile() falls back to the whole storage id
	 * when it is not a user home, so object storage, group folders and external
	 * storages arrive here as "object::user:bob" or "local::/mnt".
	 *
	 * @param int                  $fileId Nextcloud file ID
	 * @param array<string, mixed> $ncFile Nextcloud file metadata
	 *
	 * @return string|null The text, or null for an unsupported type
	 *
	 * @throws Exception If the file cannot be read
	 */
	private function readFileText(int $fileId, array $ncFile): ?string {
		$file = $this->resolveFileNode(fileId: $fileId, owner: $this->homeStorageOwner(storageId: $ncFile['storage_id'] ?? null));
		return $this->textOfType(file: $file, mimeType: $ncFile['mimetype'] ?? '');
	}//end readFileText()

	/**
	 * The text of a file, read the way its mime type asks.
	 *
	 * @param \OCP\Files\File $file     The file.
	 * @param string          $mimeType Its mime type.
	 *
	 * @return string|null The text, or null when the type has no reader or the reader finds none.
	 */
	private function textOfType(\OCP\Files\File $file, string $mimeType): ?string {
		return match (true) {
			$this->isPlainText(mimeType: $mimeType) => $file->getContent(),
			$mimeType === 'application/pdf' => $this->extractPdf(file: $file),
			$this->isWordDocument(mimeType: $mimeType) => $this->extractWord(file: $file),
			$this->isSpreadsheet(mimeType: $mimeType) => $this->extractSpreadsheet(file: $file),
			$mimeType === 'message/rfc822' => $this->extractEml(file: $file),
			default => null,
		};
	}//end textOfType()

	/**
	 * Whether a file of this mime type can be read directly as text.
	 *
	 * @param string $mimeType The mime type.
	 *
	 * @return bool True for a text-based type.
	 */
	private function isPlainText(string $mimeType): bool {
		$textTypes = ['application/json', 'application/xml', 'application/x-yaml'];

		return (str_starts_with($mimeType, 'text/') === true || in_array($mimeType, $textTypes, true) === true);
	}//end isPlainText()

	/**
	 * Return the user id a storage id names, but only for a user home storage.
	 *
	 * `FileMapper::getFile()` exposes an `owner` field that falls back to the whole
	 * storage id when it does not start with `home::`, because that field is also a
	 * display value. Passing that fallback to `resolveFileNode()` would hand
	 * `getUserFolder()` a string that can never be a user id — "object::user:bob" on
	 * an instance with primary object storage, "local::/mnt/..." for external
	 * storage, or a group folder id. `getUserFolder()` then throws
	 * NotPermittedException ("Backends provided no user object"), which is caught
	 * and logged at warning level for every file on every run before falling
	 * through to the plain lookup it would have used anyway.
	 *
	 * Returning null for those storages skips the attempt that cannot succeed and
	 * keeps the log free of a warning per file per run.
	 *
	 * @param string|null $storageId Storage id from the filecache row.
	 *
	 * @return string|null The user id, or null when the storage is not a user home.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	private function homeStorageOwner(?string $storageId): ?string {
		$owner = substr((string)$storageId, 6);
		if ($owner === '' || str_starts_with((string)$storageId, 'home::') === false) {
			return null;
		}

		return $owner;
	}//end homeStorageOwner()

	/**
	 * Resolve a file node, setting up the owner's filesystem first.
	 *
	 * `IRootFolder::getById()` only sees mounts that are already set up. In a
	 * background job or a cron run there is no logged-in user, so no user mounts
	 * exist and the lookup returns an empty array; in request context it only
	 * sees the mounts of the *calling* user, so a file owned by somebody else is
	 * invisible too. Both cases surface as "File not found in Nextcloud file
	 * system" and leave the source without chunks (WOO-576).
	 *
	 * Nextcloud 34 added a fallback in `Root::getByIdInPath()` that loads mounts
	 * from the mount cache and, lacking a filesystem user, takes "the user from
	 * the first mount info" — which is why this never reproduced on 34 or newer.
	 * On Nextcloud 33 and below there is no such fallback, so the context has to
	 * be established here.
	 *
	 * `getUserFolder()` sets up the user's filesystem as a side effect, which is
	 * exactly what is missing. The plain `getById()` remains as a fallback so a
	 * file whose owner cannot be determined (an unusual storage id, a group
	 * folder) behaves as before rather than regressing.
	 *
	 * @param int         $fileId Nextcloud file ID.
	 * @param string|null $owner  Owner user id, or null when the file does not live
	 *                            on a user home storage. See homeStorageOwner().
	 *
	 * @return \OCP\Files\File The resolved file node.
	 *
	 * @throws Exception When the file cannot be found, or is not a file.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	private function resolveFileNode(int $fileId, ?string $owner): \OCP\Files\File {
		$nodes = $this->nodesInOwnerFolder(fileId: $fileId, owner: $owner);
		if (empty($nodes) === true) {
			// No owner, or the owner's folder did not hold the file.
			$nodes = $this->sources->storage->rootFolder->getById($fileId);
		}

		if (empty($nodes) === true) {
			throw new Exception('File not found in Nextcloud file system');
		}

		$file = reset($nodes);
		if ($file instanceof \OCP\Files\File === false) {
			throw new Exception('Node is not a file');
		}

		return $file;
	}//end resolveFileNode()

	/**
	 * The nodes with this id in the owner's folder, setting up the owner's mounts on the way.
	 *
	 * @param int         $fileId Nextcloud file ID.
	 * @param string|null $owner  Owner user id, or null when there is none.
	 *
	 * @return array<int, \OCP\Files\Node> The nodes; none without an owner, or when the owner cannot be set up.
	 */
	private function nodesInOwnerFolder(int $fileId, ?string $owner): array {
		if ($owner === null || $owner === '') {
			return [];
		}

		try {
			// Sets up the user's mounts as a side effect: the whole point.
			return $this->sources->storage->rootFolder->getUserFolder($owner)->getById($fileId);
		} catch (Throwable $e) {
			// An unknown or disabled user must not abort the extraction; the root lookup follows.
			$this->analysis->logger->warning(
				message: '[TextExtractionService] Could not set up filesystem for owner',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'owner' => $owner, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end nodesInOwnerFolder()

	/**
	 * Discover files in Nextcloud that aren't tracked in the extraction system yet
	 *
	 * This finds files in oc_filecache that don't have chunks yet.
	 * Files are automatically extracted when discovered.
	 *
	 * @param int $limit Maximum number of files to discover
	 *
	 * @return (int|string)[] Statistics about discovery: {discovered, failed, total}
	 *
	 * @psalm-return array{discovered: int<0, max>, failed: int<0, max>, total: int<0, max>, error?: string}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function discoverUntrackedFiles(int $limit = 100): array {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Discovering untracked files',
			context: ['file' => __FILE__, 'line' => __LINE__, 'limit' => $limit]
		);

		try {
			// Get untracked files from Nextcloud (files without chunks).
			return $this->discoverFiles(untrackedFiles: $this->sources->storage->fileMapper->findUntrackedFiles($limit));
		} catch (Exception $e) {
			$this->analysis->logger->error(
				message: '[TextExtractionService] Discovery failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return ['discovered' => 0, 'failed' => 0, 'total' => 0, 'error' => $e->getMessage()];
		}//end try
	}//end discoverUntrackedFiles()

	/**
	 * Extract each untracked file, counting the ones discovered and the ones that failed.
	 *
	 * @param array $untrackedFiles The untracked file rows (fileid, path).
	 *
	 * @return array{discovered: int, failed: int, total: int} Statistics about discovery.
	 */
	private function discoverFiles(array $untrackedFiles): array {
		$failed     = count(array_filter($untrackedFiles, fn (array $ncFile): bool => $this->discoverFile(ncFile: $ncFile) === false));
		$discovered = (count($untrackedFiles) - $failed);

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Discovery complete',
			context: ['file' => __FILE__, 'line' => __LINE__, 'discovered' => $discovered, 'failed' => $failed]
		);
		return ['discovered' => $discovered, 'failed' => $failed, 'total' => count($untrackedFiles)];
	}//end discoverFiles()

	/**
	 * Extract one untracked file, logging it once it is discovered.
	 *
	 * @param array $ncFile The file row (fileid, path).
	 *
	 * @return bool True when the file was extracted.
	 */
	private function discoverFile(array $ncFile): bool {
		// Extract file directly - chunks will be created.
		if ($this->extractListedFile(ncFile: $ncFile, force: false) === false) {
			return false;
		}

		$this->analysis->logger->debug(
			message: '[TextExtractionService] Discovered and extracted untracked file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $ncFile['fileid'], 'path' => $ncFile['path'] ?? 'unknown']
		);
		return true;
	}//end discoverFile()

	/**
	 * Extract one listed file, logging the failure instead of throwing it: a
	 * forced re-extraction is a retry, any other a first extraction.
	 *
	 * @param array $ncFile The file row (fileid).
	 * @param bool  $force  Whether to re-extract a file that already has chunks (a retry).
	 *
	 * @return bool True when the file was extracted.
	 */
	private function extractListedFile(array $ncFile, bool $force): bool {
		try {
			$this->extractFile(fileId: $ncFile['fileid'], options: new FileExtractionOptions(forceReExtract: $force));
			return true;
		} catch (Exception $e) {
			$this->analysis->logger->error(
				message: self::listedFileFailure(force: $force),
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $ncFile['fileid'] ?? 'unknown', 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end extractListedFile()

	/**
	 * The log message for a listed file that failed to extract: a retry says so.
	 *
	 * @param bool $force Whether the extraction was a forced retry.
	 *
	 * @return string The message.
	 */
	private static function listedFileFailure(bool $force): string {
		if ($force === true) {
			return '[TextExtractionService] Retry failed for file';
		}

		return '[TextExtractionService] Failed to extract file';
	}//end listedFileFailure()

	/**
	 * Extract text from files that don't have chunks yet
	 *
	 * This processes files that haven't been extracted yet.
	 * Use discoverUntrackedFiles() first to discover new files.
	 *
	 * @param int $limit Maximum number of files to process
	 *
	 * @return int[] Statistics about the extraction process: {processed, failed, total, truncated}
	 *
	 * @psalm-return array{processed: int<0, max>, failed: int<0, max>, total: int<0, max>, truncated: bool}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function extractPendingFiles(int $limit = 100): array {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Extracting files without chunks',
			context: ['file' => __FILE__, 'line' => __LINE__, 'limit' => $limit]
		);

		$walk = new PendingExtractionWalk(limit: $limit);
		while ($walk->hasBudget() === true && $walk->windows < self::MAX_PENDING_WINDOWS) {
			if ($this->extractPendingWindow(walk: $walk) === false) {
				break;
			}
		}

		$this->logPendingWalkDone(walk: $walk);
		return $walk->result(maxWindows: self::MAX_PENDING_WINDOWS);
	}//end extractPendingFiles()

	/**
	 * Log how a walk over pending files ended.
	 *
	 * @param PendingExtractionWalk $walk The finished walk.
	 *
	 * @return void
	 */
	private function logPendingWalkDone(PendingExtractionWalk $walk): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Extraction complete',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'processed' => $walk->processed, 'failed' => $walk->failed,
				'foundPending' => $walk->lastWindowSize,
			]
		);
	}//end logPendingWalkDone()

	/**
	 * Fetch the next window of pending files and extract them within the walk's budget.
	 *
	 * A file that fails keeps matching findUntrackedFiles(): nothing records the failure,
	 * and the query orders by fileid ASC with a fixed window. So permanently unreadable
	 * files with low fileids would sit at the head of every window forever and the backfill
	 * would never reach the files behind them. Successful files drop out of the query by
	 * themselves once they have chunks, so stepping the offset past the failures of this
	 * window is enough to move on.
	 *
	 * @param PendingExtractionWalk $walk The walk.
	 *
	 * @return bool Whether another window may hold pending files.
	 */
	private function extractPendingWindow(PendingExtractionWalk $walk): bool {
		$untrackedFiles = $this->sources->storage->fileMapper->findUntrackedFiles(limit: $walk->limit, offset: $walk->offset);
		$walk->windows++;
		$walk->lastWindowSize = count($untrackedFiles);

		if (empty($untrackedFiles) === true) {
			return false;
		}

		$this->extractWindowFiles(untrackedFiles: $untrackedFiles, walk: $walk);

		// A shorter window than asked for is the end of the pool.
		if (count($untrackedFiles) < $walk->limit) {
			return false;
		}

		// Step over exactly the files that will still be at the head next time.
		$walk->offset += $walk->failedInWindow;
		return true;
	}//end extractPendingWindow()

	/**
	 * Extract the files of one window while the walk has budget, counting them as seen.
	 *
	 * @param array<int, array<string, mixed>> $untrackedFiles The window's file rows, not empty.
	 * @param PendingExtractionWalk            $walk           The walk.
	 *
	 * @return void
	 */
	private function extractWindowFiles(array $untrackedFiles, PendingExtractionWalk $walk): void {
		$this->logWindowFound(untrackedFiles: $untrackedFiles, walk: $walk);

		$walk->seen += count($untrackedFiles);
		$walk->failedInWindow = 0;
		foreach ($untrackedFiles as $ncFile) {
			if ($walk->hasBudget() === false) {
				break;
			}

			$this->extractPendingFile(ncFile: $ncFile, walk: $walk);
		}
	}//end extractWindowFiles()

	/**
	 * Log the files a pending-extraction window found without chunks.
	 *
	 * @param array<int, array<string, mixed>> $untrackedFiles The window's files.
	 * @param PendingExtractionWalk            $walk           The walk's limit, offset and window count.
	 *
	 * @return void
	 */
	private function logWindowFound(array $untrackedFiles, PendingExtractionWalk $walk): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Found files without chunks',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'count' => count($untrackedFiles), 'limit' => $walk->limit, 'offset' => $walk->offset,
				'window' => $walk->windows,
			]
		);
	}//end logWindowFound()

	/**
	 * Extract one pending file and count the outcome on the walk.
	 *
	 * A row without a usable fileid is skipped. `fc.fileid` is a NOT NULL primary key, so
	 * this guard should not fire.
	 *
	 * @param array                 $ncFile The file row.
	 * @param PendingExtractionWalk $walk   The walk.
	 *
	 * @return void
	 */
	private function extractPendingFile(array $ncFile, PendingExtractionWalk $walk): void {
		$fileId = (int) ($ncFile['fileid'] ?? 0);
		if ($fileId === 0) {
			return;
		}

		try {
			$this->logPendingFile(ncFile: $ncFile);
			$this->extractFile(fileId: $fileId);
			$walk->processed++;
		} catch (Exception $e) {
			$walk->failed++;
			$walk->failedInWindow++;
			$this->logPendingFileFailure(ncFile: $ncFile, error: $e);
		}//end try
	}//end extractPendingFile()

	/**
	 * Log the pending file about to be extracted.
	 *
	 * @param array $ncFile The file row.
	 *
	 * @return void
	 */
	private function logPendingFile(array $ncFile): void {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Processing file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $ncFile['fileid'], 'fileName' => $ncFile['name'] ?? 'unknown']
		);
	}//end logPendingFile()

	/**
	 * Log a pending file whose extraction failed.
	 *
	 * @param array     $ncFile The file row.
	 * @param Exception $error  The failure.
	 *
	 * @return void
	 */
	private function logPendingFileFailure(array $ncFile, Exception $error): void {
		$this->analysis->logger->error(
			message: '[TextExtractionService] Failed to extract file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $ncFile['fileid'] ?? 'unknown', 'error' => $error->getMessage()]
		);
	}//end logPendingFileFailure()

	/**
	 * Retry file extractions by forcing re-extraction
	 *
	 * @param int $limit Maximum number of files to retry
	 *
	 * @return int[] Statistics about the retry process
	 *
	 * @psalm-return array{retried: int<0, max>, failed: int<0, max>, total: int<0, max>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function retryFailedExtractions(int $limit = 50): array {
		$this->analysis->logger->debug(
			message: '[TextExtractionService] Retrying extractions',
			context: ['file' => __FILE__, 'line' => __LINE__, 'limit' => $limit]
		);

		// Get files without chunks or with old chunks.
		$untrackedFiles = $this->sources->storage->fileMapper->findUntrackedFiles($limit);
		$retried        = 0;
		foreach ($untrackedFiles as $ncFile) {
			if ($this->extractListedFile(ncFile: $ncFile, force: true) === true) {
				$retried++;
			}
		}

		return ['retried' => $retried, 'failed' => count($untrackedFiles) - $retried, 'total' => count($untrackedFiles)];
	}//end retryFailedExtractions()

	/**
	 * Get extraction statistics
	 *
	 * @return (int|mixed)[] Statistics about file extraction
	 *
	 * @psalm-return array{
	 *     totalFiles: int,
	 *     untrackedFiles: int,
	 *     totalChunks: int,
	 *     totalObjects: int,
	 *     totalEntities: int
	 * }
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function getStats(): array {
		$untrackedCount = $this->sources->storage->fileMapper->countUntrackedFiles();
		$chunkCount = $this->getTableCountSafe(tableName: 'openregister_chunks');
		$entityCount = $this->getTableCountSafe(tableName: 'openregister_entities');

		return [
			'totalFiles' => $untrackedCount + $chunkCount, 'untrackedFiles' => $untrackedCount, 'totalChunks' => $chunkCount, 'totalObjects' => 0,
			'totalEntities' => $entityCount,
		];
	}//end getStats()

	/**
	 * Safely count rows in a table (returns zero if table is missing)
	 *
	 * @param string $tableName Table name without prefix
	 *
	 * @return int
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $qb is a well-known NC/Doctrine idiom for a QueryBuilder instance.
	 */
	private function getTableCountSafe(string $tableName): int {
		try {
			return $this->countTableRows(tableName: $tableName);
		} catch (Throwable $e) {
			$this->analysis->logger->debug(
				message: '[TextExtractionService] Unable to count table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'error' => $e->getMessage()]
			);

			return 0;
		}//end try
	}//end getTableCountSafe()

	/**
	 * Count the rows in a table; throws when the table is missing.
	 *
	 * @param string $tableName Table name without prefix
	 *
	 * @return int
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $qb is a well-known NC/Doctrine idiom for a QueryBuilder instance.
	 */
	private function countTableRows(string $tableName): int {
		$qb = $this->sources->storage->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(*)'), 'cnt')
			->from($tableName);

		$result = $qb->executeQuery();
		$count  = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countTableRows()

	/**
	 * Sanitize extracted text for safe database storage
	 *
	 * Removes or replaces problematic characters that can cause database issues:
	 * - NULL bytes
	 * - Invalid UTF-8 sequences
	 * - Control characters
	 * - Non-printable characters
	 *
	 * @param string $text Raw extracted text
	 *
	 * @return string Cleaned text safe for database storage
	 */
	private function sanitizeText(string $text): string {
		$text = $this->toValidUtf8(text: $text);

		// Normalize whitespace.
		$text = preg_replace('/\s+/u', ' ', $this->stripUnstorableCharacters(text: $text));

		// Trim.
		return trim($text);
	}//end sanitizeText()

	/**
	 * Drop NULL bytes and invalid UTF-8 sequences.
	 *
	 * @param string $text Raw extracted text
	 *
	 * @return string The text as valid UTF-8
	 */
	private function toValidUtf8(string $text): string {
		// Remove NULL bytes.
		$text = str_replace("\0", '', $text);

		// Convert to UTF-8 if it isn't already.
		if (mb_check_encoding($text, 'UTF-8') === false) {
			$text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
		}

		// Remove invalid UTF-8 sequences.
		return (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
	}//end toValidUtf8()

	/**
	 * Remove control characters and replace characters outside the BMP.
	 *
	 * @param string $text Valid UTF-8 text
	 *
	 * @return string The text without characters MySQL/MariaDB (utf8mb3) can't store
	 */
	private function stripUnstorableCharacters(string $text): string {
		// Replace problematic characters that MySQL/MariaDB can't handle.
		$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

		// Replace 4-byte UTF-8 characters (emoji, etc.) with a space if using utf8mb3.
		// This prevents "Incorrect string value" errors.
		return (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', ' ', $text);
	}//end stripUnstorableCharacters()

	/**
	 * Extract text from PDF file using Smalot PdfParser
	 *
	 * @param \OCP\Files\File $file Nextcloud file object
	 *
	 * @return null|string Extracted text content
	 *
	 * @throws Exception If PDF parsing fails
	 */
	private function extractPdf(\OCP\Files\File $file): ?string {
		// Delegated to the dedicated PdfExtractor handler
		// (extract-god-class-services) — behaviour unchanged.
		return $this->readers->pdfExtractor->extract(file: $file);
	}//end extractPdf()

	/**
	 * Extract text from a Word-family document (DOCX/ODT) through WordExtractor
	 *
	 * Reads the body, tables (nested too), headers, footers and notes. Legacy
	 * binary .doc and per-document failures give null rather than throwing,
	 * so a single unreadable file does not abort a batch.
	 *
	 * @param \OCP\Files\File $file Nextcloud file object
	 *
	 * @return string|null Extracted text content, or null on empty/failed extraction
	 */
	private function extractWord(\OCP\Files\File $file): ?string {
		// Delegated to the dedicated WordExtractor handler
		// (extract-god-class-services) — behaviour unchanged.
		return $this->readers->wordExtractor->extract(file: $file);
	}//end extractWord()

	/**
	 * Extract text from spreadsheet (XLSX/XLS) using PhpSpreadsheet
	 *
	 * @param \OCP\Files\File $file Nextcloud file object
	 *
	 * @return string|null Extracted text content
	 *
	 * @throws Exception If spreadsheet parsing fails
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)          IOFactory::load is standard PhpSpreadsheet pattern
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex multi-sheet and cell iteration
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Comprehensive spreadsheet extraction logic
	 */
	private function extractSpreadsheet(\OCP\Files\File $file): ?string {
		// Delegated to the dedicated SpreadsheetExtractor handler
		// (extract-god-class-services) — behaviour unchanged.
		return $this->readers->spreadsheetExtractor->extract(file: $file);
	}//end extractSpreadsheet()

	/**
	 * Extract flat plain-text from an EML (`message/rfc822`) file.
	 *
	 * Follows the existing extraction-failure pattern — returns null on
	 * irrecoverable parse error, with a PII-sanitised log entry. Per
	 * the `text-extraction-eml` change.
	 *
	 * @param \OCP\Files\File $file The EML file.
	 *
	 * @return string|null Flat plain-text, or null when the file cannot be parsed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmlParser::sanitisePiiForLogging is a stateless utility;
	 * making it non-static would not improve testability or DI.
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	private function extractEml(\OCP\Files\File $file): ?string {
		try {
			$structure = $this->readers->emlParser->parse(file: $file);
			$this->storeMailHeaders(fileId: (int)$file->getId(), headers: $structure->headers);
			return $this->readers->emlParser->flatten(structure: $structure);
		} catch (\OCA\OpenRegister\Exception\EmlParseException $e) {
			// A file that no longer parses keeps no thread headers from an earlier extraction.
			$this->storeMailHeaders(fileId: (int)$file->getId(), headers: null);
			$this->logEmlParseFailure(file: $file, error: $e);
			return null;
		}//end try
	}//end extractEml()

	/**
	 * Log an EML file that could not be parsed, with the message stripped of PII.
	 *
	 * @param \OCP\Files\File                                   $file  The EML file.
	 * @param \OCA\OpenRegister\Exception\EmlParseException $error The parse failure.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmlParser::sanitisePiiForLogging is a stateless utility.
	 */
	private function logEmlParseFailure(\OCP\Files\File $file, \OCA\OpenRegister\Exception\EmlParseException $error): void {
		$sanitised = \OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::sanitisePiiForLogging(message: $error->getMessage());
		$this->analysis->logger->error(
			message: '[TextExtractionService] EML parse failed: ' . $sanitised,
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'fileId' => $file->getId(), 'mimeType' => 'message/rfc822', 'exception' => get_class($error),
			]
		);
	}//end logEmlParseFailure()

	/**
	 * Store the thread headers of an `.eml` file, replacing the row an earlier extraction wrote.
	 *
	 * Null headers delete the file's row. A failure is logged, not thrown: the
	 * text index must not be lost because the header row could not be written.
	 *
	 * @param int                       $fileId  The Nextcloud file id.
	 * @param array<string, mixed>|null $headers The parsed headers, or null to forget the file's row.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MailHeader::fromHeaders is a named constructor.
	 *
	 * @spec openspec/specs/integration-email/spec.md#requirement-collected-mail-files-carry-their-thread-headers-req-rth-010
	 */
	private function storeMailHeaders(int $fileId, ?array $headers): void {
		$mailHeaders = $this->sources->storage->mailHeaders;
		if ($mailHeaders === null) {
			return;
		}

		try {
			if ($headers === null) {
				$mailHeaders->deleteByFileId(fileId: $fileId);
				return;
			}

			$mailHeaders->replaceForFile(row: MailHeader::fromHeaders(fileId: $fileId, headers: $headers));
		} catch (Throwable $e) {
			$this->warnMailHeadersNotStored(fileId: $fileId, exception: $e);
		}
	}//end storeMailHeaders()

	/**
	 * Log that a file's mail thread headers could not be stored; the text index goes on.
	 *
	 * @param int       $fileId    The Nextcloud file id.
	 * @param Throwable $exception What went wrong (only its class is logged).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md#requirement-collected-mail-files-carry-their-thread-headers-req-rth-010
	 */
	private function warnMailHeadersNotStored(int $fileId, Throwable $exception): void {
		$this->analysis->logger->warning(
			message: '[TextExtractionService] Could not store the mail thread headers',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'exception' => get_class($exception)]
		);
	}//end warnMailHeadersNotStored()

	/**
	 * Public structured-parse entry point for EML files.
	 *
	 * Used by cross-app consumers (e.g. DocuDesk's `eml-pdf-assembly`)
	 * that need access to headers + body + attachments as structured
	 * data rather than as flat plain-text. MUST throw `EmlParseException`
	 * on irrecoverable malformed input — consumers drive their fallback
	 * paths via exception propagation; see the `text-extraction-eml`
	 * spec ("`parseEmlStructured` MUST throw a typed exception").
	 *
	 * @param \OCP\Files\File $file The EML file.
	 *
	 * @return \OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure
	 *
	 * @throws \OCA\OpenRegister\Exception\EmlParseException
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function parseEmlStructured(\OCP\Files\File $file): \OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure {
		return $this->readers->emlParser->parse(file: $file);
	}//end parseEmlStructured()

	/**
	 * Check if MIME type is a Word document
	 *
	 * @param string $mimeType MIME type to check
	 *
	 * @return bool True if Word document
	 */
	private function isWordDocument(string $mimeType): bool {
		$wordTypes = [
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'application/msword',
			'application/vnd.oasis.opendocument.text',
		];

		return in_array($mimeType, $wordTypes, true) === true;
	}//end isWordDocument()

	/**
	 * Check if MIME type is a spreadsheet
	 *
	 * @param string $mimeType MIME type to check
	 *
	 * @return bool True if spreadsheet
	 */
	private function isSpreadsheet(string $mimeType): bool {
		$spreadsheetTypes = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'];

		return in_array($mimeType, $spreadsheetTypes, true) === true;
	}//end isSpreadsheet()

	/**
	 * Get detection method name based on language
	 *
	 * @param string|null $language Detected language code
	 *
	 * @return string Detection method name
	 *
	 * @psalm-return 'heuristic'|'none'
	 */
	private function getDetectionMethod(?string $language): string {
		if ($language === null) {
			return 'none';
		}

		return 'heuristic';
	}//end getDetectionMethod()
}//end class
