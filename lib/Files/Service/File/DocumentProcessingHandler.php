<?php

/**
 * DocumentProcessingHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\DocumentProcessingHandlerInterface;
use Exception;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\File\ImageRedactionService;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IL10N;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest;

/**
 * Handles document processing operations.
 *
 * This handler is responsible for:
 * - Replacing words in documents (Word, text files)
 * - Anonymizing documents by replacing entities
 * - Processing document transformations
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Orchestrates the Word/PDF/text replacement pipelines.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   File / PDF / DOCX / sanitiser collaborators are required by design.
 */
class DocumentProcessingHandler implements DocumentProcessingHandlerInterface {

	/**
	 * The enumerated entity-type labels that get localised in the placeholder.
	 *
	 * The canonical source is the `EntityRecognitionHandler::ENTITY_TYPE_*`
	 * constants. Each value is registered as a translatable string in `l10n/`
	 * (en + nl), so `IL10N::t()` returns the localised label on a Dutch
	 * instance (`PERSON` → `PERSOON`). A type NOT in this set falls back to its
	 * raw string (no translation, no error).
	 *
	 * @var array<int, string>
	 */
	private const LOCALIZABLE_ENTITY_TYPES = [
		EntityRecognitionHandler::ENTITY_TYPE_PERSON,
		EntityRecognitionHandler::ENTITY_TYPE_ORGANIZATION,
		EntityRecognitionHandler::ENTITY_TYPE_LOCATION,
		EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
		EntityRecognitionHandler::ENTITY_TYPE_PHONE,
		EntityRecognitionHandler::ENTITY_TYPE_ADDRESS,
		EntityRecognitionHandler::ENTITY_TYPE_DATE,
		EntityRecognitionHandler::ENTITY_TYPE_IBAN,
		EntityRecognitionHandler::ENTITY_TYPE_SSN,
		EntityRecognitionHandler::ENTITY_TYPE_IP_ADDRESS,
		EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE,
	];

	/**
	 * The most recent sanitisation report produced during anonymisation.
	 *
	 * Office (DOCX / ODT) anonymisation runs the sanitiser ahead of the
	 * entity walker; the resulting audit report is retained here so the
	 * caller can persist or surface it (there is no dedicated log table).
	 * Null when the last anonymisation did not involve a sanitisable format.
	 *
	 * @var SanitizationReport|null
	 */
	private ?SanitizationReport $lastSanitization = null;

	/**
	 * Residual entities from the most recent anonymisation (best-effort policy).
	 *
	 * Each record: {text: string, type: string, id: string} for an entity whose
	 * text could not be fully removed from the output (e.g. the ExApp NER
	 * over-captured across table cells, so the value is not contiguous in the
	 * PDF). Empty when the last run was complete. Consumed by the controller to
	 * surface a warning so the operator can iterate (manual/skip entities).
	 *
	 * @var array<int, array{text: string, type: string, id: string}>
	 */
	private array $lastResidualEntities = [];

	/**
	 * The `structurePreservation` result block from the most recent PDF
	 * redaction (best-effort accessibility-structure preservation).
	 *
	 * Populated only when {@see anonymize()} / {@see replaceWords()}
	 * took the PDF branch; null for DOCX/ODT/text redactions (no PDF
	 * structure tree is involved) and before the first PDF run.
	 *
	 * @var StructurePreservation|null
	 */
	private ?StructurePreservation $lastStructure = null;

	/**
	 * Per-entity placeholder map from the most recent anonymisation.
	 *
	 * Maps the internal global entity id (`openregister_entities.id`, stringified)
	 * to the EXACT placeholder string emitted into the document for that entity
	 * (e.g. `"7" => "[PERSOON: 1]"`). Lets downstream consumers (DocuDesk's
	 * grondslagen-summary) render the SAME placeholder the document carries
	 * — scope-local number + localized TYPE label — instead of re-deriving
	 * `[<TYPE>: <entity_id>]` from the global id. Empty when the last run
	 * matched no catalogue entity.
	 *
	 * Keys are int|string, not string: entity ids are canonical numeric strings,
	 * which PHP coerces to int array keys.
	 *
	 * @var array<int|string, string>
	 */
	private array $lastPlaceholderMap = [];

	/**
	 * The content-altering steps that ran in the current anonymisation run.
	 *
	 * @var list<string>
	 */
	private array $stepsRan = [];

