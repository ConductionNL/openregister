<?php

/**
 * OpenRegister tables virtual schema seeding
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

use OCP\IGroupManager;

/**
 * The Tables sources and the group manager the virtual-schema seed runs with.
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */
final readonly class TablesVirtualSchemaSeeding {
	/**
	 * Bundle the collaborators.
	 *
	 * @param TablesSeedSources $sources      The Tables catalogue and the schema reconciler.
	 * @param IGroupManager     $groupManager Admin-user enumeration.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function __construct(
		public TablesSeedSources $sources,
		public IGroupManager $groupManager,
	) {
	}//end __construct()
}//end class
