<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may read one restricted file, why, and who said so.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-in-an-objects-folder-can-carry-a-read-restriction-req-pfrr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * A read restriction as it is stored: the principals who may read the file, the reason and its author.
 *
 * Built by FileRestrictionService once the principals and reason are checked; written by FileRestrictionStore.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-in-an-objects-folder-can-carry-a-read-restriction-req-pfrr-001
 */
final class FileRestriction {

	/**
	 * The users who may read the file.
	 *
	 * @var list<string>
	 */
	public readonly array $users;

	/**
	 * The groups whose members may read the file.
	 *
	 * @var list<string>
	 */
	public readonly array $groups;

	/**
	 * Why the file is restricted.
	 *
	 * @var string
	 */
	public readonly string $reason;

	/**
	 * Who set the restriction.
	 *
	 * @var string
	 */
	public readonly string $setBy;

	/**
	 * Constructor.
	 *
	 * @param FileReaders     $readers The users and groups who may read the file.
	 * @param RestrictionNote $note    Why the file is restricted, and who set the restriction.
	 */
	public function __construct(FileReaders $readers, RestrictionNote $note) {
		$this->users  = $readers->users;
		$this->groups = $readers->groups;
		$this->reason = $note->reason;
		$this->setBy  = $note->setBy;
	}//end __construct()
}//end class
