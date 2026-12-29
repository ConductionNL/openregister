<?php

/**
 * OpenRegister AppHost — Resolved Store Item
 *
 * A store item as its catalogue resolved it, with the descriptor it was resolved through.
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

use OCA\OpenRegister\AppHost\Service\StoreDescriptor;

/**
 * A resolved store item and the store parameters that resolved it.
 *
 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
 */
final class ResolvedStoreItem {

	/**
	 * Constructor.
	 *
	 * @param StoreDescriptor      $descriptor The calling app's store parameters.
	 * @param array<string, mixed> $item       The resolved item.
	 */
	public function __construct(
		public readonly StoreDescriptor $descriptor,
		public readonly array $item,
	) {
	}//end __construct()

	/**
	 * Whether the item came from a federated catalogue rather than the registry listing.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
	public function isFederated(): bool {
		return $this->descriptor->isFederated();
	}//end isFederated()
}//end class
