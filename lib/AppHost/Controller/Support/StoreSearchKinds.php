<?php

/**
 * OpenRegister store search kinds
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppHost\Controller\Support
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

namespace OCA\OpenRegister\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Store\FederatedStoreCatalog;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use stdClass;

/**
 * The filter kinds a store search answers with, and their display names.
 *
 * @spec openspec/changes/federated-config-sharing
 */
final class StoreSearchKinds {
	/**
	 * Build the reader.
	 *
	 * @param FederatedStoreCatalog $catalog Names and owners of the configuration types.
	 */
	public function __construct(
		private readonly FederatedStoreCatalog $catalog,
	) {
	}//end __construct()

	/**
	 * The filter kinds a search answers with: the app's declared kinds, or a
	 * federated store's offered type ids when it names no kinds of its own.
	 *
	 * @param StoreManifest $store The declared store block.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/federated-config-sharing
	 */
	public function kinds(StoreManifest $store): array {
		if ($store->kinds === [] && $store->isFederated() === true) {
			return $this->offeredTypes(store: $store);
		}

		return $store->kinds;
	}//end kinds()

	/**
	 * The display names of the kinds a federated store offers, so the page
	 * labels a chip "NL Design theme" rather than `nldesign.theme` before any
	 * card of that type exists. Empty for a store with kinds of its own.
	 *
	 * @param StoreManifest      $store The declared store block.
	 * @param array<int, string> $kinds The kinds the search answers with.
	 *
	 * @return array<string, string>|object Type id to name; an empty object when there are none.
	 *
	 * @spec openspec/changes/federated-config-sharing
	 */
	public function names(StoreManifest $store, array $kinds): array|object {
		if ($store->kinds !== [] || $store->isFederated() === false) {
			return new stdClass();
		}

		$names = $this->catalog->typeNames(typeIds: $kinds);
		if ($names === []) {
			return new stdClass();
		}

		return $names;
	}//end names()

	/**
	 * The declared type ids this store offers: those an installed app owns.
	 *
	 * A type an optional app registers (`nldesign.theme`) is left out while
	 * that app is disabled, so its chip does not appear and no search walks
	 * it. When the store owns none of its declared types the declared list is
	 * kept, so the store stays on the configuration path and the catalogue
	 * still names the manifest error, rather than silently falling back to
	 * the objects API.
	 *
	 * @param StoreManifest $store The declared store block.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/federated-config-sharing
	 */
	public function offeredTypes(StoreManifest $store): array {
		$declared = $store->declaredTypes();
		if ($declared === []) {
			return [];
		}

		$owned = $this->catalog->ownedTypes(typeIds: $declared);
		if ($owned === []) {
			return $declared;
		}

		return $owned;
	}//end offeredTypes()
}//end class
