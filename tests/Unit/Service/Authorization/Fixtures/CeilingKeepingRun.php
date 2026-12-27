<?php

/**
 * The helper of CeilingKeepingAction: it asks the grant ceiling first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization\Fixtures
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization\Fixtures;

use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;

/**
 * The helper of CeilingKeepingAction: it asks the grant ceiling first.
 */
class CeilingKeepingRun {

	/**
	 * Refuse a grant beyond the issuer's rights.
	 *
	 * @param array<string, mixed> $grant The grant to store.
	 *
	 * @return string|null The refusal, or null.
	 */
	public function answer(array $grant): ?string {
		$body = (new TokenGrantCeiling())->refusal(issuer: null, grant: $grant);

		if ($body === null) {
			return null;
		}

		return 'refused';
	}//end answer()
}//end class
