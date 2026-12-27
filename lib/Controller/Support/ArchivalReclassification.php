<?php

/**
 * OpenRegister archival reclassification
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * The classification a request sets and the reason it gives.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final readonly class ArchivalReclassification {
	/**
	 * Bundle the two request parameters.
	 *
	 * @param mixed       $classification The `classification` parameter.
	 * @param string|null $reason         The `reason` parameter, when it is text.
	 */
	public function __construct(
		public mixed $classification,
		public ?string $reason,
	) {
	}//end __construct()

	/**
	 * The selectielijst category the parameter sets, or null to clear it.
	 *
	 * @return string|null The trimmed category.
	 */
	public function category(): ?string {
		if (is_string($this->classification) === false || trim($this->classification) === '') {
			return null;
		}

		return trim($this->classification);
	}//end category()

	/**
	 * The reason, trimmed.
	 *
	 * @return string
	 */
	public function reasonText(): string {
		return trim((string) $this->reason);
	}//end reasonText()

	/**
	 * Whether the parameter is a category (text) or null.
	 *
	 * @return bool
	 */
	public function isCategoryOrNull(): bool {
		return $this->classification === null || is_string($this->classification) === true;
	}//end isCategoryOrNull()
}//end class
