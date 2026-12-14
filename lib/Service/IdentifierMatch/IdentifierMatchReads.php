<?php

/**
 * IdentifierMatchReads: where an identifier match reads its providers, schemas and rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;

/**
 * The three reads of an identifier match, injected together.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
final class IdentifierMatchReads {

	/**
	 * Constructor.
	 *
	 * @param SemanticProvidersInterface $providers     The schemas that provide each semantic kind.
	 * @param SchemaCatalogInterface     $catalog       Loads a provider schema.
	 * @param ObjectOperationsInterface  $objectService Reads the matching rows.
	 */
	public function __construct(
		public readonly SemanticProvidersInterface $providers,
		public readonly SchemaCatalogInterface $catalog,
		public readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()
}//end class
