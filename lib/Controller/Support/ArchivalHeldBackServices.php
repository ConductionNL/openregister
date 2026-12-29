<?php

/**
 * OpenRegister archival held back services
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

use OCA\OpenRegister\Service\Archival\DestructionDryRun;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * The services of the held-back records API.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
final class ArchivalHeldBackServices {

	/**
	 * Who is asking.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Whether they may.
	 *
	 * @var IGroupManager
	 */
	public readonly IGroupManager $groupManager;

	/**
	 * What the next destruction run would do.
	 *
	 * @var DestructionDryRun
	 */
	public readonly DestructionDryRun $dryRun;

	/**
	 * Translates the reasons.
	 *
	 * @var IL10N
	 */
	public readonly IL10N $l10n;

	/**
	 * Bundle the services.
	 *
	 * @param ArchivalHeldBackCaller  $caller  Who is asking and whether they may.
	 * @param ArchivalHeldBackRecords $records The dry run and the translator of its reasons.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function __construct(ArchivalHeldBackCaller $caller, ArchivalHeldBackRecords $records) {
		$this->userSession  = $caller->userSession;
		$this->groupManager = $caller->groupManager;
		$this->dryRun       = $records->dryRun;
		$this->l10n         = $records->l10n;
	}//end __construct()
}//end class
