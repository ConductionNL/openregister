<?php

/**
 * A grant write that hands its work to a helper which no longer applies the ceiling.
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

/**
 * A grant write that hands its work to a helper which no longer applies the ceiling.
 */
class CeilingDroppingAction {

	/**
	 * Delegate the write.
	 *
	 * @param array<string, mixed> $grant The grant to store.
	 *
	 * @return string|null The refusal, or null.
	 */
	public function update(array $grant): ?string {
		return (new CeilingDroppingRun())->answer(grant: $grant);
	}//end update()
}//end class
