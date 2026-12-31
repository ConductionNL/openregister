<?php

/**
 * ContentScanService — heuristic static scan of untrusted text content.
 *
 * OpenRegister's SecurityService is auth rate-limiting; it does not inspect content. Apps
 * that ingest externally-authored text (Hermiq agent skills from a hub/org, imported
 * prompts, uploaded instructions) need a shared, dependency-free way to flag the classic
 * dangerous patterns BEFORE that content is trusted — download-and-execute one-liners,
 * destructive shell, credential exfiltration, embedded secrets, and prompt-injection.
 *
 * This is a heuristic gate, not a sandbox: it raises signal for a human/review gate, it does
 * not execute or prove intent. A `dangerous` verdict means "do not auto-trust"; `suspicious`
 * means "needs a human look"; `clean` means "no known-bad pattern matched" (never "proven
 * safe"). Callers own the policy decision.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Psr\Log\LoggerInterface;

/**
 * Dependency-free heuristic content scanner for untrusted text.
 */
class ContentScanService {

	/**
	 * Verdict: no known-bad pattern matched (NOT a proof of safety).
	 *
	 * @var string
	 */
	public const SEVERITY_CLEAN = 'clean';

	/**
	 * Verdict: matched a pattern that warrants a human review before trust.
	 *
	 * @var string
	 */
	public const SEVERITY_SUSPICIOUS = 'suspicious';

	/**
	 * Verdict: matched a pattern that must not be auto-trusted.
	 *
	 * @var string
	 */
	public const SEVERITY_DANGEROUS = 'dangerous';

	/**
	 * Cap on how much content is scanned, to bound worst-case regex cost on a hostile
	 * megabyte-sized payload. Content beyond this is ignored (and flagged as truncated).
	 *
	 * @var int
	 */
	private const MAX_SCAN_BYTES = 262144;

	/**
	 * The heuristic rule table, grouped by what each group catches: a case-insensitive
	 * regex plus a category, a severity and a human-readable reason per rule, ordered
	 * dangerous-first for readability.
	 *
	 * @var string
	 */
	private const RULES_FILE = __DIR__.'/content-scan-rules.json';