	/**
	 * The public form of the last written copy's irreversibility verdict.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $lastVerification = null;

	/**
	 * The redaction profile this run is under, for its log row; null without one.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $runProfile = null;

	/**
	 * Constructor for DocumentProcessingHandler.
	 *
	 * @param DocumentProcessingPlatform $platform  Root folder, user session and the optional acting-user localisation.
	 * @param DocumentRedactionServices  $redaction Entity relation mapper, office sanitiser and the optional anonymisation log mapper.
	 * @param LoggerInterface            $logger    Logger for logging operations.
	 */
	public function __construct(
		private readonly DocumentProcessingPlatform $platform,
		private readonly DocumentRedactionServices $redaction,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the sanitisation report from the most recent anonymisation, if any.
	 *
	 * @return SanitizationReport|null The report, or null when the last
	 *                                 anonymisation did not sanitise an Office document.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function getLastSanitizationReport(): ?SanitizationReport {
		return $this->lastSanitization;
	}//end getLastSanitizationReport()

	/**
	 * Residual entities from the most recent anonymisation run.
	 *
	 * Best-effort policy: when some entity text could not be removed from the
	 * output (e.g. ExApp NER over-capture across table cells), the file is still
	 * produced and these records describe what remains so the caller can warn
	 * the operator. Empty when the last run fully redacted everything.
	 *
	 * @return array<int, array{text: string, type: string, id: string}> Residual records.
	 */
	#[\Override]
	public function getLastResidualEntities(): array {
		return $this->lastResidualEntities;
	}//end getLastResidualEntities()

	/**
	 * The `structurePreservation` result block from the most recent PDF
	 * redaction, mirroring the {@see getLastResidualEntities()} /
	 * {@see getLastSanitizationReport()} accessor pattern.
	 *
	 * @return StructurePreservation|null The result block, or null when the
	 *                                    last redaction did not take the PDF
	 *                                    branch (DOCX/ODT/text — no PDF
	 *                                    structure tree is involved).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md#every-pdf-redaction-must-return-the-structurepreservation-result-block-with-the-exact-contracted-fields-req-ortpr-003
	 */
	#[\Override]
	public function getLastStructurePreservation(): ?StructurePreservation {
		return $this->lastStructure;
	}//end getLastStructurePreservation()

	/**
	 * The irreversibility verdict of the copy the last anonymize() call wrote.
	 *
	 * @return array<string, mixed>|null The public form, or null when the last run verified no copy
	 *                                   (a standalone image, or no run yet).
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
	 */
	#[\Override]
	public function getLastVerification(): ?array {
		return $this->lastVerification;
	}//end getLastVerification()

	/**
	 * Per-entity placeholder map from the most recent anonymize() call.
	 *
	 * Maps the internal global entity id (stringified) to the exact placeholder
	 * string emitted into the document (e.g. `"7" => "[PERSOON: 1]"`), so the
	 * grondslagen-summary can render the SAME placeholder the document carries
	 * (scope-local number + localized label) rather than re-deriving it from the
	 * global id. Empty when the last run matched no catalogue entity.
	 *
	 * @return array<string, string> Map of global entity id → emitted placeholder.
	 */
	#[\Override]
	public function getLastPlaceholderMap(): array {
		return $this->lastPlaceholderMap;
	}//end getLastPlaceholderMap()

	/**
	 * Replace words in a document.
	 *
	 * This method replaces specified words/phrases in a document file. It supports
	 * Word documents (.doc, .docx) using PHPWord and text files using simple string replacement.
	 * For Word documents, replacements are applied recursively across all sections, headers,
	 * footers, tables, and lists.
	 *
	 * @param WordReplacementRequest $request The node, the replacements (search => replace), the output
	 *                                        name and the PDF validation options.
	 *
	 * @throws Exception If node is not a file or replacement fails.
	 *
	 * @return File
	 *
	 * @phpstan-return File
	 *
	 * @psalm-return File
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	#[\Override]
	public function replaceWords(WordReplacementRequest $request): File {
		$file = $this->requireFile(node: $request->node);
		$job = new DocumentReplacement(
			node: $file,
			replacements: $request->replacements,
			outputName: $request->outputName ?? $this->replacedNameFor(file: $file)
		);
		return $this->replaceDocument(job: $job->withPdfOptions(strict: $request->strict, preserveStructure: $request->preserveStructure));
	}//end replaceWords()

	/**
	 * Replace words in a document described by one replacement run.
	 *
	 * Word documents go through PHPWord, PDFs through the byte-level pipeline,
	 * everything else through plain string replacement.
	 *
	 * @param DocumentReplacement $job The replacement run.
	 *
	 * @throws Exception If the replacement fails.
	 *
	 * @return File The written output file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function replaceDocument(DocumentReplacement $job): File {
		// Raw-byte replacement never reaches an e-mail message's base64 or
		// quoted-printable parts, so it would report success and leak them (openregister#2730).
		if (self::isEmlNode(node: $job->node) === true) {
			throw new Exception('An e-mail message is anonymised on its decoded content through anonymizeEmlStructured(), not by text replacement.');
		}

		$fileExtension = strtolower(pathinfo($job->node->getName(), PATHINFO_EXTENSION));
		if (in_array($fileExtension, ['doc', 'docx'], true) === true) {
			return $this->replaceWordsInWordDocument(job: $job);
		}

		if ($fileExtension === 'pdf') {
			return $this->replaceWordsInPdfDocument(job: $job);
		}

		return $this->replaceWordsInTextDocument(job: $job);
	}//end replaceDocument()

	/**
	 * The node as a file, or a refusal when it is not one.
	 *
	 * @param Node $node The node to check.
	 *
	 * @throws Exception If the node is not a file.
	 *
	 * @return File The node as a file.
	 */
	private function requireFile(Node $node): File {
		if (($node instanceof File) === false) {
			throw new Exception('Node must be a file');
		}

		return $node;
	}//end requireFile()

	/**
	 * The default output name of a replacement: `<base>_replaced[.<ext>]`.
	 *
	 * @param File $file The source file.
	 *
	 * @return string The output name.
	 */
	private function replacedNameFor(File $file): string {
		$fileName = $file->getName();
		$fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		$outputName = pathinfo($fileName, PATHINFO_FILENAME) . '_replaced';
		if (empty($fileExtension) === false) {
			$outputName .= '.' . $fileExtension;
		}

		return $outputName;
	}//end replacedNameFor()

	/**
	 * Anonymize a document by replacing entity values with placeholders.
	 *
	 * Detected entities are replaced with placeholders in the format
	 * [ENTITY_TYPE: key], built from the entity detection results and applied
	 * through {@see replaceWords()}. Placeholder numbering follows the options'
	 * scope: 'document' (default, the counter restarts per run, no persistence)
	 * or 'dossier' (consistent across all files in the dossier folder named by
	 * the file key, or the file's parent folder, recomputed deterministically).
	 * The PDF-only structure-preservation option (REQ-ORTPR-004) is tri-state:
	 * null = auto (preserve iff the input is a tagged PDF), true = attempt,
	 * false = skip but still measure.
	 *
	 * @param DocumentAnonymisationRequest $request The node, the detected entities
	 *                                              (`text`, `entityType`, `key`) and the options.
	 *
	 * @throws Exception If anonymization fails.
	 *
	 * @return File The anonymized document file.
	 *
	 * A standalone image (PNG, JPEG, TIFF, WebP) never takes the text path: its
	 * decided regions are burned into the pixels through the image seam
	 * (REQ-AIS-004), see {@see anonymizeImage()}. So is a scanned PDF without a
	 * text layer that has decided regions; a PDF with a text layer has its text
	 * replaced and its page images burned in the same output.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	#[\Override]
	public function anonymize(DocumentAnonymisationRequest $request): File {
		$node = $request->node;
		$this->resetRunState();

		if (($node instanceof File) === true && $this->takesTheImagePath(file: $node) === true) {
			return $this->anonymizeImage(file: $node);
		}

		// Resolve the source file id once — the substitution placeholder
		// format and the post-redaction audit flag both key off it.
		$fileId = $this->sourceFileId(node: $node);
		$this->runProfile = $request->options->profile;

		$replacements   = $this->replacementsForRequest(request: $request, fileId: $fileId);
		$anonymizedFile = $this->writeAnonymizedCopy(request: $request, replacements: $replacements);

		// THE VERDICT IS TAKEN ON THE BYTES ACTUALLY WRITTEN, AFTER EVERY
		// OTHER STEP, so nothing a later step adds escapes it (REQ-RRS-001).
		$this->verifyWrittenCopy(output: $anonymizedFile, replacements: $replacements);

		// Flip the source's EntityRelation rows to `anonymized = 1` so the
		// anonymised state is queryable downstream. Skip-aware (rows where
		// `skip_anonymization = 1` are preserved per the
		// `entity-relation-grondslagen` contract). Each relation's
		// `anonymized_value` is set to the EXACT placeholder emitted for its
		// entity (scope-local number + localized label, from
		// `lastPlaceholderMap`) — the only durable record of the scope-local
		// number, which isn't recoverable from the stored rows later. This
		// lets the grondslagen-summary render the same placeholder the
		// document carries without re-deriving from the global id. The
		// persistence lives exactly as long as the relation (overwritten on
		// re-anonymise, gone on delete). Relations whose entity is absent from
		// the map keep the legacy "[REDACTED]" marker.
		$this->markAnonymizedWhenReplaced(fileId: $fileId, replacements: $replacements);

		// Persist a per-run anonymisation log row carrying the sanitisation
		// report when a sanitisable Office document was processed. PDF /
		// plain-text runs intentionally leave `sanitization = null` per
		// spec `office-document-sanitization`. The log write is best-effort
		// — a persistence failure MUST NOT mask a successful redaction.
		$this->persistAnonymisationLog(node: $node, replacements: count($replacements));

		return $anonymizedFile;
	}//end anonymize()

	/**
	 * Write the anonymised copy of a request's node: text replaced, an Office document sanitised,
	 * embedded images burned. The original file is untouched.
	 *
	 * @param DocumentAnonymisationRequest $request      The node and the options.
	 * @param array<string, string>        $replacements The substitution map.
	 *
	 * @return File The anonymised copy.
	 *
	 * @throws Exception If anonymisation fails.
	 */
	private function writeAnonymizedCopy(DocumentAnonymisationRequest $request, array $replacements): File {
		// Office (DOCX / ODT) documents carry PII in non-text structures the
		// walker cannot reach (comments, tracked changes, metadata, custom XML,
		// person field codes, hyperlink URLs). Sanitise to a clean derivative
		// BEFORE the entity walker pass. The original NC file is untouched.
		// Entity anonymisation runs strict: residual entity text is still
		// written and reported back, but a PDF output that cannot be re-read
		// for that check is refused rather than written as '_anonymized'.
		$job  = $this->anonymisationJob(request: $request, replacements: $replacements);
		$file = $job->node;
		$anonymizedFile = $this->replaceDocument(
			job: $job->withPdfOptions(strict: true, preserveStructure: $request->options->preserveStructure)
		);
		$this->markStepRan(step: PipelineSteps::ANONYMISER);
		if ($this->redaction->sanitizer->isSanitizable($file->getMimeType()) === true) {
			$anonymizedFile = $this->anonymizeSanitizableDocument(job: $job);
		}

		// The images inside a DOCX, ODT or PDF go through the image seam in the same
		// call, so the output carries replaced text and burned images (REQ-AIS-004).
		if ($this->redaction->formats->images?->burnsEmbeddedImages(mimeType: (string)$file->getMimeType()) === true) {
			$this->burnEmbeddedImages(source: $file, output: $anonymizedFile);
		}

		return $anonymizedFile;
	}//end writeAnonymizedCopy()

	/**
	 * The replacement job of an anonymisation: the request's file, written as its `_anonymized` sibling.
	 *
	 * Title, subject, keywords, description and text custom properties are
	 * masked with the same map as the body, not blanked (REQ-RRS-004).
	 *
	 * @param DocumentAnonymisationRequest $request      The node and the options.
	 * @param array<string, string>        $replacements The substitution map.
	 *
	 * @return DocumentReplacement The job, without PDF options.
	 *
	 * @throws Exception When the node is not a file.
	 */
	private function anonymisationJob(DocumentAnonymisationRequest $request, array $replacements): DocumentReplacement {
		$outputName = $this->anonymizedNameFor(node: $request->node);
		$job        = new DocumentReplacement(node: $this->requireFile(node: $request->node), replacements: $replacements, outputName: $outputName);

		return $job->withMetadataMask(mask: new MetadataMask(substitutions: $replacements));
	}//end anonymisationJob()

	/**
	 * Anonymise an e-mail message (`message/rfc822`) into a redacted structure.
	 *
	 * The message is parsed and redacted on its DECODED content: the body
	 * parts, the display headers and every attachment share one
	 * value-to-placeholder map, built exactly as {@see anonymize()} builds it
	 * (skipped relations, stored rows, document or dossier numbering). A Word
	 * or PDF attachment is materialised beside the message, run through the
	 * existing redactor and removed again; a format without a redactor is
	 * flagged and its content dropped. OpenRegister writes no PDF: the
	 * consumer assembles the result.
	 *
	 * @param DocumentAnonymisationRequest $request The message node, the detected entities and the options.
	 *
	 * @throws Exception When the node is not a file or no parser is available.
	 *
	 * @return AnonymisedEmlStructure The redacted message.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-the-redacted-result-must-be-exposed-as-an-anonymisedemlstructure-cross-app-contract
	 */
	public function anonymizeEmlStructured(DocumentAnonymisationRequest $request): AnonymisedEmlStructure {
		$file = $this->requireFile(node: $request->node);
		$parser = $this->requireEmlParser();

		$this->resetRunState();
		$fileId = $this->sourceFileId(node: $file);
		$this->runProfile = $request->options->profile;
		$replacements = $this->replacementsForRequest(request: $request, fileId: $fileId);

		$result = $this->emlRedactor(message: $file, replacements: $replacements)->redact(structure: $parser->parse(file: $file));
		$this->markStepRan(step: PipelineSteps::ANONYMISER);

		$this->markAnonymizedWhenReplaced(fileId: $fileId, replacements: $replacements);

		$this->persistAnonymisationLog(node: $file, replacements: count($replacements));

		return $result;
	}//end anonymizeEmlStructured()

	/**
	 * The e-mail parser.
	 *
	 * @return \OCA\OpenRegister\Files\Service\TextExtraction\EmlParser The parser.
	 *
	 * @throws Exception When no parser is available.
	 */
	private function requireEmlParser(): \OCA\OpenRegister\Files\Service\TextExtraction\EmlParser {
		$parser = $this->redaction->formats->emlParser;
		if ($parser === null) {
			throw new Exception('E-mail anonymisation needs the e-mail parser, which is not available.');
		}

		return $parser;
	}//end requireEmlParser()

	/**
	 * Mark the source file anonymised when the run replaced anything.
	 *
	 * @param int                   $fileId       The source file id; 0 when the node has none.
	 * @param array<string, string> $replacements The substitution map the run applied.
	 *
	 * @return void
	 */
	private function markAnonymizedWhenReplaced(int $fileId, array $replacements): void {
		if ($fileId > 0 && empty($replacements) === false) {
			$this->markAnonymized(fileId: $fileId);
		}
	}//end markAnonymizedWhenReplaced()

	/**
	 * The redactor of one e-mail message: its parts and headers take the map, its
	 * Word and PDF attachments go through the existing redactor.
	 *
	 * @param File                  $message      The message file the attachments are materialised beside.
	 * @param array<string, string> $replacements The value-to-placeholder map.
	 *
	 * @return EmlRedactor The redactor.
	 */
	private function emlRedactor(File $message, array $replacements): EmlRedactor {
		return new EmlRedactor(
			replacements: $replacements,
			documents: fn (EmlAttachment $attachment, int $index): ?string => $this->redactAttachmentBytes(
				message: $message,
				attachment: $attachment,
				replacements: $replacements,
				index: $index
			),
			logger: $this->logger
		);
	}//end emlRedactor()

	/**
	 * Run one Word or PDF attachment through the existing redactor and hand back its bytes.
	 *
	 * The decoded bytes are written beside the message under a unique name,
	 * redacted to a second file, read and both files removed, whatever happens.
	 *
	 * @param File                  $message      The message the attachment came from.
	 * @param EmlAttachment         $attachment   The attachment.
	 * @param array<string, string> $replacements The message's map.
	 * @param int                   $index        The attachment's position.
	 *
	 * @return string|null The redacted bytes, or null when there are none.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private function redactAttachmentBytes(File $message, EmlAttachment $attachment, array $replacements, int $index): ?string {
		$extension = $this->attachmentExtension(attachment: $attachment);
		$stem      = self::attachmentStem(message: $message, index: $index);
		$source = null;
		$output = null;
		try {
			$source = $message->getParent()->newFile($stem . '.' . $extension, $attachment->content);
			$output = $this->replaceDocument(
				job: (new DocumentReplacement(node: $source, replacements: $replacements, outputName: $stem . '_anonymized.' . $extension))
					->withPdfOptions(strict: true, preserveStructure: null)
			);

			return self::stringContentOf(file: $output);
		} finally {
			$this->removeTemporaryAttachmentFiles(files: [$output, $source], index: $index);
		}
	}//end redactAttachmentBytes()

	/**
	 * The unique hidden name stem for one attachment's temporary files beside its message.
	 *
	 * @param File $message The message the attachment came from.
	 * @param int  $index   The attachment's position.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private static function attachmentStem(File $message, int $index): string {
		return '.eml-attachment-' . $message->getId() . '-' . $index . '-' . bin2hex(random_bytes(4));
	}//end attachmentStem()

	/**
	 * A file's content when it reads as a string, else null.
	 *
	 * @param File $file The file.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private static function stringContentOf(File $file): ?string {
		$content = $file->getContent();
		if (is_string($content) === false) {
			return null;
		}

		return $content;
	}//end stringContentOf()

	/**
	 * The extension an attachment is redacted under: its own, else docx for a Word type, else pdf.
	 *
	 * @param EmlAttachment $attachment The attachment.
	 *
	 * @return string The extension.
	 */
	private function attachmentExtension(EmlAttachment $attachment): string {
		$extension = strtolower(pathinfo($attachment->filename, PATHINFO_EXTENSION));
		if ($extension !== '') {
			return $extension;
		}

		if (str_contains(strtolower($attachment->mimeType), 'word') === true) {
			return 'docx';
		}

		return 'pdf';
	}//end attachmentExtension()

	/**
	 * Remove the temporary files of one attachment, logging any that cannot be removed.
	 *
	 * @param array<int, File|null> $files The files; null where none was written.
	 * @param int                   $index The attachment's position.
	 *
	 * @return void
	 */
	private function removeTemporaryAttachmentFiles(array $files, int $index): void {
		foreach ($files as $temporary) {
			try {
				$temporary?->delete();
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[DocumentProcessingHandler] A temporary attachment file could not be removed',
					context: ['index' => $index, 'error' => $e::class]
				);
			}
		}
	}//end removeTemporaryAttachmentFiles()

