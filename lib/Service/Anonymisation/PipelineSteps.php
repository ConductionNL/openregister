<?php

/**
 * The content-altering steps of the anonymisation pipeline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;


/**
 * Every step that changes a document's content, the file types it applies
 * to, and the outcome of each step in one run.
 *
 * A new step is added here. Which class does each step is the file pipeline's
 * own knowledge, kept by the Files area's PipelineStepImplementers; the unit
 * suite fails for a sanitiser class that has no entry there.
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
 */
final class PipelineSteps {
	public const ANONYMISER = 'anonymiser';
	public const PDF_TEXT_REPLACER = 'pdf-text-replacer';
	public const PDF_METADATA_SANITISER = 'pdf-metadata-sanitiser';
	public const DOCX_SANITISER = 'docx-sanitiser';
	public const ODT_SANITISER = 'odt-sanitiser';
	public const XLSX_SANITISER = 'xlsx-sanitiser';
	public const PPTX_SANITISER = 'pptx-sanitiser';
	public const IMAGE_BURNER = 'image-burner';

	/**
	 * The standalone image types the image steps apply to; the image redaction seam detects these.
	 *
	 * @var list<string>
	 */
	public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/tiff', 'image/webp'];

	public const OUTCOME_RAN = 'ran';
	public const OUTCOME_SKIPPED = 'skipped';
	public const OUTCOME_NOT_APPLICABLE = 'not-applicable';

	/**
	 * The steps in pipeline order, read once per process from pipeline-steps.json beside this
	 * class: label and the MIME types each applies to (null: every type).
	 *
	 * @var array<string, array{label: string, mimeTypes: list<string>|null}>|null
	 */
	private static ?array $steps = null;

	/**
	 * The step ids, in pipeline order.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
	 */
	public function ids(): array {
		return array_keys(self::steps());
	}//end ids()

	/**
	 * A step's label.
	 *
	 * @param string $step The step id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
	 */
	public function label(string $step): string {
		return self::steps()[$step]['label'] ?? $step;
	}//end label()

	/**
	 * The MIME types a step applies to; null for every type.
	 *
	 * @param string $step The step id.
	 *
	 * @return list<string>|null
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
	 */
	public function mimeTypes(string $step): ?array {
		return self::steps()[$step]['mimeTypes'] ?? null;
	}//end mimeTypes()

	/**
	 * The outcome of every step in one run.
	 *
	 * A step that does not apply to the file type is `not-applicable`; one
	 * that applies and ran is `ran`; one that applies and did not run is
	 * `skipped`, with the reason.
	 *
	 * @param list<string> $ran      The steps that ran.
	 * @param string       $mimeType The file's MIME type.
	 *
	 * @return array<string, array{outcome: string, reason?: string}>
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
	 */
	public function outcomes(array $ran, string $mimeType): array {
		$outcomes = [];
		foreach (self::steps() as $step => $definition) {
			if ($definition['mimeTypes'] !== null && in_array($mimeType, $definition['mimeTypes'], true) === false) {
				$outcomes[$step] = ['outcome' => self::OUTCOME_NOT_APPLICABLE];
				continue;
			}

			if (in_array($step, $ran, true) === true) {
				$outcomes[$step] = ['outcome' => self::OUTCOME_RAN];
				continue;
			}

			$outcomes[$step] = ['outcome' => self::OUTCOME_SKIPPED, 'reason' => 'the step did not run for this file'];
		}

		return $outcomes;
	}//end outcomes()

	/**
	 * The steps in pipeline order.
	 *
	 * @return array<string, array{label: string, mimeTypes: list<string>|null}> The steps by id.
	 */
	private static function steps(): array {
		if (self::$steps === null) {
			self::$steps = json_decode((string) file_get_contents(__DIR__.'/pipeline-steps.json'), true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$steps;
	}//end steps()
}//end class
