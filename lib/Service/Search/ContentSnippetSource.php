<?php

/**
 * ContentSnippetSource — a matched chunk and what is known about the file it came from.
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
 * The chunk text of a content hit and the four facts that decide whether it may be quoted.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class ContentSnippetSource {

	/**
	 * Whether the file is an anonymised copy (not an original).
	 *
	 * @var boolean
	 */
	public readonly bool $anonymisedCopy;

	/**
	 * The copy's stored verification verdict, or null when it has none.
	 *
	 * @var string|null
	 */
	public readonly ?string $verdict;

	/**
	 * Whether the copy is published.
	 *
	 * @var boolean
	 */
	public readonly bool $published;

	/**
	 * Constructor.
	 *
	 * @param int              $fileId           The file the chunk belongs to.
	 * @param string           $text             The chunk text.
	 * @param SnippetCopyState $copy             Whether the file is an anonymised copy, its verdict and whether it is published.
	 * @param bool             $readableByCaller Whether the caller may read the file.
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $text,
		SnippetCopyState $copy,
		public readonly bool $readableByCaller,
	) {
		$this->anonymisedCopy = $copy->anonymisedCopy;
		$this->verdict        = $copy->verdict;
		$this->published      = $copy->published;
	}//end __construct()
}//end class
