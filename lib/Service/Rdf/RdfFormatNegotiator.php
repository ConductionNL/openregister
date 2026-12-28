<?php

/**
 * OpenRegister RDF format negotiator
 *
 * Picks the RDF format a request asks for: `_format` first, then `Accept` by weight.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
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

namespace OCA\OpenRegister\Service\Rdf;


use OCP\IRequest;

/**
 * Content negotiation for RDF reads (design section 4.1).
 *
 * `_format` wins when present; an unknown key throws UnknownRdfFormat. Otherwise the best `Accept` range
 * wins: highest `q`, then the more specific range, then header order; between RDF types of the same
 * weight and specificity the table order decides. When the best range is not an RDF type (`application/json`,
 * `*\/*`, `text/csv`) or there is no `Accept` header, the answer is null: the plain JSON of today.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class RdfFormatNegotiator {

	/**
	 * Constructor.
	 *
	 * @param RdfFormatRegistry $registry The format lookups.
	 */
	public function __construct(private readonly RdfFormatRegistry $registry) {
	}//end __construct()

	/**
	 * The RDF format the request asks for, or null for plain JSON.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return RdfFormat|null The format.
	 *
	 * @throws UnknownRdfFormat When `_format` names no format.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function negotiate(IRequest $request): ?RdfFormat {
		$key = $request->getParam('_format');
		if (is_string($key) === true && trim($key) !== '') {
			return $this->byKey(key: $key);
		}

		return $this->fromAccept(accept: (string) $request->getHeader('Accept'));
	}//end negotiate()

	/**
	 * The RDF format an `Accept` header asks for, or null.
	 *
	 * @param string $accept The raw header.
	 *
	 * @return RdfFormat|null The format.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function fromAccept(string $accept): ?RdfFormat {
		$ranges = $this->ranges(accept: $accept);
		if ($ranges === []) {
			return null;
		}

		usort($ranges, static fn (array $a, array $b): int => [$b['q'], $b['rank'], $a['order']] <=> [$a['q'], $a['rank'], $b['order']]);
		if ($ranges[0]['format'] === null || $ranges[0]['q'] <= 0.0) {
			return null;
		}

		return $this->firstInTableOrder(ranges: $ranges);
	}//end fromAccept()

	/**
	 * The format of a `_format` key.
	 *
	 * @param string $key The key or alias.
	 *
	 * @return RdfFormat The format.
	 *
	 * @throws UnknownRdfFormat When the key names no format.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function byKey(string $key): RdfFormat {
		$format = $this->registry->byKey(key: $key);
		if ($format === null) {
			throw new UnknownRdfFormat(key: $key, known: $this->registry->keys());
		}

		return $format;
	}//end byKey()

	/**
	 * Among the RDF ranges tied with the best one, the format first in the table.
	 *
	 * @param array<int, array{format: RdfFormat|null, q: float, rank: int, order: int}> $ranges Sorted, best first.
	 *
	 * @return RdfFormat The format.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function firstInTableOrder(array $ranges): RdfFormat {
		$best = $ranges[0];
		$tied = array_filter(
			$ranges,
			static fn (array $range): bool => $range['format'] !== null && $range['q'] === $best['q'] && $range['rank'] === $best['rank']
		);
		$cases = RdfFormat::cases();
		usort($tied, static fn (array $a, array $b): int => array_search($a['format'], $cases, true) <=> array_search($b['format'], $cases, true));
		return $tied[0]['format'];
	}//end firstInTableOrder()

	/**
	 * The media ranges of an `Accept` header with their weight, specificity and position.
	 *
	 * @param string $accept The raw header.
	 *
	 * @return array<int, array{format: RdfFormat|null, q: float, rank: int, order: int}> The ranges.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function ranges(string $accept): array {
		$ranges = [];
		foreach (explode(',', $accept) as $order => $part) {
			$segments = explode(';', $part);
			$type = strtolower(trim($segments[0]));
			if ($type !== '') {
				$ranges[] = [
					'format' => $this->registry->byMediaType(mediaType: $type),
					'q' => $this->quality(segments: $segments),
					'rank' => $this->specificity(type: $type),
					'order' => $order,
				];
			}
		}

		return $ranges;
	}//end ranges()

	/**
	 * Specificity of a media range: explicit 2, subtype wildcard 1, `*`/`*` 0.
	 *
	 * @param string $type The lower-cased media range.
	 *
	 * @return int The rank.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function specificity(string $type): int {
		if ($type === '*/*') {
			return 0;
		}

		if (str_ends_with($type, '/*') === true) {
			return 1;
		}

		return 2;
	}//end specificity()

	/**
	 * The `q` weight of a media range; the last `q=` wins, default 1.
	 *
	 * @param array<int, string> $segments The `;`-separated segments of the range.
	 *
	 * @return float The weight.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function quality(array $segments): float {
		$quality = 1.0;
		foreach (array_slice($segments, 1) as $segment) {
			$segment = trim($segment);
			if (stripos($segment, 'q=') === 0) {
				$quality = (float) substr($segment, 2);
			}
		}

		return $quality;
	}//end quality()
}//end class
