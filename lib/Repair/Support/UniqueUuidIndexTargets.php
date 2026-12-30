<?php

/**
 * OpenRegister unique uuid index targets
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;

/**
 * The magic tables and the index the unique uuid step reads and adds.
 *
 * @spec exclude Constructor bundle for the AddUniqueUuidIndex repair step, no behaviour of its own.
 */
final class UniqueUuidIndexTargets {
	/**
	 * Bundle the two.
	 *
	 * @param MagicTableSelection $selection The magic tables.
	 * @param UniqueUuidIndex     $index     Reads and adds the index.
	 *
	 * @spec exclude Constructor bundle for the AddUniqueUuidIndex repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly MagicTableSelection $selection,
		public readonly UniqueUuidIndex $index,
	) {
	}//end __construct()
}//end class