	/**
	 * Whether a node is an e-mail message: its MIME type, else its `.eml` extension.
	 *
	 * @param Node $node The node.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-message-rfc822-inputs-must-not-be-redacted-via-the-raw-text-fallback
	 */
	public static function isEmlNode(Node $node): bool {
		try {
			if (strtolower((string)$node->getMimeType()) === 'message/rfc822') {
				return true;
			}
		} catch (Throwable $e) {
			// The extension decides then.
		}

		return strtolower(pathinfo($node->getName(), PATHINFO_EXTENSION)) === 'eml';
	}//end isEmlNode()

	/**
	 * The value-to-placeholder map for an anonymisation request.
	 *
	 * Skipped relations are left out, stored entity rows give stable
	 * placeholders, and numbering is per document or per dossier.
	 *
	 * @param DocumentAnonymisationRequest $request The request.
	 * @param int                          $fileId  The source file id (0 when it has none).
	 *
	 * @return array<string, string> Needle to placeholder.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderIdTranslator is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function replacementsForRequest(DocumentAnonymisationRequest $request, int $fileId): array {
		// Skipped relations are never redacted, whatever the caller passes
		// (entity-relation-grondslagen). The file's entity rows give stable
		// `[<TYPE>: <entity_id>]` placeholders, so a re-run is idempotent.
		[$skippedValues, $entityRows, $grounds] = $this->storedRowsFor(fileId: $fileId);

		return $this->replacementsFor(
			entities: $request->entities,
			lookup: new PlaceholderLookup(
				skippedValues: $skippedValues,
				entityRows: $entityRows,
				translator: $this->translatorFor(request: $request),
				grounds: $grounds,
				maskForms: $this->maskFormsFor(options: $request->options)
			)
		);
	}//end replacementsForRequest()

	/**
	 * The file's skipped values, entity rows by value and grounds by value; none for a file without id.
	 *
	 * @param int $fileId The source file's id.
	 *
	 * @return array{0: array, 1: array, 2: array}
	 */
	private function storedRowsFor(int $fileId): array {
		if ($fileId <= 0) {
			return [[], [], []];
		}

		return [
			$this->redaction->entityRelationMapper->findSkippedEntityValuesForFile($fileId),
			$this->redaction->entityRelationMapper->findEntityIdsByValueForFile($fileId),
			$this->groundsByValue(fileId: $fileId),
		];
	}//end storedRowsFor()

	/**
	 * Scope-local placeholder numbering (Decision 1 + 3): per document by
	 * first appearance, or per dossier from the whole folder's stored rows,
	 * so the same person is the same number across the dossier.
	 *
	 * @param DocumentAnonymisationRequest $request The anonymisation request.
	 *
	 * @return PlaceholderIdTranslator
	 */
	private function translatorFor(DocumentAnonymisationRequest $request): PlaceholderIdTranslator {
		if ($request->options->scope === 'dossier') {
			return $this->recomputeFileTranslator(node: $request->node, fileKey: $request->options->fileKey);
		}

		return PlaceholderIdTranslator::perDocument();
	}//end translatorFor()

	/**
	 * Verify the written copy against every redacted value and keep the verdict.
	 *
	 * The verdict is kept on the copy's metadata, where the publish guard
	 * reads it, and on this run's log row: the verdict, the routes and
	 * counts, never a value.
	 *
	 * @param File                  $output       The copy as written.
	 * @param array<string, string> $replacements Needle to placeholder: the values that must not be recoverable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RedactionOutputMode is a stateless helper over its arguments; there is nothing to inject.
	 * RedactionVerdictStore is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function verifyWrittenCopy(File $output, array $replacements): void {
		$verifier = new RedactionIrreversibilityVerifier();
		$result   = $verifier->verify(
			bytes: self::writtenBytes(output: $output),
			redactedValues: array_map('strval', array_keys($replacements)),
			outputMode: RedactionOutputMode::forFileName(fileName: (string)$output->getName())
		);
		// Values the writer saw left in its own output (an OCR text layer the
		// byte scan cannot read) make the copy leaking, whatever the scan said.
		$result = $verifier->withResiduals(result: $result, residualCount: count($this->lastResidualEntities));
		$this->lastVerification = RedactionVerdictStore::publicForm(verification: $result);
		$this->redaction->records->verdicts?->record(fileId: (int)$output->getId(), verification: $result);
	}//end verifyWrittenCopy()

	/**
	 * The bytes of a written copy, or an empty string when they cannot be read.
	 *
	 * @param File $output The written copy.
	 *
	 * @return string The copy's bytes.
	 */
	private static function writtenBytes(File $output): string {
		try {
			return (string)$output->getContent();
		} catch (Throwable $ignored) {
			return '';
		}
	}//end writtenBytes()

	/**
	 * Anonymise a standalone image: burn its decided regions into the pixels.
	 *
	 * The regions are the file's entity relations that carry a box and are not
	 * marked skipAnonymization, so an OCR-located name and a detector's region go
	 * through the same decision as a text finding. Nothing is written unless every
	 * region was burned, and an image is refused rather than text-replaced when the
	 * seam is not available.
	 *
	 * @param File $file The image.
	 *
	 * @throws Exception When the image seam is not available.
	 * @throws \OCA\OpenRegister\Service\File\ImageRegionNotBurnableException When a region cannot be burned.
	 *
	 * @return File The `_anonymized` sibling.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	private function anonymizeImage(File $file): File {
		$images = $this->redaction->formats->images;
		if ($images === null) {
			throw new Exception(
				sprintf('%s is an image, and images can only be anonymised through the image redaction seam, which is not available.', $file->getName())
			);
		}

		$regions = $images->decidedRegions(file: $file);
		$anonymized = $images->redactImage(file: $file, regions: $regions);
		$this->markStepRan(step: PipelineSteps::IMAGE_BURNER);

		$burned = $this->recordBurnedFindings(file: $file, regions: $regions);

		// The burned copy is verified like a text-path copy, so the caller reads a verdict.
		$this->verifyWrittenCopy(output: $anonymized, replacements: self::burnedValues(burned: $burned));
		$this->persistAnonymisationLog(node: $file, replacements: count($regions));

		return $anonymized;
	}//end anonymizeImage()

	/**
	 * Mark the file anonymised and log the findings behind its burned regions.
	 *
	 * The burned findings are anonymised like replaced ones, so the redaction log lists them.
	 *
	 * @param File                                             $file    The image.
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion> $regions The regions burned.
	 *
	 * @return array<int, array<string, mixed>> The burned rows, as {@see burnedRows()} gives them.
	 */
	private function recordBurnedFindings(File $file, array $regions): array {
		$fileId = $this->sourceFileId(node: $file);
		$burned = $this->burnedRows(fileId: $fileId, regions: $regions);
		if ($fileId > 0 && $regions !== []) {
			foreach ($burned as $row) {
				$this->lastPlaceholderMap[(string)$row['entity_id']] = '[' . $this->localizeEntityType(entityType: (string)$row['entity_type']) . ']';
			}

			$this->markAnonymized(fileId: $fileId);
		}

		return $burned;
	}//end recordBurnedFindings()

	/**
	 * The burned values as a replacement map onto the empty string, for the residual-text check.
	 *
	 * @param array<int, array<string, mixed>> $burned The burned rows.
	 *
	 * @return array<string, string> Each burned value mapped to ''.
	 */
	private static function burnedValues(array $burned): array {
		$values = [];
		foreach ($burned as $row) {
			$values[(string)$row['entity_value']] = '';
		}

		return $values;
	}//end burnedValues()

	/**
	 * The text findings behind the burned regions: their entity, type and value.
	 *
	 * A region a detector drew (a face, a signature) has no text value and adds none.
	 *
	 * @param int                                                    $fileId  The source file.
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion> $regions The burned regions.
	 *
	 * @return list<array{entity_id: int, entity_type: string, entity_value: string}> The findings.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
	 */
	private function burnedRows(int $fileId, array $regions): array {
		$burned = $this->burnedRelationIds(regions: $regions);
		if ($fileId <= 0 || $burned === []) {
			return [];
		}

		$rows = [];
		foreach ($this->redaction->entityRelationMapper->findEntitiesForFile($fileId) as $row) {
			$finding = $this->burnedFinding(row: $row, burned: $burned);
			if ($finding !== null) {
				$rows[] = $finding;
			}
		}

		return $rows;
	}//end burnedRows()

	/**
	 * The relation ids of the burned regions, as a set.
	 *
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion> $regions The burned regions.
	 *
	 * @return array<int, true> The relation ids, as keys.
	 */
	private function burnedRelationIds(array $regions): array {
		$burned = [];
		foreach ($regions as $region) {
			$burned[(int)$region->relationId] = true;
		}

		return $burned;
	}//end burnedRelationIds()

