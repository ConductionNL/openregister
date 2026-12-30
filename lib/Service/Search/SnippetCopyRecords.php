<?php

/**
 * SnippetCopyRecords — The files in an object's folder and the verdict stored on each anonymised copy.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;

/**
 * The files in an object's folder and the verdict stored on each anonymised copy.
 *
 * One of the two bundles {@see ContentSnippetFinder} takes, so its constructor
 * stays within the unit interfacing bound. It holds the services and does nothing itself.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class SnippetCopyRecords {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectFileRecordsInterface      $files    The files in an object's folder.
	 * @param RedactionVerdictReaderInterface $verdicts The verdict stored on a copy.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ObjectFileRecordsInterface $files,
		public readonly RedactionVerdictReaderInterface $verdicts,
	) {
	}//end __construct()
}//end class
