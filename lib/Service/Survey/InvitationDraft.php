<?php

/**
 * An invitation to write: its table and the data it has so far.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCA\OpenRegister\Db\RegisterSchema;

/**
 * The table an invitation is written to and the data it carries so far.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
final class InvitationDraft {

	/**
	 * Pair an invitation's data with its table.
	 *
	 * @param RegisterSchema       $table The invitation table.
	 * @param array<string, mixed> $data  The invitation so far.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly RegisterSchema $table,
		public readonly array $data,
	) {
	}//end __construct()
}//end class
