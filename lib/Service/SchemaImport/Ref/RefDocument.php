<?php

/**
 * OpenRegister Schema Import — the document being resolved and the URL it was fetched from.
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
 * A fetched schema document.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefDocument {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $document The schema document.
	 * @param string               $fetchUrl The URL it was fetched from.
	 */
	public function __construct(
		public readonly array $document,
		public readonly string $fetchUrl
	) {
	}//end __construct()

}//end class
