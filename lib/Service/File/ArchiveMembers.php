<?php

/**
 * OpenRegister Archive Members
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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

namespace OCA\OpenRegister\Service\File;

/**
 * The two halves of walking an archive: listing its members under the bounds and reading their bytes.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
 */
final readonly class ArchiveMembers {

	/**
	 * Bundle the collaborators.
	 *
	 * @param ArchiveMemberEnumerator $enumerator Lists an archive's members under the bounds.
	 * @param ArchiveMemberReader     $reader     Reads the bytes of the listed members.
	 */
	public function __construct(
		public ArchiveMemberEnumerator $enumerator,
		public ArchiveMemberReader $reader,
	) {
	}//end __construct()
}//end class
