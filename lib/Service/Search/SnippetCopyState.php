<?php

/**
 * SnippetCopyState — what is known about the anonymised copy a content hit came from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * Whether the file is an anonymised copy, its stored verdict and whether it is published.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final readonly class SnippetCopyState {

	/**
	 * Constructor.
	 *
	 * @param bool        $anonymisedCopy Whether the file is an anonymised copy (not an original).
	 * @param string|null $verdict        The copy's stored verification verdict, or null when it has none.
	 * @param bool        $published      Whether the copy is published.
	 */
	public function __construct(
		public bool $anonymisedCopy,
		public ?string $verdict,
		public bool $published,
	) {
	}//end __construct()
}//end class
