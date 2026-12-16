<?php
/**
 * SelectionListSeedingInterface: an app's shipped selection lists, written as selectielijst rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

/**
 * Seeding the selectielijst register from an app's `components.selectionLists`.
 *
 * The configuration import (Configuration) hands an app's entries to this
 * port; archival (Compliance) owns the register and the matching rules.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
interface SelectionListSeedingInterface {

	/**
	 * Write the entries an app ships, matched on category, organisation and version.
	 *
	 * @param array<int|string, mixed> $entries The `components.selectionLists` entries.
	 * @param string|null              $appId   The app shipping them, recorded as the row's source.
	 *
	 * @return array{created: int, updated: int, unchanged: int, kept: int, failed: array<int, array{category: string, reason: string}>}
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function seed(array $entries, ?string $appId = null): array;
}//end interface
