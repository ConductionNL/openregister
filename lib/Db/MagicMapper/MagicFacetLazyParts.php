<?php

/**
 * MagicFacetLazyParts: what the facet handler resolves or asks only on first use.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use Psr\Container\ContainerInterface;

/**
 * The container for lazy resolution and the mapper's column set, both optional.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class MagicFacetLazyParts {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container    Container for lazy resolution.
	 * @param Closure|null            $tableColumns The mapper's column set of a table (name => true, lower-cased);
	 *                                              without it the handler asks information_schema once per table per request.
	 *
	 * @psalm-param (Closure(string): array<string, bool>)|null $tableColumns
	 */
	public function __construct(
		public readonly ?ContainerInterface $container = null,
		public readonly ?Closure $tableColumns = null,
	) {
	}//end __construct()
}//end class
