<?php

/**
 * MagicTableHandlerOptions: the optional collaborators of the table handler.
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
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;

/**
 * The metadata column healer, the catalogue cache and the build lock source, each optional.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class MagicTableHandlerOptions {

	/**
	 * Constructor.
	 *
	 * @param MagicMetadataColumnHealer|null $metadataColumns Adds missing metadata columns on first use of a table.
	 * @param MagicCatalogueCache|null       $catalogue       Keeps the "columns verified" answer across requests.
	 * @param Closure|null                   $buildLocks      Gives the shared memory cache the build lock lives in, or null for the database lock.
	 */
	public function __construct(
		public readonly ?MagicMetadataColumnHealer $metadataColumns = null,
		public readonly ?MagicCatalogueCache $catalogue = null,
		public readonly ?Closure $buildLocks = null,
	) {
	}//end __construct()
}//end class
