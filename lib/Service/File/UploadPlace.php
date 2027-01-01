<?php

/**
 * UploadPlace: where in an upload a scan finding sits
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The uploaded file and, inside an archive, the member a verdict or refusal is about.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
 */
final class UploadPlace {

	/**
	 * Constructor.
	 *
	 * @param string      $fileName The uploaded file's name.
	 * @param string|null $member   The archive member, or null for the file itself.
	 */
	public function __construct(
		public readonly string $fileName,
		public readonly ?string $member=null,
	) {
	}//end __construct()

	/**
	 * The same upload, at one of its archive members.
	 *
	 * @param string $member The member's path inside the archive.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	public function at(string $member): self {
		return new self(fileName: $this->fileName, member: $member);
	}//end at()

	/**
	 * The name a refusal message shows: the member when there is one, else the file.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	public function shownName(): string {
		return $this->member ?? $this->fileName;
	}//end shownName()
}//end class
