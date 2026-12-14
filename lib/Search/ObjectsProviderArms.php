<?php

/**
 * OpenRegister objects provider arms
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface;

/**
 * The optional parts of the objects search provider: how scopes and identities name schemas,
 * the file arm and the per-object index narrowing. Each part left null keeps the provider's
 * older behaviour for it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ObjectsProviderArms {
	/**
	 * Bundle the parts.
	 *
	 * @param SearchScopeCatalog|null             $scopeCatalog   The searchable schemas described the way a scope names them;
	 *                                                            null describes them without the apps that claim them
	 * @param FileHitSearch|null                  $fileHits       The file arm; null keeps the older widening, where a
	 *                                                            file match answers its owning object as an object hit
	 * @param SearchProviderIdentities|null       $identities     The provider identity per claiming app;
	 *                                                            null reads them from the scope catalog's claims
	 * @param SearchSchemaNarrowingInterface|null $indexNarrowing The per-object index that names the schemas a term can
	 *                                                            hit; null opens every searchable schema
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly ?SearchScopeCatalog $scopeCatalog = null,
		public readonly ?FileHitSearch $fileHits = null,
		public readonly ?SearchProviderIdentities $identities = null,
		public readonly ?SearchSchemaNarrowingInterface $indexNarrowing = null,
	) {
	}//end __construct()
}//end class
