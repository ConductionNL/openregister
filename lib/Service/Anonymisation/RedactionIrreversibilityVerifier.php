<?php

/**
 * OpenRegister RedactionIrreversibilityVerifier
 *
 * Verifies that a written anonymised copy cannot be read back (REQ-RRS-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;


/**
 * Checks the bytes actually written for every way a redacted value survives.
 *
 * Carried over from filinq's verifier (REQ-RWB-01) with its seven routes and
 * three verdicts, plus readers for the package formats the engine writes.
 *
 * - An unchecked route is a failure, not a pass: `clean` needs every route
 *   in {@see RedactionLeakRoute::ALL} examined.
 * - An unreadable file is not a clean file: bytes the mode's reader cannot
 *   parse, an empty file, an unknown output mode or an empty list of values
 *   give `unverifiable`.
 * - A finding names the route and how many values were found on it, never a
 *   value, so a result can be logged and returned as it is.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
 */
class RedactionIrreversibilityVerifier {

	/**
	 * Every route was examined and nothing was found.
	 */
	public const CLEAN = 'clean';

	/**
	 * At least one redacted value is still recoverable.
	 */
	public const LEAKING = 'leaking';

	/**
	 * The bytes could not be examined, so nothing is known.
	 */
	public const UNVERIFIABLE = 'unverifiable';

	/**
	 * Values shorter than this are not searched: they match almost any file,
	 * and a verification that always fails is switched off within a week.
	 */
	private const MIN_VALUE_LENGTH = 3;

	/**
	 * Verify one written copy against every leak route.
	 *
	 * @param string       $bytes          The produced file, exactly as written.
	 * @param list<string> $redactedValues The values that must not be recoverable.
	 * @param string       $outputMode     The mode that produced it ({@see RedactionOutputMode}).
	 *
	 * @return array<string, mixed> `verdict`, `outputMode`, `routesChecked`, `findings` (route, description, count),
	 *                              `mayBePublished`, and `reason` when unverifiable.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 */
	public function verify(string $bytes, array $redactedValues, string $outputMode): array {
		$needles = $this->needles(values: $redactedValues);
		if (trim($bytes) === '') {
			return $this->unverifiable(outputMode: $outputMode, why: 'the written copy is empty, so nothing could be examined');
		}

		if ($needles === []) {
			// Verifying against nothing would pass every document, including
			// one where the redaction never ran.
			return $this->unverifiable(outputMode: $outputMode, why: 'no redacted values were supplied, so there was nothing to look for');
		}

		$regions = $this->regionsFor(bytes: $bytes, outputMode: $outputMode);
		if ($regions === null) {
			return $this->unreadable(outputMode: $outputMode);
		}

		return $this->resultFor(examined: $this->examine(regions: $regions, needles: $needles), outputMode: $outputMode);
	}//end verify()

	/**
	 * The result for a copy its mode's reader could not parse, or whose mode is unknown.
	 *
	 * @param string $outputMode The mode.
	 *
	 * @return array<string, mixed> The unverifiable result.
	 */
	private function unreadable(string $outputMode): array {
		$readAs = $outputMode;
		if ($readAs === '') {
			$readAs = 'any known output mode';
		}

		return $this->unverifiable(outputMode: $outputMode, why: sprintf('the written copy could not be read as %s', $readAs));
	}//end unreadable()

	/**
	 * Whether a verification result permits publication.
	 *
	 * Callers ask this rather than compare the verdict, because the two
	 * states that must not publish are `leaking` and `unverifiable`.
	 *
	 * @param array<string, mixed> $result The verification result.
	 *
	 * @return bool True only when the copy was examined and found clean.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 */
	public function mayBePublished(array $result): bool {
		return (($result['verdict'] ?? '') === self::CLEAN && ($result['mayBePublished'] ?? false) === true);
	}//end mayBePublished()

