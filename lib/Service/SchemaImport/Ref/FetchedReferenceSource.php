<?php

/**
 * OpenRegister Schema Import — reads referenced documents through the schema document fetcher.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Fetches the document part of a URL (live, through every fetch guard) and, for a fragment,
 * answers the local definition carrying the document's $id and definition maps, so its own
 * references resolve against the same base.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class FetchedReferenceSource implements ReferenceSource {

	/**
	 * The keys of a document a local definition keeps for its own references.
	 *
	 * @var array<int, string>
	 */
	private const CARRIED = ['$id', '$defs', 'definitions', 'components'];

	/**
	 * Constructor.
	 *
	 * @param SchemaDocumentFetcher $fetcher The guarded fetcher.
	 */
	public function __construct(
		private readonly SchemaDocumentFetcher $fetcher
	) {
	}//end __construct()

	/**
	 * The decoded document at a resolved reference URL.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string         $url      The resolved URL.
	 *
	 * @return RefDocument The document.
	 *
	 * @throws SchemaFetchException When it cannot be fetched or is not a JSON object (unsupported_format).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	#[\Override]
	public function document(SchemaProvider $provider, string $url): RefDocument {
		[$base, $fragment] = array_pad(explode('#', $url, 2), 2, '');
		$fetched = $this->fetcher->get(provider: $provider, url: $base);
		$decoded = json_decode($fetched->body, true);
		if (is_array($decoded) === false) {
			$message = 'This reference is not a JSON schema document.';
			throw new SchemaFetchException(record: [
				'errorCode' => 'unsupported_format',
				'httpStatus' => 422,
				'message' => $message,
				'detail' => ['url' => $url],
			]);
		}

		return new RefDocument(document: $this->part(document: $decoded, fragment: $fragment), fetchUrl: $fetched->url);
	}//end document()

	/**
	 * The whole document, or the local definition a fragment names with the carried keys.
	 *
	 * @param array<string, mixed> $document The decoded document.
	 * @param string               $fragment The fragment without '#', or ''.
	 *
	 * @return array<string, mixed> The part.
	 */
	private function part(array $document, string $fragment): array {
		if ($fragment === '') {
			return $document;
		}

		$definition = (new RefPointer())->find(document: $document, ref: '#' . $fragment) ?? [];
		return $definition + array_intersect_key($document, array_flip(self::CARRIED));
	}//end part()

}//end class
