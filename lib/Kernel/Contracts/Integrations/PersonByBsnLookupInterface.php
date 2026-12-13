<?php
/**
 * PersonByBsnLookupInterface: looks up one person in the BRP by BSN.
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
 * Looks up one person by BSN.
 *
 * The person lookup API asks; the BRP leaf (Integrations) answers and is
 * bound to this contract.
 */
interface PersonByBsnLookupInterface {

	/**
	 * Look up a single person by Burgerservicenummer (BSN).
	 *
	 * Issues a `RaadpleegMetBurgerservicenummer` POST to the HaalCentraal
	 * `/personen` endpoint (the same surface pipelinq's `HaalCentraalClient`
	 * uses) and returns the raw HAL+JSON person objects. Degrades null-safely
	 * to `{ unavailable, cause }` rather than throwing, so a consuming app
	 * never fatals on a missing/down source (AD-23).
	 *
	 * The BSN is carried in the request body only and is NEVER logged here —
	 * elfproef validation + BSN masking are the consuming app's responsibility.
	 *
	 * @param string $bsn The 9-digit Burgerservicenummer.
	 *
	 * @return array<string,mixed> `{ results, total, meta }` on success
	 *                             (results is the raw HaalCentraal person
	 *                             object list — 0 or 1 entries; `meta` carries
	 *                             the Wet-BRP audit metadata
	 *                             `{ correlationId, durationMs, status }`), or
	 *                             `{ unavailable, cause, results, total }`
	 *                             when the source is unconfigured/down.
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function lookupByBsn(string $bsn): array;
}//end interface
