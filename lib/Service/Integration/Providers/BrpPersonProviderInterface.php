<?php

/**
 * BrpPersonProviderInterface: the part of BrpPersonProvider that the person lookup controller uses.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-05-integration-brp-haalcentraal/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Kernel\Contracts\Integrations\PersonByBsnLookupInterface;

/**
 * The methods of BrpPersonProvider that callers outside its component use.
 * Callers depend on this interface, not on the class.
 */
interface BrpPersonProviderInterface extends PersonByBsnLookupInterface {

	/**
	 * A resident's current partner and living children, minimised: per
	 * relative an opaque reference, the display name, the relation, the birth
	 * year and whether they live on the resident's address — never a BSN, a
	 * full birth date or an address. Degrades as `lookupByBsn()` does.
	 *
	 * @param string            $bsn             The resident's BSN.
	 * @param array<int,string> $relations       `partner` and/or `child`.
	 * @param bool              $sameAddressOnly Drop relatives on another address.
	 *
	 * @return array<string,mixed> `{ results, total, meta, relativesMeta }`, or
	 *                             `{ unavailable, cause, results, total }`.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function lookupFamily(string $bsn, array $relations, bool $sameAddressOnly): array;

	/**
	 * The relative's BSN behind a reference `lookupFamily()` answered, only
	 * when it belongs to a current relative of that same resident; else null.
	 *
	 * @param string $bsn       The resident's BSN.
	 * @param string $reference The reference.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function resolveFamilyReference(string $bsn, string $reference): ?string;
}//end interface
