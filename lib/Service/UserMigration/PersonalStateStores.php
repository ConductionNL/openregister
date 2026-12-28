<?php

/**
 * The stores the user migrator reads a user's personal state from and restores it into.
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
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PersonalViewsInterface;

/**
 * The readers of the personal state, the watch store and the view store, injected into PersonalStateMigrator as one bundle.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateStores {

	/**
	 * Constructor.
	 *
	 * @param PersonalStateReader    $reader     Reads what the user holds.
	 * @param RegisterReferences     $references Translates register and schema references.
	 * @param ObjectFollowsInterface $follows    Reads and stores the watches.
	 * @param PersonalViewsInterface $views      Reads and stores the user's own views.
	 */
	public function __construct(
		public readonly PersonalStateReader $reader,
		public readonly RegisterReferences $references,
		public readonly ObjectFollowsInterface $follows,
		public readonly PersonalViewsInterface $views,
	) {
	}//end __construct()
}//end class
