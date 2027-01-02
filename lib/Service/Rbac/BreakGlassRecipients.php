<?php

/**
 * OpenRegister break-glass recipients
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Who is told when an emergency grant is taken: named users and the members of named groups.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final readonly class BreakGlassRecipients {
	/**
	 * Constructor.
	 *
	 * @param array<int, string> $users  Users told when it is taken.
	 * @param array<int, string> $groups Groups whose members are told when it is taken.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		public array $users = [],
		public array $groups = [],
	) {
	}//end __construct()
}//end class
