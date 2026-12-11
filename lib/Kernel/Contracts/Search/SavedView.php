<?php

/**
 * SavedView: what another area reads of one saved view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * One saved view as a value: its id, uuid, name and presentation.
 *
 * Replaces the Search view entity for readers outside Search.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class SavedView {

	/**
	 * Constructor.
	 *
	 * @param int                       $id           The view id.
	 * @param string|null               $uuid         The view uuid.
	 * @param string|null               $name         The view name.
	 * @param array<string, mixed>|null $presentation How the view is presented (viewType, calendar, ...).
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function __construct(
		public readonly int $id,
		public readonly ?string $uuid,
		public readonly ?string $name,
		public readonly ?array $presentation,
	) {
	}//end __construct()
}//end class
