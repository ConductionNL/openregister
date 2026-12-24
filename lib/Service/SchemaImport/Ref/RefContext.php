<?php

/**
 * OpenRegister Schema Import — what a resolution pass needs to know about the document.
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
 * The provider a document came from and how bound schemas are found.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefContext {

	/**
	 * Constructor.
	 *
	 * @param SchemaProvider    $provider The provider the document came from.
	 * @param BoundSchemaLookup $bound    Finds local schemas already imported from a URL.
	 */
	public function __construct(
		public readonly SchemaProvider $provider,
		public readonly BoundSchemaLookup $bound
	) {
	}//end __construct()

}//end class
