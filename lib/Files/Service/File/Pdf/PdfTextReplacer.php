<?php

/**
 * PdfTextReplacer
 *
 * Wraps the ConductionNL/sapp fork's `PDFDoc::replace_text_in_document()` API
 * (work/text-replacement branch, soon-to-be upstream PRs #01-#08 against
 * dealfonso/sapp) with the OpenRegister anonymisation conventions:
 *
 *   - placeholder format `[<TYPE>: <id>]` (locked by spec REQ:placeholder)
 *   - post-replacement re-extraction diagnostic via smalot/pdfparser
 *     (residual entity text is logged PII-free and returned to the caller,
 *     which still writes the file; a strict run refuses only when the output
 *     cannot be re-read at all)
 *   - adjacent-duplicate-placeholder collapse (REQ:layout)
 *   - encrypted-PDF rejection (REQ:filter-coverage / encrypted_pdf reason)
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Replaces entity text in PDF byte streams using the SAPP fork.
 *
 * Pipeline shape (per `pdf-anonymisation` change spec):
 *
 *  1. Caller passes raw PDF bytes + a substitution map keyed by entity text.
 *  2. {@see replaceInPdf} loads via `PDFDoc::from_string`, calls
 *     `replace_text_in_document`, serialises with `to_pdf_file_b(rebuild=true)`.
 *  3. {@see validateOutput} re-extracts the result via `smalot/pdfparser`
 *     and emits a PII-free warning if any substitution-map key remains in
 *     the extracted text, and returns the residual needles to the caller.
 *     A strict run (entity anonymisation) whose output cannot be re-read
 *     is refused; a lenient run returns the unchecked output.
 *  4. {@see collapseAdjacentDuplicatePlaceholders} runs as a content-stream
 *     pre-pass (NOT on the re-extracted text — we want to mutate the PDF,
 *     not just the validation view) to fold `[P:7] [P:7]` → `[P:7]`.
 *
 * Failure modes raise {@see PdfAnonymisationException} with a `reason` code
 * the controller layer maps to HTTP status.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class PdfTextReplacer {

	/**
	 * Structure-tree inspector used to detect taggedness and count
	 * `/StructElem` objects before/after redaction (REQ-ORTPR-001/002).
	 *
	 * @var PdfStructureInspector
	 */
	private readonly PdfStructureInspector $structureInspector;

	/**
	 * Text extractor used to re-read the output for residual entity text.
	 *
	 * @var PdfExtractor
	 */
	private readonly PdfExtractor $pdfExtractor;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for diagnostic surfaces (PII-free).
	 * @param PdfStructureInspector|null $structureInspector Structure-tree inspector; a default instance
	 *                                                       is created when omitted (test seam only —
	 *                                                       production callers never pass this).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		?PdfStructureInspector $structureInspector = null,
	) {
		$this->structureInspector = $structureInspector ?? new PdfStructureInspector();
		$this->pdfExtractor = new PdfExtractor(logger: $logger);
	}//end __construct()

	/**
	 * Replace entity text in a PDF byte stream and emit a sanitised output.
	 *
	 * Runs the full pipeline: load → replace → re-serialise → validate.
	 * Residual entity text does not fail the run: the output is returned and
	 * the residual needles land in the result's residualEntities. A strict run
	 * throws when the output cannot be re-read for that check.
	 *
	 * @param string        $pdfBytes Raw input PDF bytes.
	 * @param RedactionPlan $plan     The substitution map, the strict policy
	 *                                (forwarded to {@see validateOutput}) and
	 *                                the tri-state structure option (REQ-ORTPR-004).
	 *
	 * @return PdfRedaction The anonymised PDF bytes, the residual entity text and
	 *                      the `structurePreservation` result block (REQ-ORTPR-003).
	 *
	 * @throws PdfAnonymisationException On any pipeline failure, and in a strict
	 *                                   run when the output cannot be re-read.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function replaceInPdf(string $pdfBytes, RedactionPlan $plan): PdfRedaction {
		if (count($plan->substitutions) === 0) {
			// No-op: nothing to anonymise. Output bytes are byte-identical to
			// the input (REQ-ORTPR-005), so tagCountAfter trivially equals
			// tagCountBefore — still measured for a truthful report even on
			// this fast path.
			return $this->unchangedRedaction(pdfBytes: $pdfBytes, plan: $plan);
		}

		$plan = self::longestFirstPlan(plan: $plan);
		$doc  = $this->loadDocument(pdfBytes: $pdfBytes);
		[$measurement, $stats] = $this->replaceMeasured(doc: $doc, plan: $plan);

		$outputBytes = $this->serialise(doc: $doc);

		// Attest the conservative `preserved` rule (design.md D1) and build
		// the contracted result block (REQ-ORTPR-002/003). This never
		// changes $outputBytes — preservation is measurement + honest
		// degradation, not a repair the current stack can perform.
		$structureResult = $measurement->attest(streamsModified: (int)($stats['streams_modified'] ?? 0));

		// Validation: re-extract the output and collect any residual
		// substitution-map keys. The residual needles go back to the caller,
		// which writes the file and surfaces a warning.
		$residualEntities = $this->validateOutput(output: new SerialisedPdf(bytes: $outputBytes, replaceStats: $stats), plan: $plan);
		$this->logSuccess(replaceStats: $stats, substitutionCount: count($plan->substitutions));

		return new PdfRedaction(bytes: $outputBytes, structurePreservation: $structureResult, residualEntities: $residualEntities);
	}//end replaceInPdf()

	/**
	 * The result of a plan with nothing to substitute: the input bytes, with their structure measured.
	 *
	 * @param string        $pdfBytes The PDF, returned unchanged.
	 * @param RedactionPlan $plan     The empty plan.
	 *
	 * @return PdfRedaction The unchanged redaction.
	 */
	private function unchangedRedaction(string $pdfBytes, RedactionPlan $plan): PdfRedaction {
		return new PdfRedaction(
			bytes: $pdfBytes,
			structurePreservation: $this->measureNoOnStructurePreservation(pdfBytes: $pdfBytes, preserveStructure: $plan->preserveStructure)
		);
	}//end unchangedRedaction()

	/**
	 * The same plan with its substitutions ordered longest needle first.
	 *
	 * @param RedactionPlan $plan The caller's plan.
	 *
	 * @return RedactionPlan The plan to apply.
	 */
	private static function longestFirstPlan(RedactionPlan $plan): RedactionPlan {
		return new RedactionPlan(
			substitutions: self::longestFirst(substitutions: $plan->substitutions),
			strict: $plan->strict,
			preserveStructure: $plan->preserveStructure
		);
	}//end longestFirstPlan()

	/**
	 * Replace the plan's text in a loaded document, measuring its structure tree before and after.
	 *
	 * @param PDFDoc        $doc  The loaded document; mutated in place.
	 * @param RedactionPlan $plan The plan, longest needle first.
	 *
	 * @return array{0: StructureMeasurement, 1: array<string, mixed>} The measurement and the replace stats.
	 */
	private function replaceMeasured(PDFDoc $doc, RedactionPlan $plan): array {
		// Measure BEFORE any mutation, reusing this same loaded $doc — no
		// second parse (REQ-ORTPR-001; design.md "Risks" — the extra-parse
		// cost is avoided by inspecting the object model already in memory).
		$tagCountBefore = $this->structureInspector->countStructElements(doc: $doc);
		$stats = $this->replaceText(doc: $doc, substitutions: $plan->substitutions);

		// Re-measure AFTER text replacement, on the SAME in-memory $doc
		// (`replace_text_in_document` mutates content streams only; the
		// structure-tree objects — `/StructTreeRoot`, `/MarkInfo`,
		// `/StructElem` — are not content streams, so this reflects what
		// `to_pdf_file_s(rebuild: true)` will serialise). Never a silent
		// flatten: any loss surfaces via the structure report regardless of
		// $preserveStructure (REQ-ORTPR-002).
		$measurement = new StructureMeasurement(
			rawOption: $plan->preserveStructure,
			tagCountBefore: $tagCountBefore,
			tagCountAfter: $this->structureInspector->countStructElements(doc: $doc),
			structureIntactAfter: $this->structureInspector->isTagged(doc: $doc)
		);

		return [$measurement, $stats];
	}//end replaceMeasured()

	/**
	 * Log the PII-free success line of a replace run.
	 *
	 * @param array<string, mixed> $replaceStats      Stats returned by SAPP's replace API.
	 * @param int                  $substitutionCount Number of entries in the substitution map.
	 *
	 * @return void
	 */
	private function logSuccess(array $replaceStats, int $substitutionCount): void {
		$this->logger->info(
			message: '[PdfTextReplacer] PDF anonymisation succeeded',
			context: [
				'streams_scanned' => ($replaceStats['streams_scanned'] ?? 0),
				'streams_modified' => ($replaceStats['streams_modified'] ?? 0),
				'tj_arrays_modified' => ($replaceStats['tj_arrays_modified'] ?? 0),
				'subset_font_fallbacks_used' => ($replaceStats['subset_font_fallbacks_used'] ?? 0),
				'rejected_substitutions' => count(($replaceStats['rejected_substitutions'] ?? [])),
				'substitution_count' => $substitutionCount,
			]
		);
	}//end logSuccess()

	/**
	 * Order a substitution map longest needle first.
	 *
	 * SAPP iterates the map in PHP key-insertion order (linear matcher and
	 * the cross-operator / cross-block / cross-line passes all `foreach` it
	 * directly; the cross-line claimed-range guard explicitly assumes
	 * longest-first, see Conduction/sapp PR #1). Re-sorting here makes the
	 * overlap guarantee hold for every caller and survive future SAPP bumps.
	 * Length desc, bytewise asc tie-break for deterministic output. The
	 * comparator params are untyped: PHP coerces purely-numeric needle text
	 * ("2026", a spaceless BSN) to INT array keys, which would fatal a
	 * string-typed closure.
	 *
	 * @param array<string, string> $substitutions Map: entity-text => placeholder.
	 *
	 * @return array<string, string> The same map, longest needle first.
	 */
	private static function longestFirst(array $substitutions): array {
		uksort(
			$substitutions,
			static function ($left, $right): int {
				$left = (string)$left;
				$right = (string)$right;
				return [mb_strlen($right), $left] <=> [mb_strlen($left), $right];
			}
		);

		return $substitutions;
	}//end longestFirst()

	/**
	 * Load PDF bytes into a SAPP document.
	 *
	 * @param string $pdfBytes Raw input PDF bytes.
	 *
	 * @return PDFDoc The loaded document.
	 *
	 * @throws PdfAnonymisationException When SAPP cannot load the bytes.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 */
	private function loadDocument(string $pdfBytes): PDFDoc {
		try {
			$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
		} catch (Throwable $e) {
			throw self::loadFailure(message: 'Failed to load PDF via SAPP', previous: $e);
		}

		if ($doc === false) {
			throw self::loadFailure(message: 'SAPP returned false on PDFDoc::from_string');
		}

		return $doc;
	}//end loadDocument()

	/**
	 * An internal-error refusal at the load stage.
	 *
	 * @param string         $message  What failed.
	 * @param Throwable|null $previous The cause, when there is one.
	 *
	 * @return PdfAnonymisationException The refusal to throw.
	 */
	private static function loadFailure(string $message, ?Throwable $previous=null): PdfAnonymisationException {
		return new PdfAnonymisationException(
			reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
			message: $message,
			diagnostic: ['stage' => 'load'],
			previous: $previous
		);
	}//end loadFailure()

	/**
	 * An internal-error refusal at a named stage.
	 *
	 * @param string $message What failed.
	 * @param string $stage   The diagnostic stage.
	 *
	 * @return PdfAnonymisationException The refusal to throw.
	 */
	private static function internalError(string $message, string $stage): PdfAnonymisationException {
		return new PdfAnonymisationException(
			reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
			message: $message,
			diagnostic: ['stage' => $stage]
		);
	}//end internalError()

	/**
	 * Replace the substitution map's needles in every content stream.
	 *
	 * @param PDFDoc $doc The loaded document, mutated in place.
	 * @param array<string, string> $substitutions Map: entity-text => placeholder, longest first.
	 *
	 * @return array<string, mixed> SAPP's replacement statistics.
	 *
	 * @throws PdfAnonymisationException When SAPP raises during replacement.
	 */
	private function replaceText(PDFDoc $doc, array $substitutions): array {
		try {
			return $doc->replace_text_in_document(substitutions: $substitutions);
		} catch (Throwable $e) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'SAPP replace_text_in_document raised an exception',
				diagnostic: ['stage' => 'replace'],
				previous: $e
			);
		}
	}//end replaceText()

	/**
	 * Serialise the document with rebuild=true per the SAPP contract.
	 *
	 * Incremental mode produces an unopenable PDF once _pdf_objects is
	 * populated by replace_text_in_document. `to_pdf_file_s()` is the
	 * string-returning sibling of `to_pdf_file_b()` (calls `get_raw()` on the
	 * underlying Buffer); `Buffer::__toString()` returns a `debug_var()`
	 * dump, NOT the raw bytes.
	 *
	 * @param PDFDoc $doc The replaced document.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When SAPP returns nothing.
	 */
	private function serialise(PDFDoc $doc): string {
		$serialised = $doc->to_pdf_file_s(rebuild: true);
		if ($serialised === false || $serialised === '') {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'SAPP to_pdf_file_s returned false/empty',
				diagnostic: ['stage' => 'serialise']
			);
		}

		return $serialised;
	}//end serialise()

	/**
	 * Re-extract the output PDF via smalot/pdfparser and return the
	 * substitution-map keys that survive in it.
	 *
	 * Best-effort in both modes (pdf-anonymisation spec): residual entity
	 * text is logged as a PII-free warning and returned, and the caller still
	 * writes the file. When the parser cannot re-read the output, nothing can
	 * be checked: a lenient run logs that and returns an empty list, a strict
	 * run throws `REASON_VALIDATION_FAILED` so no unchecked file is written.
	 *
	 * @param SerialisedPdf $output The serialised output PDF bytes and SAPP's
	 *                              replace stats (kept in the diagnostic
	 *                              surface for ops review).
	 * @param RedactionPlan $plan   The original substitution map, and the
	 *                              policy: strict (the entity-anonymisation
	 *                              flow) refuses an output the parser cannot
	 *                              re-read; lenient (ad-hoc replace) returns
	 *                              it unchecked with a logged warning.
	 *
	 * @return string[] The substitution-map keys found in the output.
	 *
	 * @throws PdfAnonymisationException When the plan is strict and the output cannot be re-read.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function validateOutput(SerialisedPdf $output, RedactionPlan $plan): array {
		$extracted = $this->reExtract(output: $output);
		if ($extracted === null) {
			$this->refuseUncheckedOutputWhenStrict(plan: $plan, output: $output);
			return [];
		}

		$text = new ExtractedText(raw: $extracted, normalised: $this->normaliseHaystack(extracted: $extracted));
		$residual = $this->findResidualNeedles(text: $text, substitutions: $plan->substitutions);
		if (count($residual) > 0) {
			$this->logResidual(residualCount: count($residual), replaceStats: $output->replaceStats);
		}

		// Best-effort: the anonymisation flow writes the output and surfaces
		// the residual entities so the operator can iterate (manual
		// entities, skip unselected occurrences). Logs stay PII-free per
		// ADR-005; the authenticated anonymise response carries the values
		// for the review UI.
		return $residual;
	}//end validateOutput()

	/**
	 * Whitespace-normalise the re-extracted haystack.
	 *
	 * Entity text that the PDF splits across line breaks ("14 mei\n2026") is
	 * still detected — smalot re-extraction inserts the line structure, but
	 * the entity is semantically present either way. Needles get the same
	 * treatment so both sides compare in collapsed-space form.
	 *
	 * `preg_replace` with the /u modifier returns NULL on invalid UTF-8
	 * (PREG_BAD_UTF8_ERROR) — a realistic mode here, since the encoding gaps
	 * SAPP tracks (font_encoding_misses, cid_split_mismatch,
	 * encoding_dict_unhandled) make smalot emit raw font-encoded bytes. A
	 * silent ""-fallback would make every probe miss and strict mode pass
	 * unaudited output — the documents most at risk of residual PII are
	 * exactly the ones that would slip through. Both modes fall back to the
	 * un-normalised haystack instead, which keeps the pre-normalisation
	 * detection coverage.
	 *
	 * @param string $extracted Re-extracted output text.
	 *
	 * @return string The normalised haystack, or $extracted when normalisation fails.
	 */
	private function normaliseHaystack(string $extracted): string {
		$normalisedExtracted = preg_replace('/\s+/u', ' ', $extracted);
		if ($normalisedExtracted === null) {
			$this->logger->warning(
				message: '[PdfTextReplacer] Haystack normalisation failed — falling back to un-normalised extraction',
				context: [
					'stage' => 'validate.normalise',
					'preg_error' => preg_last_error_msg(),
				]
			);
			return $extracted;
		}

		return $normalisedExtracted;
	}//end normaliseHaystack()

	/**
	 * Collect the substitution-map keys still present in the output.
	 *
	 * @param ExtractedText $text          The re-extracted output text.
	 * @param array         $substitutions The original substitution map.
	 *
	 * @return string[] The residual needles, in substitution order.
	 *
	 * @phpstan-param array<string, string> $substitutions
	 * @psalm-param   array<string, string> $substitutions
	 */
	private function findResidualNeedles(ExtractedText $text, array $substitutions): array {
		$residual = [];
		foreach (array_keys($substitutions) as $needleIndex => $needle) {
			$rawNeedle = (string)$needle;
			if ($rawNeedle === '') {
				continue;
			}

			if ($text->holds(rawNeedle: $rawNeedle, normalisedNeedle: $this->normaliseNeedle(needleIndex: $needleIndex, rawNeedle: $rawNeedle)) === true) {
				$residual[] = $rawNeedle;
			}
		}

		return $residual;
	}//end findResidualNeedles()

	/**
	 * Whitespace-normalise one needle.
	 *
	 * An invalid-UTF-8 needle is NOT silently skipped — that would hide a
	 * residual it should have flagged. It returns null so the raw bytes are
	 * probed instead, and the degradation is logged structurally (needle
	 * index only, never the needle text — ADR-005).
	 *
	 * @param int    $needleIndex Position of the needle in the map.
	 * @param string $rawNeedle   The needle as given.
	 *
	 * @return string|null The normalised needle, or null when normalisation failed.
	 */
	private function normaliseNeedle(int $needleIndex, string $rawNeedle): ?string {
		$normalisedNeedle = preg_replace('/\s+/u', ' ', $rawNeedle);
		if ($normalisedNeedle === null) {
			$this->logger->warning(
				message: '[PdfTextReplacer] Needle normalisation failed — probing raw bytes',
				context: [
					'stage' => 'validate.normalise',
					'needle_index' => $needleIndex,
					'preg_error' => preg_last_error_msg(),
				]
			);
		}

		return $normalisedNeedle;
	}//end normaliseNeedle()

	/**
	 * Log the PII-free residual warning.
	 *
	 * PII-redacted log line per ADR-005. NEVER include the residual entity
	 * text in logs — only the count + structural counters. The audit trail
	 * (per ADR-022) handles the values.
	 *
	 * @param int   $residualCount Number of residual needles.
	 * @param array $replaceStats  Stats returned by SAPP's replace API.
	 *
	 * @return void
	 *
	 * @phpstan-param array<string, mixed> $replaceStats
	 * @psalm-param   array<string, mixed> $replaceStats
	 */
	private function logResidual(int $residualCount, array $replaceStats): void {
		$this->logger->warning(
			message: '[PdfTextReplacer] Partial anonymisation — residual entity text in output',
			context: ['stage' => 'validate.assert', 'residual_count' => $residualCount] + self::replaceStatsContext(replaceStats: $replaceStats)
		);
	}//end logResidual()

	/**
	 * The replace stats as log context: the stream counters and the size of each miss list.
	 *
	 * @param array<string, mixed> $replaceStats The stats from the replace step.
	 *
	 * @return array<string, int|null> The context entries.
	 */
	private static function replaceStatsContext(array $replaceStats): array {
		return [
			'streams_scanned' => ($replaceStats['streams_scanned'] ?? null),
			'streams_modified' => ($replaceStats['streams_modified'] ?? null),
			'tj_arrays_modified' => ($replaceStats['tj_arrays_modified'] ?? null),
			'subset_font_fallbacks_used' => ($replaceStats['subset_font_fallbacks_used'] ?? null),
			'font_encoding_misses' => count(($replaceStats['font_encoding_misses'] ?? [])),
			'cid_split_mismatch' => count(($replaceStats['cid_split_mismatch'] ?? [])),
			'encoding_dict_unhandled' => count(($replaceStats['encoding_dict_unhandled'] ?? [])),
			'contents_array_pages' => count(($replaceStats['contents_array_pages'] ?? [])),
			'rejected_substitutions' => count(($replaceStats['rejected_substitutions'] ?? [])),
		];
	}//end replaceStatsContext()

	/**
	 * Re-extract the text of the output PDF for the residual check.
	 *
	 * A parser failure is logged structurally (no document or needle text).
	 *
	 * @param SerialisedPdf $output Serialised output PDF bytes and SAPP's replace stats.
	 *
	 * @return string|null The extracted text, or null when the parser cannot read the output.
	 */
	private function reExtract(SerialisedPdf $output): ?string {
		try {
			return $this->pdfExtractor->extractText(pdfBytes: $output->bytes);
		} catch (Throwable $e) {
			$this->logReExtractSkipped(error: $e, output: $output);
			return null;
		}
	}//end reExtract()

	/**
	 * Log that the output could not be re-extracted, so validation was skipped.
	 *
	 * @param Throwable     $error  The parser failure.
	 * @param SerialisedPdf $output The serialised output and its replace stats.
	 *
	 * @return void
	 */
	private function logReExtractSkipped(Throwable $error, SerialisedPdf $output): void {
		$this->logger->warning(
			message: '[PdfTextReplacer] Post-replace re-extraction skipped — smalot/pdfparser could not parse SAPP output',
			context: [
				'stage' => 'validate.extract',
				'parser_exception' => get_class($error),
				'output_bytes' => strlen($output->bytes),
				'streams_scanned' => ($output->replaceStats['streams_scanned'] ?? null),
				'streams_modified' => ($output->replaceStats['streams_modified'] ?? null),
			]
		);
	}//end logReExtractSkipped()

	/**
	 * Refuse an output whose residual check could not run, in a strict run.
	 *
	 * A strict run (entity anonymisation) must not write an `_anonymized`
	 * file nobody could check. The refusal carries counts only.
	 *
	 * @param RedactionPlan $plan   The plan of this run; only a strict plan refuses.
	 * @param SerialisedPdf $output Serialised output PDF bytes.
	 *
	 * @return void
	 *
	 * @throws PdfAnonymisationException When the plan is strict.
	 */
	private function refuseUncheckedOutputWhenStrict(RedactionPlan $plan, SerialisedPdf $output): void {
		if ($plan->strict === false) {
			return;
		}

		throw new PdfAnonymisationException(
			reason: PdfAnonymisationException::REASON_VALIDATION_FAILED,
			message: 'PDF anonymisation refused: the output could not be re-read to check for entity text, so no file was written',
			diagnostic: [
				'stage' => 'validate.extract',
				'output_bytes' => strlen($output->bytes),
			]
		);
	}//end refuseUncheckedOutputWhenStrict()

	/**
	 * Collapse adjacent duplicate placeholders in a freshly-substituted text.
	 *
	 * Substitution maps with variant entries (e.g. ["Jan Jansen", "Jansen",
	 * "Jan"] all → "[PERSON: 7]") can produce strings like
	 * `"[PERSON: 7] [PERSON: 7]"` when adjacent variants both matched.
	 * This helper folds runs separated by ANY whitespace, hyphens, or
	 * underscores into a single placeholder.
	 *
	 * Operates on plain UTF-8 strings — callers MAY apply it to a
	 * `smalot/pdfparser` extraction for display, but the SAPP-side
	 * mutation already runs through the same logic at byte level so
	 * the on-disk PDF reflects the collapsed form too.
	 *
	 * @param string $text Input UTF-8 text containing zero or more placeholders.
	 *
	 * @return string Text with adjacent identical placeholders collapsed.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-the-placeholder-carries-the-exception-ground-where-it-applies-req-pis-011
	 */
	public static function collapseAdjacentDuplicatePlaceholders(string $text): string {
		// Match `[TYPE: id]` followed by ([ \t\n\r_-]+ + same `[TYPE: id]`) one or more times.
		// The backreference \\1 forces the two placeholders to be identical.
		// PHP_INT_MAX iterations is the natural fixed-point: collapses runs of
		// 2, 3, 4, ... duplicates down to one.
		// A placeholder carrying exception grounds (`[TYPE: id; 5.1.2e]`) is
		// matched whole, so only identical grounds collapse (REQ-PIS-011).
		$pattern = '/(\[[A-Z][A-Z_]*: [A-Za-z0-9_-]+(?:; [^\[\]\r\n]+)?\])(?:[ \t\n\r_\-]+\1)+/u';

		$result = preg_replace(pattern: $pattern, replacement: '$1', subject: $text);

		// On PCRE failure (compile error / limit hit) `preg_replace`
		// returns null. Fall back to the original — adjacent-duplicate
		// collapse is a cosmetic post-pass; the validation gate already
		// ensured the underlying PDF is correct.
		return $result ?? $text;
	}//end collapseAdjacentDuplicatePlaceholders()

	/**
	 * Build the `structurePreservation` block for the empty-substitutions
	 * no-op path (REQ-ORTPR-005): output bytes are identical to the input,
	 * so `tagCountAfter` trivially equals `tagCountBefore` and nothing was
	 * modified.
	 *
	 * @param string $pdfBytes The (unchanged) input bytes.
	 * @param bool|null $preserveStructure Caller-supplied tri-state option.
	 *
	 * @return StructurePreservation The result block for this no-op run.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 */
	private function measureNoOnStructurePreservation(string $pdfBytes, ?bool $preserveStructure): StructurePreservation {
		$tagCountBefore = $this->structElementCount(pdfBytes: $pdfBytes);
		$measurement    = new StructureMeasurement(
			rawOption: $preserveStructure,
			tagCountBefore: $tagCountBefore,
			tagCountAfter: $tagCountBefore,
			structureIntactAfter: true
		);

		return $measurement->attest(streamsModified: 0);
	}//end measureNoOpStructurePreservation()

	/**
	 * The structure elements of an unmodified PDF; 0 when it cannot be loaded or inspected.
	 *
	 * @param string $pdfBytes The PDF.
	 *
	 * @return int The element count.
	 */
	private function structElementCount(string $pdfBytes): int {
		try {
			$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
			if ($doc !== false) {
				return $this->structureInspector->countStructElements(doc: $doc);
			}
		} catch (Throwable $e) {
			// Measurement-only failure on a no-op call: fall back to 0
			// rather than letting an inspection error mask the (successful)
			// no-op — the caller still gets $pdfBytes back unchanged.
			return 0;
		}

		return 0;
	}//end structElementCount()

	/**
	 * Strip the /Info dictionary and XMP metadata from PDF bytes.
	 *
	 * Fails closed: when the PDF library cannot reparse or reserialise the
	 * bytes, the unsanitised input (which still carries the original
	 * document metadata) is never returned.
	 *
	 * @param string            $pdfBytes PDF bytes, typically the output of {@see replaceInPdf()}.
	 * @param MetadataMask|null $mask     An anonymisation run's substitution map: descriptive fields are masked, not stripped.
	 *
	 * @return string The re-serialised PDF without document metadata.
	 *
	 * @throws PdfAnonymisationException When the bytes cannot be reparsed or the serialised result is empty.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 */
	public function sanitizeMetadata(string $pdfBytes, ?MetadataMask $mask = null): string {
		$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
		if ($doc === false) {
			throw self::internalError(message: 'SAPP failed to reparse replaced PDF for metadata sanitisation', stage: 'sanitize.reparse');
		}

		(new PdfMetadataSanitizer(logger: $this->logger))->sanitize(doc: $doc, mask: $mask);
		$serialised = $doc->to_pdf_file_s(rebuild: true);
		if ($serialised === false || $serialised === '') {
			throw self::internalError(message: 'SAPP serialise after metadata sanitisation returned empty', stage: 'sanitize.serialise');
		}

		return $serialised;
	}//end sanitizeMetadata()
}//end class