	/**
	 * The rules from the data file, read once per process.
	 *
	 * @var array<int, array{pattern: string, category: string, severity: string, reason: string}>|null
	 */
	private static ?array $rules = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Scan a body of text (optionally with structured metadata) for dangerous patterns.
	 *
	 * Returns the scan report. `safe` is true only when severity is `clean`.
	 *
	 * @param string $content The primary text to scan (e.g. a skill body).
	 * @param array<string, mixed> $metadata Optional structured metadata to fold in (e.g.
	 *                                       a skill's frontmatter); scalar leaves are scanned.
	 *
	 * @return array{safe: bool, severity: string, findings: array<int, array<string, string>>, scannedBytes: int, truncated: bool}
	 */
	public function scan(string $content, array $metadata = []): array {
		$haystack = $this->haystack(content: $content, metadata: $metadata);
		$truncated = (strlen($haystack) > self::MAX_SCAN_BYTES);
		$haystack = substr($haystack, 0, self::MAX_SCAN_BYTES);

		$findings = $this->findings(normalised: $this->normalise(text: $haystack));
		$severity = $this->worstSeverity(findings: $findings);
		$this->logFlagged(severity: $severity, findings: $findings);

		return [
			'safe' => ($severity === self::SEVERITY_CLEAN),
			'severity' => $severity,
			'findings' => $findings,
			'scannedBytes' => strlen($haystack),
			'truncated' => $truncated,
		];
	}//end scan()


	/**
	 * The text to scan: the content, then the flattened metadata when there is any.
	 *
	 * @param string               $content  The primary text to scan.
	 * @param array<string, mixed> $metadata Structured metadata to fold in.
	 *
	 * @return string The untruncated text.
	 */
	private function haystack(string $content, array $metadata): string {
		$flattened = $this->flattenMetadata(metadata: $metadata);
		if ($flattened === '') {
			return $content;
		}

		return $content . "\n" . $flattened;
	}//end haystack()

	/**
	 * One finding per rule that matches the normalised text.
	 *
	 * @param string $normalised The normalised text.
	 *
	 * @return array<int, array<string, string>> The findings, in rule order.
	 */
	private function findings(string $normalised): array {
		$findings = [];
		foreach ($this->rules() as $rule) {
			if (preg_match($rule['pattern'], $normalised, $matches) !== 1) {
				continue;
			}

			$findings[] = [
				'category' => $rule['category'],
				'severity' => $rule['severity'],
				'reason' => $rule['reason'],
				'excerpt' => $this->excerpt(match: (string)($matches[0] ?? '')),
			];
		}

		return $findings;
	}//end findings()

	/**
	 * Log a scan that flagged anything.
	 *
	 * @param string                             $severity The worst severity.
	 * @param array<int, array<string, string>> $findings The findings.
	 *
	 * @return void
	 */
	private function logFlagged(string $severity, array $findings): void {
		if ($severity !== self::SEVERITY_CLEAN) {
			$this->logger->info(
				'[ContentScanService] content scan flagged patterns',
				['severity' => $severity, 'findingCount' => count($findings)]
			);
		}
	}//end logFlagged()

	/**
	 * The heuristic rule table. Each rule is a case-insensitive regex plus a category,
	 * a severity, and a human-readable reason. Ordered dangerous-first for readability;
	 * the final verdict is the worst matched severity regardless of order.
	 *
	 * @return array<int, array{pattern: string, category: string, severity: string, reason: string}>
	 */
	private function rules(): array {
		if (self::$rules === null) {
			$data        = json_decode((string) file_get_contents(self::RULES_FILE), true, 8, JSON_THROW_ON_ERROR);
			self::$rules = array_merge(...array_column($data['groups'], 'rules'));
		}

		return self::$rules;

	}//end rules()

	/**
	 * Flatten scalar leaves of a metadata array into newline-joined text for scanning.
	 *
	 * @param array<string, mixed> $metadata The structured metadata.
	 *
	 * @return string The concatenated scalar values.
	 */
	private function flattenMetadata(array $metadata): string {
		$parts = [];
		array_walk_recursive(
			$metadata,
			static function ($leaf) use (&$parts) {
				if (is_scalar($leaf) === true) {
					$parts[] = (string)$leaf;
				}
			}
		);

		return implode("\n", $parts);
	}//end flattenMetadata()

	/**
	 * Normalise text to defeat trivial obfuscation before matching: collapse runs of
	 * whitespace (so `curl   |   bash` matches) while keeping newlines as boundaries.
	 *
	 * @param string $text The raw text.
	 *
	 * @return string The normalised text.
	 */
	private function normalise(string $text): string {
		// Collapse horizontal whitespace runs to a single space; keep newlines.
		$collapsed = preg_replace('/[ \t\x0B\f]+/', ' ', $text);
		if (is_string($collapsed) === false) {
			return $text;
		}

		return $collapsed;
	}//end normalise()

	/**
	 * The worst severity across all findings (clean when there are none).
	 *
	 * @param array<int, array<string, string>> $findings The findings.
	 *
	 * @return string The worst severity.
	 */
	private function worstSeverity(array $findings): string {
		$worst = self::SEVERITY_CLEAN;
		foreach ($findings as $finding) {
			if (($finding['severity'] ?? '') === self::SEVERITY_DANGEROUS) {
				return self::SEVERITY_DANGEROUS;
			}

			if (($finding['severity'] ?? '') === self::SEVERITY_SUSPICIOUS) {
				$worst = self::SEVERITY_SUSPICIOUS;
			}
		}

		return $worst;
	}//end worstSeverity()

	/**
	 * A short, single-line, length-bounded excerpt of a matched fragment for the report.
	 *
	 * @param string $match The matched substring.
	 *
	 * @return string The sanitised excerpt.
	 */
	private function excerpt(string $match): string {
		$oneLine = preg_replace('/\s+/', ' ', trim($match));
		if (is_string($oneLine) === false) {
			$oneLine = '';
		}

		if (strlen($oneLine) > 120) {
			$oneLine = substr($oneLine, 0, 117) . '…';
		}

		return $oneLine;
	}//end excerpt()
}//end class
