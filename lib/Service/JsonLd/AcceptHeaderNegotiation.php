<?php

/**
 * AcceptHeaderNegotiation: whether an `Accept` header prefers one media type.
 *
 * Split from JsonLdSerializer, which asks it whether a request wants JSON-LD.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * Reads the media ranges of an `Accept` header and decides whether one media
 * type is the highest-weighted match: highest `q` wins, ties go to the more
 * specific range, and the earlier range wins a full tie.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class AcceptHeaderNegotiation {

	/**
	 * Whether a media type is the highest-weighted range of an `Accept` header.
	 *
	 * False for an empty header, for a header whose best range is another type or
	 * a wildcard (`*` / `application/*`), and for a best range with `q=0`.
	 *
	 * @param string $accept    The raw `Accept` header.
	 * @param string $mediaType The lower-cased media type asked about.
	 *
	 * @return bool True when the header prefers that media type.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function prefers(string $accept, string $mediaType): bool {
		if ($accept === '') {
			return false;
		}

		$best = ['type' => null, 'q' => -1.0, 'rank' => -1];
		foreach ($this->acceptCandidates(accept: $accept) as $candidate) {
			if ($this->outranks(candidate: $candidate, best: $best) === true) {
				$best = $candidate;
			}
		}

		return $best['type'] === $mediaType && $best['q'] > 0.0;
	}//end prefers()

	/**
	 * Parse the non-empty media ranges of an `Accept` header, in header order.
	 *
	 * @param string $accept The raw `Accept` header.
	 *
	 * @return array<int, array{type: string, q: float, rank: int}> The parsed media ranges.
	 */
	private function acceptCandidates(string $accept): array {
		$candidates = [];
		foreach (explode(',', $accept) as $part) {
			$candidate = $this->parseAcceptPart(part: $part);
			if ($candidate !== null) {
				$candidates[] = $candidate;
			}
		}

		return $candidates;
	}//end acceptCandidates()

	/**
	 * Parse one media range of an `Accept` header.
	 *
	 * @param string $part One comma-separated part of the header.
	 *
	 * @return array{type: string, q: float, rank: int}|null The media range, or null when it names no type.
	 */
	private function parseAcceptPart(string $part): ?array {
		$segments = explode(';', trim($part));
		$type = strtolower(trim($segments[0]));
		if ($type === '') {
			return null;
		}

		return [
			'type' => $type,
			'q' => $this->qualityOf(segments: $segments),
			'rank' => $this->specificityOf(type: $type),
		];
	}//end parseAcceptPart()

	/**
	 * The `q` weight of a media range; the last `q=` parameter wins, default 1.
	 *
	 * @param array<int, string> $segments The `;`-separated segments of the range.
	 *
	 * @return float The weight.
	 */
	private function qualityOf(array $segments): float {
		$quality = 1.0;
		foreach (array_slice($segments, 1) as $paramSegment) {
			$paramSegment = trim($paramSegment);
			if (stripos($paramSegment, 'q=') === 0) {
				$quality = (float)substr($paramSegment, 2);
			}
		}

		return $quality;
	}//end qualityOf()

	/**
	 * Specificity rank: explicit type beats subtype-wildcard beats `*`/`*`.
	 *
	 * @param string $type The lower-cased media type.
	 *
	 * @return int The rank (2 explicit, 1 subtype wildcard, 0 full wildcard).
	 */
	private function specificityOf(string $type): int {
		if ($type === '*/*') {
			return 0;
		}

		if (str_ends_with($type, '/*') === true) {
			return 1;
		}

		return 2;
	}//end specificityOf()

	/**
	 * Whether a media range beats the best so far: highest q wins, ties broken
	 * by specificity, and the earlier range wins a full tie.
	 *
	 * @param array{type: string, q: float, rank: int}      $candidate The media range.
	 * @param array{type: string|null, q: float, rank: int} $best      The best range so far.
	 *
	 * @return bool True when the candidate replaces the best.
	 */
	private function outranks(array $candidate, array $best): bool {
		return $candidate['q'] > $best['q'] || ($candidate['q'] === $best['q'] && $candidate['rank'] > $best['rank']);
	}//end outranks()
}//end class
