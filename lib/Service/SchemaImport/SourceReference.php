<?php

/**
 * OpenRegister Schema Import — SourceReference value object.
 *
 * One thing to import: a provider and a reference inside it (a type IRI, a
 * document URL, an objecttype version or a class path).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * A provider plus a reference inside it.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class SourceReference {
	/**
	 * Constructor.
	 *
	 * @param SchemaProvider $provider  The provider the reference belongs to.
	 * @param string         $reference The reference inside the provider.
	 */
	public function __construct(
		public readonly SchemaProvider $provider,
		public readonly string $reference,
	) {
	}//end __construct()
}//end class