	/**
	 * Fold in values the writer itself found still in the copy.
	 *
	 * A writer that re-reads its output (the PDF replacer extracts the text
	 * layer again) can see a value the byte scan cannot, such as text in an
	 * OCR layer drawn with a glyphless CID font. A copy with such a value is
	 * leaking whatever the scan said, so it can never pass as clean.
	 *
	 * @param array<string, mixed> $result        A result of {@see verify()}.
	 * @param int                  $residualCount How many values the writer found left in the copy.
	 *
	 * @return array<string, mixed> The result, leaking when any value was left.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 */
	public function withResiduals(array $result, int $residualCount): array {
		if ($residualCount <= 0) {
			return $result;
		}

		$findings = array_filter((array)($result['findings'] ?? []), 'is_array');
		$others   = array_filter($findings, static fn (array $finding): bool => ($finding['route'] ?? '') !== RedactionLeakRoute::TEXT_UNDER_MARK);
		$textCount = $this->largestCount(findings: array_diff_key($findings, $others), atLeast: $residualCount);

		return [
			'verdict' => self::LEAKING,
			'outputMode' => ($result['outputMode'] ?? ''),
			'routesChecked' => $this->routesWithTextUnderMark(routes: ($result['routesChecked'] ?? [])),
			'findings' => [$this->textUnderMarkFinding(count: $textCount), ...array_values($others)],
			'mayBePublished' => false,
		];
	}//end withResiduals()

	/**
	 * The largest count among findings, and never less than a floor.
	 *
	 * @param array<array-key, array<string, mixed>> $findings The findings.
	 * @param int                                    $atLeast  The floor.
	 *
	 * @return int The largest count.
	 */
	private function largestCount(array $findings, int $atLeast): int {
		$counts = array_map(static fn (array $finding): int => (int)($finding['count'] ?? 0), array_values($findings));
		return max([$atLeast, ...$counts]);
	}//end largestCount()

	/**
	 * The finding for values left as text under a mark.
	 *
	 * @param int $count How many values were left.
	 *
	 * @return array{route: string, description: string, count: int} The finding.
	 */
	private function textUnderMarkFinding(int $count): array {
		return [
			'route' => RedactionLeakRoute::TEXT_UNDER_MARK,
			'description' => RedactionLeakRoute::DESCRIPTIONS[RedactionLeakRoute::TEXT_UNDER_MARK],
			'count' => $count,
		];
	}//end textUnderMarkFinding()

	/**
	 * The checked routes of a result, with the text-under-mark route added once.
	 *
	 * @param mixed $routes The result's `routesChecked`; anything but an array counts as none.
	 *
	 * @return array<int, mixed> The routes, ending in TEXT_UNDER_MARK when it was not there yet.
	 */
	private function routesWithTextUnderMark(mixed $routes): array {
		if (is_array($routes) === false) {
			$routes = [];
		}

		if (in_array(RedactionLeakRoute::TEXT_UNDER_MARK, $routes, true) === false) {
			$routes[] = RedactionLeakRoute::TEXT_UNDER_MARK;
		}

		return $routes;
	}//end routesWithTextUnderMark()

	/**
	 * The regions of the copy, read by its mode's reader.
	 *
	 * @param string $bytes      The produced file.
	 * @param string $outputMode The mode.
	 *
	 * @return array<string, string>|null The regions, or null when unreadable or the mode is unknown.
	 */
	private function regionsFor(string $bytes, string $outputMode): ?array {
		$reader = (RedactionOutputMode::READERS[$outputMode] ?? null);
		if ($reader === RedactionOutputMode::READER_PDF) {
			return (new RedactionPdfRouteReader())->regions(bytes: $bytes);
		}

		if ($reader === RedactionOutputMode::READER_PACKAGE) {
			return (new RedactionPackageRouteReader())->regions(bytes: $bytes);
		}

		if ($reader === RedactionOutputMode::READER_TEXT) {
			// Plain text has no structure to hide anything in: every other
			// route is examined and empty.
			$regions = array_fill_keys(RedactionLeakRoute::ALL, '');
			$regions[RedactionLeakRoute::TEXT_UNDER_MARK] = strtolower($bytes);
			return $regions;
		}

		return null;
	}//end regionsFor()

	/**
	 * Examine every route that could be examined, in order.
	 *
	 * @param array<string, string>       $regions The region of each route.
	 * @param array<string, list<string>> $needles Each value's search forms.
	 *
	 * @return array{checked: list<string>, findings: list<array{route: string, description: string, count: int}>}
	 *         The routes examined and the findings on them.
	 */
	private function examine(array $regions, array $needles): array {
		return [
			'checked' => array_values(array_intersect(RedactionLeakRoute::ALL, array_keys($regions))),
			'findings' => $this->findingsOn(regions: $regions, needles: $needles),
		];
	}//end examine()

