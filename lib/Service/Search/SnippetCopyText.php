<?php

/**
 * SnippetCopyText — The extracted text of a copy and whether the caller may read it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;

/**
 * The extracted text of a copy and whether the caller may read it.
 *
 * One of the two bundles {@see ContentSnippetFinder} takes, so its constructor
 * stays within the unit interfacing bound. It holds the services and does nothing itself.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class SnippetCopyText {
	/**
	 * Bundle the services.
	 *
	 * @param ChunkMapperInterface         $chunks       The extracted text of a file, chunk by chunk.
	 * @param FileReadRestrictionInterface $restrictions Whether the caller may read a file.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ChunkMapperInterface $chunks,
		public readonly FileReadRestrictionInterface $restrictions,
	) {
	}//end __construct()
}//end class