	/**
	 * One entity row as a burned finding, or null when it has no text value or
	 * its relation was not burned.
	 *
	 * @param array<string, mixed> $row    The entity row of the file.
	 * @param array<int, true>     $burned The burned relation ids.
	 *
	 * @return array{entity_id: int, entity_type: string, entity_value: string}|null The finding.
	 */
	private function burnedFinding(array $row, array $burned): ?array {
		$value = (string)($row['entity_value'] ?? '');
		if ($value === '' || isset($burned[(int)($row['relation_id'] ?? 0)]) === false) {
			return null;
		}

		return ['entity_id' => (int)($row['entity_id'] ?? 0), 'entity_type' => (string)($row['entity_type'] ?? ''), 'entity_value' => $value];
	}//end burnedFinding()

	/**
	 * Whether a file is redacted by burning its regions: a standalone image always,
	 * a PDF only when it is a scan with decided regions. An image's findings are
	 * located on its OCR words first, as a scan's are in isScannedPdfWithRegions().
	 *
	 * @param File $file The file.
	 *
	 * @return bool True when the image seam redacts it.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	private function takesTheImagePath(File $file): bool {
		if (in_array((string)$file->getMimeType(), ImageRedactionService::STANDALONE_TYPES, true) === false) {
			return $this->isScannedPdfWithRegions(file: $file);
		}

		$this->redaction->formats->images?->locateTextFindings(file: $file);

		return true;
	}//end takesTheImagePath()

	/**
	 * Whether a file is a PDF without a text layer whose decided image regions are its redaction.
	 *
	 * Such a scan carries its personal data only in its page images, so the text
	 * path, which refuses a PDF without a text layer, has nothing to replace: the
	 * regions are burned instead. A PDF that cannot be read here is left to the
	 * text path, whose refusal names the reason.
	 *
	 * @param File $file The file.
	 *
	 * @return bool True for a scanned PDF with decided regions, the image seam being available.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	private function isScannedPdfWithRegions(File $file): bool {
		$images = $this->redaction->formats->images;
		if ($images === null || (string)$file->getMimeType() !== 'application/pdf' || $this->hasTextLayer(file: $file) === true) {
			return false;
		}

		// Findings stored after the OCR words have no box yet; locate them first.
		$images->locateTextFindings(file: $file);

		return $images->decidedRegions(file: $file) !== [];
	}//end isScannedPdfWithRegions()

	/**
	 * Whether a PDF has a text layer. One that cannot be read counts as having
	 * one, so the text path reports why it cannot be redacted.
	 *
	 * @param File $file The PDF.
	 *
	 * @return bool True when the PDF carries text or cannot be read.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	private function hasTextLayer(File $file): bool {
		try {
			return trim($this->extractPdfText(content: (string)$file->getContent())) !== '';
		} catch (Exception) {
			return true;
		}
	}//end hasTextLayer()

	/**
	 * Burn the decided image regions of a DOCX, ODT or PDF into its `_anonymized` output.
	 *
	 * Without the image seam, or without decided regions, the output stays as the
	 * text path wrote it. When a region cannot be burned, the output is deleted
	 * before the refusal is rethrown, so no half-redacted copy is left behind.
	 *
	 * @param File $source The DOCX, ODT or PDF.
	 * @param File $output Its `_anonymized` sibling, as the text path wrote it.
	 *
	 * @throws \OCA\OpenRegister\Service\File\ImageRegionNotBurnableException When a region cannot be burned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	private function burnEmbeddedImages(File $source, File $output): void {
		$images = $this->redaction->formats->images;
		$regions = $this->regionsToBurn(source: $source);
		if ($images === null || $regions === []) {
			return;
		}

		try {
			$burned = $images->burnEmbeddedImages(
				bytes: (string)$output->getContent(),
				mimeType: (string)$source->getMimeType(),
				regions: $regions,
				fileName: $source->getName()
			);
		} catch (ImageRegionNotBurnableException $e) {
			$output->delete();
			throw $e;
		}

		$output->putContent($burned);
		$this->markStepRan(step: PipelineSteps::IMAGE_BURNER);
	}//end burnEmbeddedImages()

	/**
	 * The decided regions to burn into a file's embedded images, after placing a scan's text findings.
	 *
	 * @param File $source The file the regions were decided on.
	 *
	 * @return array The decided regions; empty when there is no image redactor or nothing to burn.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	private function regionsToBurn(File $source): array {
		$images = $this->redaction->formats->images;
		if ($images === null) {
			return [];
		}

		if ((string)$source->getMimeType() === 'application/pdf') {
			// A scan with an OCR text layer takes the text path; its findings are placed on the page image here.
			$images->locateTextFindings(file: $source);
		}

		return $images->decidedRegions(file: $source);
	}//end regionsToBurn()

	/**
	 * Reset any report/residuals/placeholder-map/structure-result from a
	 * prior call on this (potentially reused) handler.
	 *
	 * @return void
	 */
	private function resetRunState(): void {
		$this->lastSanitization = null;
		$this->lastResidualEntities = [];
		$this->lastPlaceholderMap = [];
		$this->lastStructure = null;
		$this->stepsRan = [];
		$this->lastVerification = null;
		$this->runProfile = null;
	}//end resetRunState()

	/**
	 * Note that a content-altering step ran in this run.
	 *
	 * @param string $step One of the PipelineSteps ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
	 */
	private function markStepRan(string $step): void {
		if (in_array($step, $this->stepsRan, true) === false) {
			$this->stepsRan[] = $step;
		}
	}//end markStepRan()

	/**
	 * The replacement map of an anonymisation: trimmed entity text to its
	 * placeholder, longest needle first.
	 *
	 * Empty and skipped values are left out. The needle is the trimmed text,
	 * because recognisers capture spans with surrounding whitespace the
	 * document never contains verbatim. Longest-first ordering keeps a short
	 * needle ("Amsterdam") from rewriting a longer one ("gemeente Amsterdam")
	 * before it matches; equal lengths tie-break bytewise so a re-run is
	 * identical. The comparator is untyped because PHP turns numeric needles
	 * ("2026", a BSN) into int keys.
	 *
	 * @param array<int, array{text?: string, entityType?: string, key?: string}> $entities The detected entities.
	 * @param PlaceholderLookup                                                   $lookup   Skips, entity rows and numbering.
	 *
	 * @return array<string, string> Needle to placeholder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function replacementsFor(array $entities, PlaceholderLookup $lookup): array {
		$replacements = [];
		foreach ($entities as $entity) {
			$originalText = $entity['text'] ?? '';
			if (empty($originalText) === true || $lookup->isSkipped(text: $originalText) === true) {
				continue;
			}

			$needle = trim($originalText);
			if ($needle === '') {
				continue;
			}

			$replacements[$needle] = $this->placeholderFor(entity: $entity, lookup: $lookup);
		}

		return self::longestFirst(replacements: $replacements);
	}//end replacementsFor()

	/**
	 * A replacement map ordered longest needle first, equal lengths bytewise.
	 *
	 * The comparator is untyped because PHP turns numeric needles ("2026", a BSN) into int keys.
	 *
	 * @param array<string, string> $replacements Needle to placeholder.
	 *
	 * @return array<string, string> The same map, longest needle first.
	 */
	private static function longestFirst(array $replacements): array {
		uksort(
			$replacements,
			static function ($left, $right): int {
				$left = (string)$left;
				$right = (string)$right;
				return [mb_strlen($right), $left] <=> [mb_strlen($left), $right];
			}
		);

		return $replacements;
	}//end longestFirst()

	/**
	 * The placeholder for one entity, its TYPE label localised (Decision 6).
	 *
	 * An entity with a stable row on the file gets its scope-local number,
	 * recorded in the placeholder map against the global entity id; any other
	 * entity gets its key, or a random UUID prefix when it has none. The
	 * relation's exception grounds follow the number (`[PERSOON: 3; 5.1.2e]`),
	 * and a mask form set for the entity type replaces the placeholder with
	 * the masked value, its grounds after it in brackets.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, numbering, grounds and mask forms.
	 *
	 * @return string The placeholder, e.g. `[PERSOON: 3]`, or the masked value.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-the-placeholder-carries-the-exception-ground-where-it-applies-req-pis-011
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaskForm is a stateless helper over its arguments; there is nothing to inject. PlaceholderText
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function placeholderFor(array $entity, PlaceholderLookup $lookup): string {
		// A mask form set for the type replaces the placeholder (REQ-PIS-010);
		// a mask that would show too much yields null and the placeholder stays.
		return $this->maskedPlaceholder(entity: $entity, lookup: $lookup) ?? $this->numberedPlaceholder(entity: $entity, lookup: $lookup);
	}//end placeholderFor()

	/**
	 * The masked value of an entity, its grounds after it, when a mask form is set for its type.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, grounds and mask forms.
	 *
	 * @return string|null The masked value; null when no mask form applies or it would show too much.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaskForm and PlaceholderText are stateless helpers over their arguments; there is nothing to inject.
	 */
	private function maskedPlaceholder(array $entity, PlaceholderLookup $lookup): ?string {
		$text   = ($entity['text'] ?? '');
		$masked = MaskForm::apply(value: trim((string) $text), form: $lookup->maskFormFor(entityType: (string) ($entity['entityType'] ?? 'UNKNOWN')));
		if ($masked === null) {
			return null;
		}

		$emitted = PlaceholderText::masked(masked: $masked, grounds: $lookup->groundsFor(text: $text));
		$row     = $lookup->rowFor(text: $text);
		if ($row !== null) {
			$this->lastPlaceholderMap[(string)$row['id']] = $emitted;
		}

		return $emitted;
	}//end maskedPlaceholder()

	/**
	 * The numbered placeholder of an entity, e.g. `[PERSOON: 3]`, its grounds after it.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, numbering and grounds.
	 *
	 * @return string The placeholder.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderText is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function numberedPlaceholder(array $entity, PlaceholderLookup $lookup): string {
		$localizedType = $this->localizeEntityType(entityType: ($entity['entityType'] ?? 'UNKNOWN'));
		$text = ($entity['text'] ?? '');
		$grounds = $lookup->groundsFor(text: $text);
		$row = $lookup->rowFor(text: $text);
		if ($row === null) {
			return PlaceholderText::placeholder(label: $localizedType, number: self::unnumberedKey(entity: $entity), grounds: $grounds);
		}

		$number      = (string) $lookup->translator->translate(entityId: $row['id']);
		$placeholder = PlaceholderText::placeholder(label: $localizedType, number: $number, grounds: $grounds);
		$this->lastPlaceholderMap[(string)$row['id']] = $placeholder;

		return $placeholder;
	}//end numberedPlaceholder()

	/**
	 * What stands in for the number of an entity without a stored row: its key, else a random short id.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 *
	 * @return string The key.
	 */
	private static function unnumberedKey(array $entity): string {
		return (string) ($entity['key'] ?? substr(\Symfony\Component\Uid\Uuid::v4()->toRfc4122(), 0, 8));
	}//end unnumberedKey()

