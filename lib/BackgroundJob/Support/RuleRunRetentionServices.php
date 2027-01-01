<?php

/**
 * OpenRegister rule run retention services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\RuleRunMapperInterface;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;

/**
 * The rule run store a retention sweep deletes from and the recorder holding the retention period.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class RuleRunRetentionServices {
	/**
	 * Bundle the services.
	 *
	 * @param RuleRunMapperInterface   $runs     Deletes expired detail rows.
	 * @param RuleRunRecorderInterface $recorder Reads the configured retention period.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		public readonly RuleRunMapperInterface $runs,
		public readonly RuleRunRecorderInterface $recorder,
	) {
	}//end __construct()
}//end class
