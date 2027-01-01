<?php

/**
 * OpenRegister SearchFieldTermsResult
 *
 * What {@see SearchFieldTerms} read from a search term.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * The property filters a search term named, and the words that remain.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class SearchFieldTermsResult {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $filters   Property name to the value typed after it.
	 * @param string                $remaining The term without the field terms; empty when nothing is left.
	 */
	public function __construct(
		public array $filters,
		public string $remaining,
	) {
	}//end __construct()
}//end class