	/**
	 * The exception grounds of each detected value on a file, from the
	 * relations' stored `bases` (REQ-PIS-011).
	 *
	 * A value with several relations carries the grounds of all of them, each
	 * once, in the order the relations and their bases are stored. A failed
	 * read prints no grounds; the placeholder itself still redacts the value.
	 *
	 * @param int $fileId The source file id.
	 *
	 * @return array<string, array<int, string>> Trimmed value to grounds.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-the-placeholder-carries-the-exception-ground-where-it-applies-req-pis-011
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderText is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function groundsByValue(int $fileId): array {
		$grounds = [];
		foreach ($this->groundRows(fileId: $fileId) as $row) {
			$value = trim((string) ($row['entity_value'] ?? ''));
			$rowGrounds = PlaceholderText::groundsOf(bases: ($row['bases'] ?? null));
			if ($value === '' || $rowGrounds === []) {
				continue;
			}

			$grounds[$value] = array_values(array_unique(array_merge(($grounds[$value] ?? []), $rowGrounds)));
		}

		return $grounds;
	}//end groundsByValue()

	/**
	 * The entity rows of a file that carry exception grounds, or none when reading them fails.
	 *
	 * @param int $fileId The file being anonymised.
	 *
	 * @return array The entity-relation rows; empty on a read failure, which is logged.
	 */
	private function groundRows(int $fileId): array {
		try {
			return $this->redaction->entityRelationMapper->findEntitiesForAnonymization($fileId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: reading the exception grounds failed, placeholders carry none',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end groundRows()

	/**
	 * The output name of an anonymised copy: `<name>_anonymized.<ext>`.
	 *
	 * @param Node $node The source file.
	 *
	 * @return string The output name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function anonymizedNameFor(Node $node): string {
		$fileName = $node->getName();
		$fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);

		$anonymizedFileName = pathinfo($fileName, PATHINFO_FILENAME) . '_anonymized';
		if (empty($fileExtension) === false) {
			$anonymizedFileName .= '.' . $fileExtension;
		}

		return $anonymizedFileName;
	}//end anonymizedNameFor()

	/**
	 * Flip the source's entity relations to anonymised, each with the exact
	 * placeholder emitted for it (skip-aware). A failure here must not mask
	 * the redaction, which is already written, so it is only logged.
	 *
	 * @param int $fileId The source file id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function markAnonymized(int $fileId): void {
		try {
			$this->redaction->entityRelationMapper->markAsAnonymizedWithPlaceholders($fileId, $this->lastPlaceholderMap);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: markAsAnonymizedWithPlaceholders failed after redaction',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);
		}
	}//end markAnonymized()

	/**
	 * Localise an entity-type label to the acting user's language for the
	 * placeholder (Decision 6). Only the enumerated entity-type set
	 * (`LOCALIZABLE_ENTITY_TYPES`, sourced from the
	 * `EntityRecognitionHandler::ENTITY_TYPE_*` constants) is translated; an
	 * unknown / free-form type is returned unchanged (no translation, no
	 * error). When no `IL10N` is injected the raw label is returned, which is
	 * also the `en` / untranslated behaviour.
	 *
	 * @param string $entityType The raw entity type (e.g. 'PERSON').
	 *
	 * @return string The localised label (e.g. 'PERSOON' on nl), or the raw type.
	 */
	private function localizeEntityType(string $entityType): string {
		if ($this->platform->l10n === null
			|| in_array($entityType, self::LOCALIZABLE_ENTITY_TYPES, true) === false
		) {
			return $entityType;
		}

		return $this->platform->l10n->t($entityType);
	}//end localizeEntityType()

	/**
	 * Build a per-dossier numbering translator by deterministically
	 * recomputing the `e.id → local_number` map from the dossier's stored
	 * entity-relation rows (Decision 3 — no table, no migration).
	 *
	 * Resolves the dossier folder from $fileKey (a stable folder id) or,
	 * when absent, the file's parent folder (Decision 2 fallback). Enumerates
	 * the folder's descendant files (recursively), loads their entity rows in
	 * one query (`findEntityIdsByValueForFiles`), and ranks distinct
	 * `entity_id`s by first appearance under the total order
	 * `(file_id, position_start, entity_id)`. The result is a pure function of
	 * the stored rows, so every per-file call within the dossier derives the
	 * same map. Any failure to resolve/enumerate the folder degrades to a
	 * per-document translator (fail-safe — never throws out of numbering).
	 *
	 * Per ADR-005 nothing here logs the entity value alongside its number.
	 *
	 * @param Node $node The file being anonymised.
	 * @param string|null $fileKey Stable folder id, or null to use the parent folder.
	 *
	 * @return PlaceholderIdTranslator Seeded with the dossier map.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderIdTranslator is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function recomputeFileTranslator(Node $node, ?string $fileKey): PlaceholderIdTranslator {
		$folder = $this->resolveFileFolder(node: $node, fileKey: $fileKey);
		if ($folder === null) {
			return PlaceholderIdTranslator::perDocument();
		}

		$fileIds = $this->collectDescendantFileIds(folder: $folder);
		if ($fileIds === []) {
			return PlaceholderIdTranslator::perDocument();
		}

		return $this->dossierTranslator(
			fileIds: $fileIds,
			logContext: ['dossier_key' => $fileKey, 'folder_id' => $folder->getId()]
		);
	}//end recomputeFileTranslator()

	/**
	 * The dossier translator seeded with every listed file's entity map, logged without PII.
	 *
	 * @param array<int>           $fileIds    The dossier's file ids (not empty).
	 * @param array<string, mixed> $logContext The dossier key and folder id for the log line.
	 *
	 * @return PlaceholderIdTranslator Seeded with the dossier map.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderIdTranslator is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function dossierTranslator(array $fileIds, array $logContext): PlaceholderIdTranslator {
		$rows = $this->redaction->entityRelationMapper->findEntityIdsByValueForFiles(fileIds: $fileIds);

		$this->logDossierNumbering(
			counts: $logContext + [
				'file_count' => count($fileIds),
				'row_count' => count($rows),
			]
		);

		return PlaceholderIdTranslator::forDossier(rows: $rows);
	}//end dossierTranslator()

	/**
	 * Log a per-dossier renumbering. PII-free diagnostic (ADR-005): ids/counts only, never value → number.
	 *
	 * @param array<string, mixed> $counts The dossier key, folder id and file and row counts.
	 *
	 * @return void
	 */
	private function logDossierNumbering(array $counts): void {
		$this->logger->debug(
			message: '[DocumentProcessingHandler] Recomputed per-dossier placeholder numbering',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $counts)
		);
	}//end logDossierNumbering()

	/**
	 * Resolve the dossier folder for per-dossier numbering: prefer the
	 * explicit $fileKey (a stable folder id), else fall back to the file's
	 * parent folder (Decision 2). Returns null when neither resolves to a
	 * usable folder (caller then degrades to per-document).
	 *
	 * @param Node $node The file being anonymised.
	 * @param string|null $fileKey Stable folder id, or null for the parent-folder fallback.
	 *
	 * @return Folder|null The dossier folder, or null when unresolved.
	 */
	private function resolveFileFolder(Node $node, ?string $fileKey): ?Folder {
		// Explicit, authoritative signal: the folder id; else the forgiving
		// fallback: the file's parent folder IS the dossier.
		return $this->folderByKey(fileKey: $fileKey) ?? $this->parentFolderOf(node: $node);
	}//end resolveFileFolder()

	/**
	 * The folder an all-digit $fileKey names, or null when the key is not a
	 * folder id, the lookup fails or no folder carries that id.
	 *
	 * @param string|null $fileKey Stable folder id, or null.
	 *
	 * @return Folder|null The folder, or null.
	 */
	private function folderByKey(?string $fileKey): ?Folder {
		$folderId = $this->folderIdOf(fileKey: $fileKey);
		if ($folderId === null) {
			return null;
		}

		try {
			return $this->firstFolder(nodes: $this->platform->rootFolder->getById($folderId));
		} catch (Throwable $e) {
			// The caller falls back to the parent folder.
			unset($e);
		}

		return null;
	}//end folderByKey()

	/**
	 * The folder id a $fileKey names: its trimmed digits, or null when it holds
	 * anything else.
	 *
	 * @param string|null $fileKey Stable folder id, or null.
	 *
	 * @return int|null The folder id, or null.
	 */
	private function folderIdOf(?string $fileKey): ?int {
		$key = trim((string)$fileKey);
		if ($key === '' || ctype_digit($key) === false) {
			return null;
		}

		return (int)$key;
	}//end folderIdOf()

	/**
	 * The first folder among nodes.
	 *
	 * @param array<int, Node> $nodes The nodes a lookup returned.
	 *
	 * @return Folder|null The first folder, or null.
	 */
	private function firstFolder(array $nodes): ?Folder {
		foreach ($nodes as $candidate) {
			if ($candidate instanceof Folder) {
				return $candidate;
			}
		}

		return null;
	}//end firstFolder()

	/**
	 * The parent folder of a node, or null when it has none or cannot be read.
	 *
	 * @param Node $node The file being anonymised.
	 *
	 * @return Folder|null The parent folder, or null.
	 */
	private function parentFolderOf(Node $node): ?Folder {
		try {
			$parent = $node->getParent();
			if ($parent instanceof Folder) {
				return $parent;
			}
		} catch (Throwable $e) {
			unset($e);
		}

		return null;
	}//end parentFolderOf()

	/**
	 * Enumerate the descendant file ids of a dossier folder (recursive),
	 * via the Nextcloud Node API. Sub-folders are walked; only file nodes
	 * contribute ids.
	 *
	 * @param Folder $folder The dossier folder.
	 *
	 * @return array<int, int> Distinct descendant file ids.
	 */
	private function collectDescendantFileIds(Folder $folder): array {
		$fileIds = [];
		try {
			foreach ($folder->getDirectoryListing() as $child) {
				$fileIds = array_merge($fileIds, $this->fileIdsUnder(node: $child));
			}
		} catch (Throwable $e) {
			// Best-effort enumeration; partial/empty list degrades numbering
			// gracefully rather than failing the anonymise run.
			unset($e);
		}

		return array_values(array_unique($fileIds));
	}//end collectDescendantFileIds()

	/**
	 * The file ids a listing entry contributes: a sub-folder's descendants, a
	 * file's own positive id, or nothing.
	 *
	 * @param Node $node The listing entry.
	 *
	 * @return array<int, int> The file ids.
	 */
	private function fileIdsUnder(Node $node): array {
		if ($node instanceof Folder) {
			return $this->collectDescendantFileIds(folder: $node);
		}

		$childId = $node->getId();
		if (is_int($childId) === true && $childId > 0) {
			return [$childId];
		}

		return [];
	}//end fileIdsUnder()

	/**
	 * The mask forms of this run: the instance's own, with a profile's over them.
	 *
	 * @param DocumentAnonymisationOptions $options The run's options.
	 *
	 * @return array<string, array{form: string, n?: int}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaskForm is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function maskFormsFor(DocumentAnonymisationOptions $options): array {
		return array_merge(
			($this->redaction->formats->fileSettings?->maskForms() ?? []),
			MaskForm::fromProfile(maskForms: ($options->maskForms ?? []))
		);
	}//end maskFormsFor()

	/**
	 * Put the run's verdict and redaction profile, as JSON, on its log row.
	 *
	 * @param AnonymisationLog $entity The log row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function setRunRecords(AnonymisationLog $entity): void {
		if ($this->runProfile !== null) {
			$profile = json_encode(array_diff_key($this->runProfile, ['maskForms' => true]));
			if (is_string($profile) === true) {
				$entity->setProfile($profile);
			}
		}

		if ($this->lastVerification !== null) {
			$verification = json_encode($this->lastVerification);
			if (is_string($verification) === true) {
				$entity->setVerification($verification);
			}
		}
	}//end setRunRecords()

	/**
	 * Persist a per-run anonymisation log row.
	 *
	 * Best-effort: the file is already written; a DB-side failure is logged
	 * (PII-free) and swallowed. The row carries the JSON-serialised
	 * sanitisation report when an Office document was sanitised; non-Office
	 * runs leave `sanitization = null` (spec invariant).
	 *
	 * @param Node $node The source file node; its id (0 when absent) keys the row.
	 * @param int  $replacements The number of substitutions applied, or of regions burned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function persistAnonymisationLog(Node $node, int $replacements): void {
		if ($this->redaction->records->anonymisationLogs === null) {
			return;
		}

		$entity = $this->anonymisationLogEntry(node: $node, replacements: $replacements);

		try {
			$this->redaction->records->anonymisationLogs->insert(entity: $entity);
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: AnonymisationLog persistence failed',
				['fileId' => $entity->getFileId(), 'error' => $e->getMessage()]
			);
		}
	}//end persistAnonymisationLog()

	/**
	 * The log row of this run: the source, its engine, the substitution count and what ran.
	 *
	 * @param Node $node         The source file node; its id (0 when absent) keys the row.
	 * @param int  $replacements The number of substitutions applied, or of regions burned.
	 *
	 * @return AnonymisationLog The unsaved row.
	 */
	private function anonymisationLogEntry(Node $node, int $replacements): AnonymisationLog {
		$entity = new AnonymisationLog();
		$entity->setFileId($this->sourceFileId(node: $node));

		$mimeType = $this->logMimeType(node: $node);
		$entity->setMimeType($mimeType);
		$entity->setEngine($this->resolveEngineName(mimeType: $mimeType));
		$entity->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$entity->setReplacements($replacements);
		$this->setRunDiagnostics(entity: $entity, mimeType: $mimeType);
		$this->setRunRecords(entity: $entity);
		$entity->setCreated(new DateTime());

		return $entity;
	}//end anonymisationLogEntry()

	/**
	 * Set on a log row every step's outcome, the detector that ran and the sanitisation report.
	 *
	 * @param AnonymisationLog $entity   The row.
	 * @param string           $mimeType The logged MIME type.
	 *
	 * @return void
	 */
	private function setRunDiagnostics(AnonymisationLog $entity, string $mimeType): void {
		// Every content-altering step: ran, skipped with the reason, or not-applicable (REQ-ADI-006).
		$steps = json_encode((new PipelineSteps())->outcomes(ran: $this->stepsRan, mimeType: $mimeType));
		if (is_string($steps) === true) {
			$entity->setSteps($steps);
		}

		// The version record of the detection backend that ran (REQ-ADI-001).
		$detector = $this->detectorRecord();
		if ($detector !== null) {
			$entity->setDetector($detector);
		}

		$this->setSanitizationDiagnostics(entity: $entity);
	}//end setRunDiagnostics()

	/**
	 * Record the last sanitization report on the log row, when there is one.
	 *
	 * @param AnonymisationLog $entity The row.
	 *
	 * @return void
	 */
	private function setSanitizationDiagnostics(AnonymisationLog $entity): void {
		if ($this->lastSanitization === null) {
			return;
		}

		$encoded = json_encode($this->lastSanitization->jsonSerialize());
		if (is_string($encoded) === true) {
			$entity->setSanitization($encoded);
		}
	}//end setSanitizationDiagnostics()

	/**
	 * The version record of the detection backend in effect, as JSON, with the
	 * backend's name under `backend`.
	 *
	 * Best-effort like the row it goes on: without the backend state, without a
	 * record for the effective backend, or when reading the state fails, the run
	 * stores no record rather than failing (the file is already written).
	 *
	 * @return string|null The JSON record, or null.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	private function detectorRecord(): ?string {
		if ($this->redaction->records->detectors === null) {
			return null;
		}

		try {
			return $this->redaction->records->detectors->detectorRecord();
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: detector version record unavailable',
				['error' => $e->getMessage()]
			);
			return null;
		}
	}//end detectorRecord()

	/**
	 * The source file id of a run, 0 when the node has none.
	 *
	 * The substitution placeholder format, the post-redaction audit flag and
	 * the anonymisation log row all key off it.
	 *
	 * @param Node $node The source file node.
	 *
	 * @return int The NC file id, or 0.
	 */
	private function sourceFileId(Node $node): int {
		// OCP\Files\Node declares getId(): int, so no method_exists() probe.
		$candidate = $node->getId();
		if ($candidate > 0) {
			return $candidate;
		}

		return 0;
	}//end sourceFileId()

	/**
	 * The MIME type recorded on the anonymisation log row, '' when unknown.
	 *
	 * @param Node $node The source file node.
	 *
	 * @return string The MIME type, or '' for a non-file node or a lookup failure.
	 */
	private function logMimeType(Node $node): string {
		if (($node instanceof File) === false) {
			return '';
		}

		try {
			return (string)$node->getMimeType();
		} catch (Throwable $ignored) {
			return '';
		}
	}//end logMimeType()

	/**
	 * Resolve a stable engine label for the anonymisation log row.
	 *
	 * @param string $mimeType The MIME type of the source file (when known).
	 *
	 * @return string The engine class short name used for the run.
	 */
	private function resolveEngineName(string $mimeType): string {
		if ($this->redaction->sanitizer->isSanitizable($mimeType) === true) {
			return 'OfficeDocumentSanitizer';
		}

		if ($mimeType === 'application/pdf') {
			return 'PdfTextReplacer';
		}

		if (in_array($mimeType, ImageRedactionService::STANDALONE_TYPES, true) === true) {
			return 'ImageBurner';
		}

		return 'TextReplacer';
	}//end resolveEngineName()

	/**
	 * Anonymise a sanitisable Office document (DOCX / ODT).
	 *
	 * Runs the document sanitiser to produce a cleaned derivative, then runs
	 * the DOCX word replacement over the cleaned bytes. The replacement's
	 * output is written to the original file's parent folder under the run's
	 * output name. The sanitisation audit report is retained on
	 * {@see getLastSanitizationReport}.
	 *
	 * @param DocumentReplacement $job The Office file, replacement map and output name.
	 *
	 * @throws Exception If sanitisation or the walker pass fails.
	 *
	 * @return File The anonymised document.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function anonymizeSanitizableDocument(DocumentReplacement $job): File {
		$result = $this->sanitized(job: $job);

		$this->lastSanitization = $result->report;
		$this->markStepRan(step: $this->sanitiserStep(node: $job->node));

		$fileExtension = strtolower(pathinfo($job->node->getName(), PATHINFO_EXTENSION));

		// ODT and other non-DOCX office text route through the text replacer;
		// DOCX runs the DOCX word replacement. Both read the sanitised temp file.
		if ($fileExtension === 'docx') {
			return $this->replaceWordsInWordDocument(job: $job->withSanitizedSource(path: $result->path));
		}

		return $this->replaceWordsInOfficeContainer(job: $job->withSanitizedSource(path: $result->path));
	}//end anonymizeSanitizableDocument()

	/**
	 * The job's document sanitised to a temp file.
	 *
	 * @param DocumentReplacement $job The replacement job.
	 *
	 * @return SanitizationResult
	 *
	 * @throws Exception When the document is encrypted or sanitisation fails.
	 */
	private function sanitized(DocumentReplacement $job): SanitizationResult {
		try {
			return $this->redaction->sanitizer->sanitize($job->node->getId(), $job->metadataMask());
		} catch (SanitizationException $e) {
			throw $this->sanitisationFailure(exception: $e);
		}
	}//end sanitized()

	/**
	 * The exception to throw for a failed sanitisation; a failure the caller cannot correct is logged.
	 *
	 * @param SanitizationException $exception The sanitiser's exception.
	 *
	 * @return Exception
	 */
	private function sanitisationFailure(SanitizationException $exception): Exception {
		if ($exception->getReason() === SanitizationException::REASON_ENCRYPTED) {
			// Caller-correctable: cannot anonymise an encrypted document.
			return new Exception('Cannot anonymise an encrypted document', 0, $exception);
		}

		$this->logger->error(
			message: '[DocumentProcessingHandler] Office document sanitisation failed: ' . $exception->getReason(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'reason' => $exception->getReason(),
			]
		);
		return new Exception('Document sanitisation failed', 0, $exception);
	}//end sanitisationFailure()

	/**
	 * The sanitiser step of an Office document: DOCX by its MIME type, else ODT.
	 *
	 * @param Node $node The source file.
	 *
	 * @return string The step id.
	 */
	private function sanitiserStep(Node $node): string {
		return match ($this->logMimeType(node: $node)) {
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => PipelineSteps::DOCX_SANITISER,
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => PipelineSteps::XLSX_SANITISER,
			'application/vnd.openxmlformats-officedocument.presentationml.presentation' => PipelineSteps::PPTX_SANITISER,
			default => PipelineSteps::ODT_SANITISER,
		};
	}//end sanitiserStep()

	/**
	 * The text-bearing parts of an Office container, in package order.
	 *
	 * @param ZipArchive $zip The open container.
	 *
	 * @return list<string> The part names.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-3.2
	 */
	private static function containerTextParts(ZipArchive $zip): array {
		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = (string)$zip->getNameIndex($index);
			if (in_array($name, ['content.xml', 'styles.xml', 'xl/sharedStrings.xml'], true) === true
				|| preg_match('#^(xl/worksheets/sheet|ppt/slides/slide)[0-9]+\.xml$#', $name) === 1
			) {
				$parts[] = $name;
			}
		}

		return $parts;
	}//end containerTextParts()

	/**
	 * Replace words inside a sanitised Office ZIP container's text parts.
	 *
	 * Used for the ODT path: the sanitised derivative is a valid ODT ZIP, so
	 * entity replacement is applied to the textual content parts in-place and
	 * the container is written to the original file's parent folder. This
	 * avoids the legacy raw-string-on-ZIP corruption path.
	 *
	 * @param DocumentReplacement $job The run; its sanitised source path is the ZIP container.
	 *
	 * @throws Exception If replacement fails.
	 *
	 * @return File The anonymised document.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function replaceWordsInOfficeContainer(DocumentReplacement $job): File {
		self::rewriteContainer(job: $job);

		$this->removeExistingOutput(job: $job);

		$newFile = self::writeContainerCopy(job: $job);

		$this->logger->info(
			message: '[DocumentProcessingHandler] Office container anonymised',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'outputFile' => $newFile->getPath(),
				'replacements' => count($job->replacements),
			]
		);

		return $newFile;
	}//end replaceWordsInOfficeContainer()

	/**
	 * Apply the replacements to the sanitised container in place.
	 *
	 * ODT text content lives in content.xml; styles/headers may also carry
	 * visible text. A spreadsheet's text is in its shared strings and, as
	 * inline strings, in its sheets; a presentation's is in its slides.
	 * Apply replacements to the text-bearing parts.
	 *
	 * @param DocumentReplacement $job The replacement job, with its sanitised source.
	 *
	 * @return void
	 *
	 * @throws Exception When the container cannot be opened.
	 */
	private static function rewriteContainer(DocumentReplacement $job): void {
		$zip = new ZipArchive();
		if ($zip->open((string)$job->sanitizedSourcePath()) !== true) {
			throw new Exception('Failed to open sanitised Office container');
		}

		self::replaceInContainerParts(zip: $zip, replacements: $job->replacements);
		$zip->close();
	}//end rewriteContainer()

	/**
	 * Write the rewritten container next to the source, as the job's output.
	 *
	 * @param DocumentReplacement $job The replacement job, with its rewritten sanitised source.
	 *
	 * @return File The new file.
	 *
	 * @throws Exception When the container cannot be read.
	 */
	private static function writeContainerCopy(DocumentReplacement $job): File {
		$outputStream = fopen((string)$job->sanitizedSourcePath(), 'r');
		if ($outputStream === false) {
			throw new Exception('Failed to read sanitised Office container');
		}

		return $job->node->getParent()->newFile(path: $job->outputName, content: $outputStream);
	}//end writeContainerCopy()

	/**
	 * Apply a substitution map, case-insensitively, to every text-bearing part of an open container.
	 *
	 * @param ZipArchive            $zip          The open container.
	 * @param array<string, string> $replacements The substitution map.
	 *
	 * @return void
	 */
	private static function replaceInContainerParts(ZipArchive $zip, array $replacements): void {
		foreach (self::containerTextParts(zip: $zip) as $part) {
			$xml = $zip->getFromName($part);
			if ($xml === false) {
				continue;
			}

			foreach ($replacements as $original => $replacement) {
				$xml = str_ireplace((string)$original, $replacement, $xml);
			}

			$zip->addFromString($part, $xml);
		}
	}//end replaceInContainerParts()

	/**
	 * Delete an existing file with the run's output name next to the source.
	 *
	 * @param DocumentReplacement $job The run.
	 *
	 * @return void
	 */
	private function removeExistingOutput(DocumentReplacement $job): void {
		$parentFolder = $job->node->getParent();
		if ($parentFolder->nodeExists($job->outputName) === true) {
			$parentFolder->get($job->outputName)->delete();
		}
	}//end removeExistingOutput()

	/**
	 * Replace words in a Word document.
	 *
	 * Copies the DOCX to a temporary file, lets {@see DocxTextReplacer} edit
	 * its text parts (body, headers, footers, notes, comments) in place, and
	 * saves the result as a new file in the same parent folder. When the run
	 * carries a sanitised source path, those cleaned bytes are edited instead
	 * of the original node content.
	 *
	 * @param DocumentReplacement $job The run.
	 *
	 * @return File The new file node with replaced content.
	 *
	 * @throws Exception If replacement fails.
	 */
	private function replaceWordsInWordDocument(DocumentReplacement $job): File {
		$tempFile = tempnam(sys_get_temp_dir(), 'openregister_word_');
		if ($tempFile === false) {
			throw new Exception('Failed to create temporary file');
		}

		try {
			return $this->replaceInWordCopy(job: $job, tempFile: $tempFile);
		} catch (\Throwable $e) {
			throw $this->wordReplaceFailure(cause: $e);
		} finally {
			if (file_exists($tempFile) === true) {
				// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the tempnam() file this method created.
				unlink($tempFile);
			}
		}//end try
	}//end replaceWordsInWordDocument()

	/**
	 * Log a failed Word replacement and wrap it in the exception the caller throws.
	 *
	 * @param \Throwable $cause What went wrong.
	 *
	 * @return Exception The exception to throw, with $cause as its previous.
	 */
	private function wordReplaceFailure(\Throwable $cause): Exception {
		$this->logger->error(
			message: '[DocumentProcessingHandler] Failed to replace words in Word document: ' . $cause->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'exception' => $cause,
			]
		);
		return new Exception('Failed to replace words in Word document: ' . $cause->getMessage(), 0, $cause);
	}//end wordReplaceFailure()

