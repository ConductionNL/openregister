<?php

/**
 * PdfResidualValidator
 *
 * Re-reads an anonymised PDF and reports the substitution-map keys that
 * survive in its text: the residual check of the anonymisation pipeline.
 * Split from PdfTextReplacer so the replacer stays under phpmd's coupling
 * limit; the behaviour is unchanged.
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

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Checks a serialised anonymisation output for residual entity text.
 *
 * Re-extracts the output via `smalot/pdfparser`, logs a PII-free warning
 * when substitution-map keys remain and returns them. A strict plan whose
 * output cannot be re-read is refused; a lenient one returns it unchecked.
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
class PdfResidualValidator {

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
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
		$this->pdfExtractor = new PdfExtractor(logger: $logger);
	}//end __construct()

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
}//end class
