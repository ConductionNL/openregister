<?php

/**
 * OpenRegister Schema Import — a document and the provider it came from.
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Where a `$ref` is read from: the document carrying it (with its fetch URL) and its provider.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefOrigin {

	/**
	 * Constructor.
	 *
	 * @param RefDocument    $document The document carrying the reference, with its fetch URL.
	 * @param SchemaProvider $provider The provider the document came from.
	 */
	public function __construct(
		public readonly RefDocument $document,
		public readonly SchemaProvider $provider
	) {
	}//end __construct()

}//end class
