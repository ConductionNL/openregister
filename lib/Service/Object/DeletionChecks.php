<?php

/**
 * OpenRegister DeletionChecks
 *
 * What may refuse an object delete: onDelete integrity, cascade-child row rules and the acting-human guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Service\Authorization\ActingHumanGuardInterface;

/**
 * The checks that can refuse a delete before or while DeleteObject runs it.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionChecks {

	/**
	 * Constructor.
	 *
	 * @param DeletionIntegrity              $integrity   The onDelete analysis, refusal and actions, in one transaction.
	 * @param DeleteRowRules|null            $rowRules    Checks each `cascade: true` child; without it a root with children is refused.
	 * @param ActingHumanGuardInterface|null $actingHuman Refuses a machine delete that names no human it may act for.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly DeletionIntegrity $integrity,
		public readonly ?DeleteRowRules $rowRules=null,
		public readonly ?ActingHumanGuardInterface $actingHuman=null,
	) {
	}//end __construct()
}//end class
