<?php

/**
 * Where an import restores to: the user on this instance and the report of what happened.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

/**
 * The user an import restores for, and the report every restored or skipped item is added to.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */
final class ImportTarget {

	/**
	 * Constructor.
	 *
	 * @param string       $userId The user on this instance.
	 * @param ImportReport $report The report to add to.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly ImportReport $report,
	) {
	}//end __construct()
}//end class
