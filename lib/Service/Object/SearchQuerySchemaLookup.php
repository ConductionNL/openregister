<?php

/**
 * OpenRegister search query schema lookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The readers a search resolves its schema and register references with.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchQuerySchemaLookup {
	/**
	 * Bundle the readers.
	 *
	 * @param SchemaMapperInterface        $schemaMapper      Reads a schema, bypassing RBAC for structural lookups.
	 * @param RegisterMapperInterface|null $registerMapper    Scopes a schema slug to the searched register; absent, a
	 *                                                        slug resolves globally.
	 * @param SearchReferenceResolver|null $referenceResolver Resolves a register/schema slug or uuid to its id; absent,
	 *                                                        a reference it cannot read is refused.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly ?RegisterMapperInterface $registerMapper = null,
		public readonly ?SearchReferenceResolver $referenceResolver = null,
	) {
	}//end __construct()
}//end class
