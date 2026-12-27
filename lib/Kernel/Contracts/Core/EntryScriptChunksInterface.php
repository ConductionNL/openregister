<?php

/**
 * EntryScriptChunksInterface: the initial chunks of a webpack entry point, for a caller that loads them itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The chunk names a webpack entry point loads, read from the app's build manifest.
 *
 * The dashboard's integrations tile (Platform) loads the leaf bundles of other
 * apps itself, so it asks Core's entry-script reader through this port instead
 * of naming the Service class.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 */
interface EntryScriptChunksInterface {

	/**
	 * The initial chunk names (without '.js') of an entry point.
	 *
	 * @param string $appId The Nextcloud app id (e.g. 'planninq').
	 * @param string $entry The webpack entry name (e.g. 'leaves').
	 *
	 * @return string[]|null Ordered chunk names, or null when no build manifest lists the entry.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function chunks(string $appId, string $entry): ?array;
}//end interface
