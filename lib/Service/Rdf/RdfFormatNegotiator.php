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
	 * The format lookups.
	 *
	 * @var RdfFormatRegistry
	 */
	private readonly RdfFormatRegistry $registry;

	/**
	 * Constructor.
	 *
	 * @param RdfFormatRegistry|null $registry The format lookups; a fresh registry when null.
	 */
	public function __construct(?RdfFormatRegistry $registry = null) {
		$this->registry = $registry ?? new RdfFormatRegistry();
	}//end __construct()

	/**
	 * Whether an `Accept` header asks for JSON-LD: the body of JsonLdSerializer::wantsJsonLd().
	 *
	 * @param string $accept The raw header.
	 *
	 * @return bool True when JSON-LD wins.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function prefersJsonLd(string $accept): bool {
		return $this->fromAccept(accept: $accept) === RdfFormat::JsonLd;
	}//end prefersJsonLd()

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
	 * @return RdfFormat|null The format, or null when the best range is no RDF type.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function firstInTableOrder(array $ranges): ?RdfFormat {
		$tied = $this->tiedWithBest(ranges: $ranges);
		foreach ($this->registry->all() as $format) {
			if (in_array($format, $tied, true) === true) {
				return $format;
			}
		}

		return null;
	}//end firstInTableOrder()

	/**
	 * The formats of the ranges with the same weight and specificity as the best one.
	 *
	 * @param array<int, array{format: RdfFormat|null, q: float, rank: int, order: int}> $ranges Sorted, best first.
	 *
	 * @return array<int, RdfFormat|null> The formats (null for a range that is no RDF type).
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function tiedWithBest(array $ranges): array {
		$best = $ranges[0];
		$tied = array_filter(
			$ranges,
			static fn (array $range): bool => $range['q'] === $best['q'] && $range['rank'] === $best['rank']
		);
		return array_column($tied, 'format');
	}//end tiedWithBest()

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
			$range = $this->range(part: $part, order: $order);
			if ($range !== null) {
				$ranges[] = $range;
			}
		}

		return $ranges;
	}//end ranges()

	/**
	 * One media range of an `Accept` header, or null when the part names no type.
	 *
	 * @param string $part  One comma-separated part of the header.
	 * @param int    $order Its position in the header.
	 *
	 * @return array{format: RdfFormat|null, q: float, rank: int, order: int}|null The range.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function range(string $part, int $order): ?array {
		$segments = explode(';', $part);
		$type     = strtolower(trim($segments[0]));
		if ($type === '') {
			return null;
		}

		return [
			'format' => $this->registry->byMediaType(mediaType: $type),
			'q' => $this->quality(segments: $segments),
			'rank' => $this->specificity(type: $type),
			'order' => $order,
		];
	}//end range()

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
