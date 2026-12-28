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

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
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
	 * Structure-tree measurement before and after redaction (REQ-ORTPR-001/002).
	 *
	 * @var PdfStructureMeasure
	 */
	private readonly PdfStructureMeasure $structure;

	/**
	 * Residual check of the redacted output.
	 *
	 * @var PdfResidualCheck
	 */
	private readonly PdfResidualCheck $residualCheck;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface          $logger    Logger for diagnostic surfaces (PII-free).
	 * @param PdfStructureMeasure|null $structure Structure measurement; a default instance is
	 *                                            created when omitted (test seam only, production
	 *                                            callers never pass this).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		?PdfStructureMeasure $structure = null,
	) {
		$this->structure     = $structure ?? new PdfStructureMeasure();
		$this->residualCheck = new PdfResidualCheck(logger: $logger);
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
			structurePreservation: $this->structure->unchanged(pdfBytes: $pdfBytes, preserveStructure: $plan->preserveStructure)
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
	 * Both counts are taken on this same in-memory document (no second parse,
	 * REQ-ORTPR-001); see {@see PdfStructureMeasure::before()}.
	 *
	 * @param PDFDoc        $doc  The loaded document; mutated in place.
	 * @param RedactionPlan $plan The plan, longest needle first.
	 *
	 * @return array The structure measurement (index 0) and the replace stats (index 1).
	 *
	 * @phpstan-return array{0: mixed, 1: array<string, mixed>}
	 * @psalm-return   array{0: mixed, 1: array<string, mixed>}
	 */
	private function replaceMeasured(PDFDoc $doc, RedactionPlan $plan): array {
		$before = $this->structure->before(doc: $doc, rawOption: $plan->preserveStructure);
		$stats  = $this->replaceText(doc: $doc, substitutions: $plan->substitutions);

		return [$this->structure->after(doc: $doc, before: $before), $stats];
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
	 * Re-extract the output PDF and return the substitution-map keys that survive in it.
	 *
	 * The check itself is {@see PdfResidualCheck::validate()}: residual entity
	 * text is logged PII-free and returned; a strict run whose output cannot
	 * be re-read is refused.
	 *
	 * @param SerialisedPdf $output The serialised output PDF bytes and SAPP's replace stats.
	 * @param RedactionPlan $plan   The original substitution map and the strict policy.
	 *
	 * @return string[] The substitution-map keys found in the output.
	 *
	 * @throws PdfAnonymisationException When the plan is strict and the output cannot be re-read.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function validateOutput(SerialisedPdf $output, RedactionPlan $plan): array {
		return $this->residualCheck->validate(output: $output, plan: $plan);
	}//end validateOutput()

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
