<?php

/**
 * OpenRegister Schema Import — the document being resolved and the URL it was fetched from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\JsonSchema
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

namespace OCA\OpenRegister\Service\SchemaImport\JsonSchema;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefOrigin;

/**
 * The scope, nesting depth and notices of one allOf flattening.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class FlattenState {

	/**
	 * The nesting depth reached so far.
	 *
	 * @var int
	 */
	public int $depth = 0;

	/**
	 * The "not mapped" notices collected so far.
	 *
	 * @var array<int, mixed>
	 */
	public array $warnings = [];

	/**
	 * The remote allOf parents fetched so far: ref, resolvedUrl, title and the property names they brought.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $parents = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $scope    The whole document, to find local `$ref` members.
	 * @param RefDocument|null     $source   The document with its fetch URL, to resolve remote `$ref` members.
	 * @param SchemaProvider|null  $provider The provider the document came from.
	 */
	public function __construct(
		public readonly array $scope,
		public readonly ?RefDocument $source = null,
		public readonly ?SchemaProvider $provider = null
	) {
	}//end __construct()

	/**
	 * Where remote `$ref` members are read from, when a source and provider are known.
	 *
	 * @return RefOrigin|null The document and its provider, or null without them.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function origin(): ?RefOrigin {
		if ($this->source === null || $this->provider === null) {
			return null;
		}

		return new RefOrigin(document: $this->source, provider: $this->provider);
	}//end origin()

	/**
	 * Record a fetched remote parent, or the notice that it could not be fetched.
	 *
	 * @param array<string, mixed>      $parent   The `$ref` and its resolved URL.
	 * @param array<string, mixed>|null $document The fetched parent, or null.
	 *
	 * @return array<string, mixed>|null The document, unchanged.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function noted(array $parent, ?array $document): ?array {
		if ($document === null) {
			$this->warnings[] = ['code' => 'ref_unresolvable', 'path' => ''] + $parent;
			return null;
		}

		$title           = (string) ($document['title'] ?? pathinfo((string) $parent['resolvedUrl'], PATHINFO_FILENAME));
		$this->parents[] = $parent + ['title' => $title, 'inherited' => []];
		return $document;
	}//end noted()

	/**
	 * A property the document declares itself is not inherited: the child keeps its own definition.
	 *
	 * @param int                $first Index of the first parent the document brought.
	 * @param array<int, string> $own   The property names the document declares itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function childWins(int $first, array $own): void {
		$total = count($this->parents);
		for ($index = $first; $index < $total; $index++) {
			$this->parents[$index]['inherited'] = array_values(array_diff((array) $this->parents[$index]['inherited'], $own));
		}
	}//end childWins()

}//end class