	/**
	 * The verdict on an examined copy.
	 *
	 * @param array<string, list<mixed>> $examined   The routes examined (`checked`) and the findings on them (`findings`).
	 * @param string                     $outputMode The mode.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function resultFor(array $examined, string $outputMode): array {
		$checked  = $examined['checked'];
		$findings = $examined['findings'];
		if ($findings === [] && count($checked) < count(RedactionLeakRoute::ALL)) {
			return $this->partlyExamined(checked: $checked, outputMode: $outputMode);
		}

		$clean = ($findings === []);
		return [
			'verdict' => $this->verdictFor(clean: $clean),
			'outputMode' => $outputMode,
			'routesChecked' => $checked,
			'findings' => $findings,
			'mayBePublished' => $clean,
		];
	}//end resultFor()

	/**
	 * The result for a copy on which nothing was found but not every route could be examined.
	 *
	 * @param list<string> $checked    The routes that were examined.
	 * @param string       $outputMode The mode.
	 *
	 * @return array<string, mixed> The unverifiable result, naming the routes left unexamined.
	 */
	private function partlyExamined(array $checked, string $outputMode): array {
		$unchecked = array_values(array_diff(RedactionLeakRoute::ALL, $checked));
		$result    = $this->unverifiable(outputMode: $outputMode, why: 'not every route could be examined: ' . implode(', ', $unchecked));
		$result['routesChecked'] = $checked;
		return $result;
	}//end partlyExamined()

	/**
	 * A finding for every examined route on which a value was found, in route order.
	 *
	 * @param array<string, string>       $regions The region of each route that could be examined.
	 * @param array<string, list<string>> $needles Each value's search forms.
	 *
	 * @return list<array{route: string, description: string, count: int}> The findings.
	 */
	private function findingsOn(array $regions, array $needles): array {
		$findings = [];
		foreach (array_intersect(RedactionLeakRoute::ALL, array_keys($regions)) as $route) {
			$count = $this->countFound(haystack: $regions[$route], needles: $needles);
			if ($count > 0) {
				$findings[] = ['route' => $route, 'description' => RedactionLeakRoute::DESCRIPTIONS[$route], 'count' => $count];
			}
		}

		return $findings;
	}//end findingsOn()

	/**
	 * The verdict of a fully examined copy.
	 *
	 * @param bool $clean Whether nothing was found.
	 *
	 * @return string CLEAN or LEAKING.
	 */
	private function verdictFor(bool $clean): string {
		if ($clean === true) {
			return self::CLEAN;
		}

		return self::LEAKING;
	}//end verdictFor()

	/**
	 * How many of the values appear in a region.
	 *
	 * @param string                      $haystack The lower-cased region.
	 * @param array<string, list<string>> $needles  Each value's search forms.
	 *
	 * @return int The number of values found.
	 */
	private function countFound(string $haystack, array $needles): int {
		if ($haystack === '') {
			return 0;
		}

		$count = 0;
		foreach ($needles as $forms) {
			foreach ($forms as $form) {
				if (str_contains($haystack, $form) === true) {
					$count++;
					break;
				}
			}
		}

		return $count;
	}//end countFound()

	/**
	 * The values to look for: lower-cased, with their XML-escaped form, and
	 * without the trivially short.
	 *
	 * @param array<array-key, mixed> $values The redacted values.
	 *
	 * @return array<string, list<string>> Each value's search forms.
	 */
	private function needles(array $values): array {
		$needles = [];
		foreach ($values as $value) {
			if (is_scalar($value) === false) {
				continue;
			}

			$text = strtolower(trim((string) $value));
			if (strlen($text) < self::MIN_VALUE_LENGTH) {
				continue;
			}

			$needles[$text] = array_values(array_unique([$text, htmlspecialchars($text, (ENT_QUOTES | ENT_XML1), 'UTF-8')]));
		}

		return $needles;
	}//end needles()

	/**
	 * A result that says nothing is known, and why.
	 *
	 * @param string $outputMode The mode.
	 * @param string $why        The reason, in words.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function unverifiable(string $outputMode, string $why): array {
		return [
			'verdict' => self::UNVERIFIABLE,
			'outputMode' => $outputMode,
			'routesChecked' => [],
			'findings' => [],
			'mayBePublished' => false,
			'reason' => $why,
		];
	}//end unverifiable()
}//end class
