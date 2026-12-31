<?php

/**
 * StoreSearchFallback
 *
 * The answer a store search gives when it cannot search: no cards, with the
 * declared kinds and built-in items when the store block is known.
 *
 * @category  AppHost
 * @package   OCA\OpenRegister\AppHost\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-upstream-failures-must-map-to-generic-outcomes-distinguishing-unreachable-from-invalid
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds the empty search answer for an outcome that has no cards.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-upstream-failures-must-map-to-generic-outcomes-distinguishing-unreachable-from-invalid
 */
final class StoreSearchFallback {
	/**
	 * An empty search answer with an outcome, still offering the store's
	 * declared kinds and built-in items when the store block is known.
	 *
	 * @param string             $outcome The search outcome.
	 * @param StoreManifest|null $store   The declared store block, or null when there is none.
	 *
	 * @return JSONResponse 200 with `{outcome, cards, kinds, builtIn}`.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-upstream-failures-must-map-to-generic-outcomes-distinguishing-unreachable-from-invalid
	 */
	public function answer(string $outcome, ?StoreManifest $store): JSONResponse {
		$data = ['outcome' => $outcome, 'cards' => [], 'kinds' => [], 'builtIn' => []];
		if ($store !== null) {
			$data['kinds']   = $store->kinds;
			$data['builtIn'] = $store->builtIn;
		}

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end answer()
}//end class
