<?php

/**
 * OpenRegister magic table index targets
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
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;

/**
 * The magic tables whose missing indexes a repair step creates, and the service that creates them.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class MagicTableIndexTargets {
	/**
	 * Bundle the collaborators.
	 *
	 * @param MagicTableSelection   $selection The magic tables.
	 * @param ObjectTablesInterface $tables    Creates a table's missing indexes.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public MagicTableSelection $selection,
		public ObjectTablesInterface $tables,
	) {
	}//end __construct()
}//end class
