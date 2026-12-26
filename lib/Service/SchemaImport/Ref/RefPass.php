<?php

/**
 * OpenRegister Schema Import — one resolution pass over a document.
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

/**
 * The state of one pass: document, context, base URI, the property being resolved, the URL of the
 * current reference and the result collected so far.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefPass {

	/**
	 * The rewritten base URI of the document.
	 *
	 * @var string
	 */
	public string $base = '';

	/**
	 * The name of the property being resolved.
	 *
	 * @var string
	 */
	public string $property = '';

	/**
	 * Whether the current reference sits in the property's items.
	 *
	 * @var boolean
	 */
	public bool $inItems = false;

	/**
	 * The resolved URL of the current reference.
	 *
	 * @var string
	 */
	public string $url = '';

	/**
	 * The result collected so far.
	 *
	 * @var RefResolution
	 */
	public readonly RefResolution $result;

	/**
	 * Constructor.
	 *
	 * @param RefDocument $document The document.
	 * @param RefContext  $context  Provider and bound lookup.
	 */
	public function __construct(
		public readonly RefDocument $document,
		public readonly RefContext $context
	) {
		$this->result = new RefResolution();
	}//end __construct()

	/**
	 * Add a reference-list entry for the current property.
	 *
	 * @param array<string, mixed> $entry ref, resolvedUrl, title, suggested, boundTo.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function reference(array $entry): void {
		$this->result->references[] = ['property' => $this->property, 'array' => $this->inItems] + $entry;
	}//end reference()

	/**
	 * Add a ref_unresolvable warning for the current property.
	 *
	 * @param string $ref The original reference.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function unresolvable(string $ref): void {
		$this->result->warnings[] = ['code' => 'ref_unresolvable', 'path' => 'properties.' . $this->property, 'ref' => $ref, 'resolvedUrl' => $this->url];
	}//end unresolvable()

}//end class
