<?php

/**
 * OpenRegister store search fallback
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

use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * A store search answer without cards: no store declared, or the registry did not answer.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-leaf-app-must-declare-its-store-rather-than-implement-one
 */
final class StoreSearchFallback {
	/**
	 * Build the answer.
	 *
	 * @param string $outcome The generic outcome.
	 */
	public function __construct(
		private readonly string $outcome,
	) {
	}//end __construct()

	/**
	 * The answer, with the store's declared kinds and built-in items when there is a store.
	 *
	 * @param StoreManifest|null $store The declared store block, null when there is none.
	 *
	 * @return JSONResponse 200 with `{outcome, cards, kinds, builtIn}`.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-leaf-app-must-declare-its-store-rather-than-implement-one
	 */
	public function response(?StoreManifest $store): JSONResponse {
		$data = ['outcome' => $this->outcome, 'cards' => [], 'kinds' => [], 'builtIn' => []];
		if ($store !== null) {
			$data['kinds']   = $store->kinds;
			$data['builtIn'] = $store->builtIn;
		}

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end response()
}//end class
