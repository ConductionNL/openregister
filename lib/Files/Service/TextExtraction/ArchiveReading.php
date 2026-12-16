<?php

/**
 * OpenRegister ArchiveReading
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * One pass over an archive's listed members: the open archives they are read
 * from, and the extraction they are read into.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */
final readonly class ArchiveReading {

	/**
	 * Constructor.
	 *
	 * @param ArchiveContainers $containers The open archives.
	 * @param ArchiveExtraction $extraction The extraction the members are read into.
	 */
	public function __construct(
		public ArchiveContainers $containers,
		public ArchiveExtraction $extraction,
	) {
	}//end __construct()
}//end class
