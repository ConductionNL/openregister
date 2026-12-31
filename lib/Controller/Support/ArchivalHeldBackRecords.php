<?php

/**
 * OpenRegister archival held back records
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
use OCP\IL10N;

/**
 * The destruction dry run the held-back records API reads, and the translator of its reasons.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
final class ArchivalHeldBackRecords {
	/**
	 * Bundle the services.
	 *
	 * @param DestructionDryRun $dryRun What the next destruction run would do.
	 * @param IL10N             $l10n   Translates the reasons.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function __construct(
		public readonly DestructionDryRun $dryRun,
		public readonly IL10N $l10n,
	) {
	}//end __construct()
}//end class