	/**
	 * Fill a local copy with the run's source, replace its words and save it as the run's output.
	 *
	 * @param DocumentReplacement $job      The run.
	 * @param string              $tempFile The local copy to work on.
	 *
	 * @return File The new file node with replaced content.
	 *
	 * @throws Exception If the source cannot be copied.
	 */
	private function replaceInWordCopy(DocumentReplacement $job, string $tempFile): File {
		$this->fillLocalCopy(job: $job, tempFile: $tempFile);

		(new DocxTextReplacer())->replaceInFile(path: $tempFile, replacements: $job->replacements);

		$this->removeExistingOutput(job: $job);

		// Nextcloud closes the stream once the file is written.
		$newFile = $job->node->getParent()->newFile(path: $job->outputName, content: fopen($tempFile, 'r'));
		$this->logWordCopyWritten(job: $job, newFile: $newFile);

		return $newFile;
	}//end replaceInWordCopy()

	/**
	 * Log that a Word copy was written with its words replaced.
	 *
	 * @param DocumentReplacement $job     The replacement job.
	 * @param File                $newFile The written copy.
	 *
	 * @return void
	 */
	private function logWordCopyWritten(DocumentReplacement $job, File $newFile): void {
		$this->logger->debug(
			message: '[DocumentProcessingHandler] Words replaced in Word document',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'originalFile' => $job->node->getPath(),
				'outputFile' => $newFile->getPath(),
				'replacements' => count($job->replacements),
			]
		);
	}//end logWordCopyWritten()

	/**
	 * Fill a local copy with the run's source: the sanitised copy when there is one, else the node itself.
	 *
	 * @param DocumentReplacement $job      The run.
	 * @param string              $tempFile The local copy to fill.
	 *
	 * @return void
	 *
	 * @throws Exception If the sanitised source cannot be copied.
	 */
	private function fillLocalCopy(DocumentReplacement $job, string $tempFile): void {
		if ($job->sanitizedSourcePath() === null) {
			$this->copyNodeTo(node: $job->node, target: $tempFile);
		} elseif (copy($job->sanitizedSourcePath(), $tempFile) === false) {
			throw new Exception('Failed to copy sanitised source for processing');
		}
	}//end fillLocalCopy()

	/**
	 * Copy a file node's bytes into a local file.
	 *
	 * @param File   $node   The source file node.
	 * @param string $target The local file to fill.
	 *
	 * @return void
	 *
	 * @throws Exception When the source cannot be read or the target written.
	 */
	private function copyNodeTo(File $node, string $target): void {
		$stream = $node->fopen('r');
		$tempStream = fopen($target, 'w');
		if ($stream === false || $tempStream === false) {
			throw new Exception('Failed to open the document for processing');
		}

		stream_copy_to_stream($stream, $tempStream);
		fclose($tempStream);
		fclose($stream);
	}//end copyNodeTo()

	/**
	 * Replace words in a text-based document.
	 *
	 * This method reads the content of a text file, applies string replacements,
	 * and saves the result as a new file in the same parent folder. This works
	 * for any text-based file format (.txt, .md, .html, etc.).
	 *
	 * @param DocumentReplacement $job The run.
	 *
	 * @return File The new file node with replaced content.
	 *
	 * @throws Exception If replacement fails.
	 */
	private function replaceWordsInTextDocument(DocumentReplacement $job): File {
		// File::getContent() returns the content string and throws on failure
		// (NotPermitted/Locked) — it never returns false, so no false-check.
		$modifiedContent = $job->node->getContent();
		foreach ($job->replacements as $original => $replacement) {
			$modifiedContent = str_ireplace((string)$original, $replacement, $modifiedContent);
		}

		$newFile = $this->writeReplacedOutput(job: $job, content: $modifiedContent);
		$this->logger->debug(
			message: '[DocumentProcessingHandler] Words replaced in text document',
			context: self::replacedContext(job: $job, newFile: $newFile)
		);

		return $newFile;
	}//end replaceWordsInTextDocument()

	/**
	 * Replace words in a PDF document via the SAPP byte-level pipeline.
	 *
	 * Routes to {@see PdfTextReplacer} (text replacement with font switch
	 * + Helvetica fallback, then /Info and XMP stripping via
	 * {@see PdfTextReplacer::sanitizeMetadata()}). The output is re-extracted post-replacement; residual
	 * substitution-map keys are logged as a PII-free warning, the partial PDF
	 * is written in both modes, and the residuals are kept for
	 * {@see getLastResidualEntities()} (best-effort, pdf-anonymisation spec).
	 * When the output cannot be re-read at all, a strict run (entity
	 * anonymisation) is refused with `REASON_VALIDATION_FAILED`: no file is
	 * written and an existing output is left alone. A lenient run (ad-hoc
	 * replace) writes it unchecked.
	 *
	 * Pre-dispatch: encrypted PDFs are rejected with `REASON_ENCRYPTED_PDF`
	 * (caller-correctable, HTTP 422); if smalot/pdfparser cannot extract any
	 * text from the input, the call defers to the `ocr-document-scanning`
	 * capability via `REASON_TEXT_LAYER_MISSING` (caller's responsibility to route).
	 *
	 * @param DocumentReplacement $job The PDF file, replacement map (entity-text =>
	 *                                 placeholder), output name, strict flag (an output
	 *                                 that cannot be re-read is refused instead of
	 *                                 written unchecked) and tri-state structure-
	 *                                 preservation option (REQ-ORTPR-004), forwarded to
	 *                                 {@see PdfTextReplacer::replaceInPdf()}.
	 *
	 * @throws Exception If node content is unreadable.
	 * @throws PdfAnonymisationException On encrypted PDF, missing text
	 *                                   layer, unreadable output (strict),
	 *                                   or internal pipeline errors.
	 *
	 * @return File The anonymised PDF.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	private function replaceWordsInPdfDocument(DocumentReplacement $job): File {
		$replacer      = new PdfTextReplacer(logger: $this->logger);
		$redactedBytes = $this->replacePdfText(job: $job, replacer: $replacer);

		$replacedBytes = $this->sanitizePdfMetadata(replacer: $replacer, pdfBytes: $redactedBytes, mask: $job->metadataMask());
		$this->markStepRan(step: PipelineSteps::PDF_METADATA_SANITISER);
		$this->reportUnmaskablePdfFields(mask: $job->metadataMask());

		$newFile = $this->writeReplacedOutput(job: $job, content: $replacedBytes);
		$this->logger->info(
			message: '[DocumentProcessingHandler] PDF anonymised via SAPP',
			context: self::replacedContext(job: $job, newFile: $newFile)
		);

		return $newFile;
	}//end replaceWordsInPdfDocument()

	/**
	 * Write a job's output next to its source, replacing an earlier output of the same name.
	 *
	 * @param DocumentReplacement $job     The replacement job.
	 * @param string              $content The output content.
	 *
	 * @return File The written output.
	 */
	private function writeReplacedOutput(DocumentReplacement $job, string $content): File {
		$this->removeExistingOutput(job: $job);

		return $job->node->getParent()->newFile(path: $job->outputName, content: $content);
	}//end writeReplacedOutput()

	/**
	 * The log context of a written replacement: source, output and how many replacements it carried.
	 *
	 * @param DocumentReplacement $job     The replacement job.
	 * @param File                $newFile The written output.
	 *
	 * @return array<string, mixed> The log context.
	 */
	private static function replacedContext(DocumentReplacement $job, File $newFile): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'originalFile' => $job->node->getPath(),
			'outputFile' => $newFile->getPath(),
			'replacements' => count($job->replacements),
		];
	}//end replacedContext()

	/**
	 * Replace the run's text in its PDF and record the structure measurement and the residual entities.
	 *
	 * @param DocumentReplacement $job      The run.
	 * @param PdfTextReplacer     $replacer The replacer.
	 *
	 * @return string The PDF bytes with the text replaced.
	 *
	 * @throws PdfAnonymisationException On an encrypted PDF, a missing text layer or an unreadable strict output.
	 */
	private function replacePdfText(DocumentReplacement $job, PdfTextReplacer $replacer): string {
		// File::getContent() returns the content string and throws on failure
		// (NotPermitted/Locked) — it never returns false.
		$content = $job->node->getContent();
		$this->assertPdfTextLayer(content: $content);

		// Run text replacement first; metadata sanitisation operates on
		// the result so /Info / XMP changes survive the rebuild.
		// Best-effort: replaceInPdf returns the residual needles so the file
		// is still produced with a warning. It throws before anything is
		// written when a strict run's output cannot be re-read.
		$redaction = $replacer->replaceInPdf(pdfBytes: $content, plan: self::redactionPlanFor(job: $job));

		// Expose the `structurePreservation` result block (REQ-ORTPR-003).
		// `PdfMetadataSanitizer::sanitize()` below strips ONLY /Info + XMP —
		// it never touches /StructTreeRoot, /MarkInfo or /StructElem objects
		// (ADR-022, consumed unchanged) — so the measurement taken inside
		// `replaceInPdf` already reflects the accessibility structure of the
		// bytes this method goes on to write.
		$this->lastStructure = $redaction->structurePreservation;
		$this->markStepRan(step: PipelineSteps::PDF_TEXT_REPLACER);

		$this->rememberResidualEntities(residual: $redaction->residualEntities, job: $job);

		return $redaction->bytes;
	}//end replacePdfText()

	/**
	 * The redaction plan of a replacement job: its substitutions, strictness and structure preservation.
	 *
	 * @param DocumentReplacement $job The replacement job.
	 *
	 * @return RedactionPlan The plan.
	 */
	private static function redactionPlanFor(DocumentReplacement $job): RedactionPlan {
		return new RedactionPlan(
			substitutions: $job->replacements,
			strict: $job->isStrict(),
			preserveStructure: $job->preserveStructure()
		);
	}//end redactionPlanFor()

	/**
	 * Remember the needles a best-effort run could not replace, as residual entity records.
	 *
	 * @param array<int, string>  $residual The residual needles.
	 * @param DocumentReplacement $job      The replacement job.
	 *
	 * @return void
	 */
	private function rememberResidualEntities(array $residual, DocumentReplacement $job): void {
		if (empty($residual) === false) {
			$this->lastResidualEntities = $this->residualEntityRecords(
				needles: $residual,
				replacements: $job->replacements
			);
		}
	}//end rememberResidualEntities()

	/**
	 * Refuse PDFs that cannot be anonymised by byte replacement.
	 *
	 * Encrypted PDFs carry an `/Encrypt N G R` indirect reference in the
	 * trailer dictionary. SAPP cannot byte-replace, and smalot cannot
	 * extract, an encrypted PDF without the password, which is out of scope
	 * for v1, so it is refused up front with the caller-correctable
	 * REASON_ENCRYPTED_PDF (HTTP 422). The `\s+\d+\s+\d+\s+R` form matches the
	 * trailer's indirect reference and avoids false positives from the
	 * literal string inside a content stream. Image-only scans defer to the
	 * `ocr-document-scanning` capability rather than producing an empty
	 * no-op output.
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the PDF is encrypted, unparsable or has no text layer.
	 *
	 * @return void
	 */
	private function assertPdfTextLayer(string $content): void {
		self::assertPdfNotEncrypted(content: $content);

		if (trim($this->extractPdfText(content: $content)) === '') {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_TEXT_LAYER_MISSING,
				message: 'PDF has no extractable text layer; defer to OCR',
				diagnostic: ['stage' => 'input.text_layer_probe']
			);
		}
	}//end assertPdfTextLayer()

	/**
	 * Refuse an encrypted PDF: decryption is out of scope.
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the PDF is encrypted.
	 *
	 * @return void
	 */
	private static function assertPdfNotEncrypted(string $content): void {
		if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $content) === 1) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_ENCRYPTED_PDF,
				message: 'PDF is encrypted; decryption is out of scope (v1)',
				diagnostic: ['stage' => 'input.encryption_probe']
			);
		}
	}//end assertPdfNotEncrypted()

	/**
	 * Extract the text layer of a PDF for the pre-dispatch probe.
	 *
	 * The smalot parser rejects encrypted/secured PDFs with a message rather
	 * than a typed exception; that maps to the caller-correctable 422.
	 * Everything else is a genuine input-parse failure (500).
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the parser fails.
	 *
	 * @return string The extracted text.
	 */
	private function extractPdfText(string $content): string {
		try {
			return (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $content);
		} catch (\Throwable $e) {
			throw self::pdfReadFailure(e: $e);
		}
	}//end extractPdfText()

	/**
	 * The anonymisation failure for a PDF the parser could not read: encrypted, or otherwise unreadable.
	 *
	 * @param \Throwable $e What the parser threw.
	 *
	 * @return PdfAnonymisationException The failure to throw.
	 */
	private static function pdfReadFailure(\Throwable $e): PdfAnonymisationException {
		[$reason, $message, $stage] = [
			PdfAnonymisationException::REASON_INTERNAL_ERROR,
			'smalot/pdfparser failed on input PDF',
			'input.text_layer_probe',
		];
		if (preg_match('/secured|encrypt/i', $e->getMessage()) === 1) {
			[$reason, $message, $stage] = [
				PdfAnonymisationException::REASON_ENCRYPTED_PDF,
				'PDF is encrypted; decryption is out of scope (v1)',
				'input.encryption_probe',
			];
		}

		return new PdfAnonymisationException(reason: $reason, message: $message, diagnostic: ['stage' => $stage], previous: $e);
	}//end pdfReadFailure()

	/**
	 * Map residual needles back to entity records via the placeholder map.
	 *
	 * Placeholders have the form `[<TYPE>: <id>]` or `[<TYPE>: <id>; <ground>, ...]`;
	 * anything else (a masked value among them) yields type
	 * `UNKNOWN` and an empty id. Logs stay PII-free (ADR-005); the text is
	 * carried only to the authenticated anonymise response for the
	 * operator's review/iterate UI.
	 *
	 * @param array<int, string> $needles Residual substitution-map keys.
	 * @param array<string, string> $replacements Map: entity-text => placeholder.
	 *
	 * @return array<int, array{text: string, type: string, id: string}> The records.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderText is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function residualEntityRecords(array $needles, array $replacements): array {
		$records = [];
		foreach ($needles as $needle) {
			$placeholder = $replacements[$needle] ?? '';
			$type = 'UNKNOWN';
			$id = '';
			$parts = PlaceholderText::parse(placeholder: $placeholder);
			if ($parts !== null) {
				$type = $parts['type'];
				$id = $parts['id'];
			}

			$records[] = ['text' => (string)$needle, 'type' => $type, 'id' => $id];
		}

		return $records;
	}//end residualEntityRecords()

	/**
	 * Strip /Info and XMP metadata from the replaced PDF bytes; an
	 * anonymisation run masks the descriptive /Info fields instead.
	 *
	 * @param PdfTextReplacer   $replacer The replacer of this run.
	 * @param string            $pdfBytes The replaced PDF bytes.
	 * @param MetadataMask|null $mask     The anonymisation run's substitution map, or null.
	 *
	 * @throws PdfAnonymisationException When sanitisation fails.
	 *
	 * @return string The sanitised bytes.
	 */
	private function sanitizePdfMetadata(PdfTextReplacer $replacer, string $pdfBytes, ?MetadataMask $mask): string {
		try {
			return $replacer->sanitizeMetadata(pdfBytes: $pdfBytes, mask: $mask);
		} catch (PdfAnonymisationException $e) {
			// Sanitiser-raised (or the fail-closed guards above) — surface to the caller.
			throw $e;
		} catch (\Throwable $e) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'Metadata sanitisation stage failed',
				diagnostic: ['stage' => 'sanitize'],
				previous: $e
			);
		}//end try
	}//end sanitizePdfMetadata()

	/**
	 * Name, in the run's report, the PDF metadata fields the mask could not
	 * mask and removed. A PDF run has no other sanitisation report, so one
	 * is kept only when there is something to name (REQ-RRS-004).
	 *
	 * @param MetadataMask|null $mask The anonymisation run's substitution map, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	private function reportUnmaskablePdfFields(?MetadataMask $mask): void {
		if ($mask === null || $mask->unmaskable() === []) {
			return;
		}

		$this->lastSanitization = new SanitizationReport(unmaskableFields: $mask->unmaskable());
	}//end reportUnmaskablePdfFields()
}//end class
