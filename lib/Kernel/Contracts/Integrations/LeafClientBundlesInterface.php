<?php
/**
 * LeafClientBundlesInterface: which apps' leaf bundles a page may need, and whether one is built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The client half of the leaf catalogue, as the page script loader asks it.
 *
 * The leaf script listener (Processes) puts the providing apps' leaf bundles on
 * consuming pages; Integrations keeps the leaf catalogue and binds its registry
 * in its own wiring.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 */
interface LeafClientBundlesInterface {

	/**
	 * The providing app of every render-surface leaf, in catalogue order.
	 *
	 * A data-provider leaf has no client half and is left out; a built-in leaf
	 * (no required app) is listed as null.
	 *
	 * @return array<int, string|null> One entry per render-surface leaf.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function renderSurfaceApps(): array;

	/**
	 * Whether an app ships a built leaf bundle (`js/<app>-leaves.js`).
	 *
	 * @param string $appId The providing app.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function hasLeafBundle(string $appId): bool;
}//end interface
