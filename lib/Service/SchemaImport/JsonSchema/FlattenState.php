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

}//end class
