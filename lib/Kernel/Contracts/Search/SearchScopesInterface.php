<?php

/**
 * SearchScopesInterface: the searchable schemas, as a search scope names them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * The scopes a reader may pick, and the provider identities that own them.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
interface SearchScopesInterface {

	/**
	 * The searchable schemas with the names a scope uses for them.
	 *
	 * @return array<int, array<string, mixed>> One row per searchable schema.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function describe(): array;

	/**
	 * The provider identities that own at least one of the given described schemas.
	 *
	 * @param array<int, array<string, mixed>> $rows Described schemas, as describe() returns them.
	 *
	 * @return array<int, array{id: string, name: string, order: int}> The identities.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function providers(array $rows): array;
}//end interface
