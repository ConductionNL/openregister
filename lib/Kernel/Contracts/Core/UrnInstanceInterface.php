<?php
/**
 * UrnInstanceInterface: the namespace and instance part of this instance's URNs.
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
 * What another area reads about this instance's URNs: the namespace identifier
 * and the configured instance slug.
 *
 * The URN capability (Platform) publishes both, and nothing else of the URN
 * service. The URN service interface extends this one, so the URN service is
 * what answers it.
 */
interface UrnInstanceInterface {
	/**
	 * Default URN namespace identifier (NID).
	 *
	 * Informal NID per RFC 8141 §5.1. Replace with a registered NID when
	 * formal IANA registration lands.
	 */
	public const DEFAULT_NID = 'nl-or';

	/**
	 * Get the instance slug used in URN construction.
	 *
	 * Resolution order:
	 *   1. App config `openregister.urn_instance` (operator override).
	 *   2. Sanitised host portion of `overwrite.cli.url`.
	 *   3. Fallback: `localhost`.
	 *
	 * @return string The instance slug.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-urn-sec-edepot-view/tasks.md#task-1
	 */
	public function getInstanceSlug(): string;
}//end interface
