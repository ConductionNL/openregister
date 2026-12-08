<?php

/**
 * Fixture for MagicSetterNamedArgumentRuleTest: a non-entity with a real setter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\PHPStan\Data;

/**
 * Not an entity: its setter is real and named arguments are fine.
 */
class FixtureCommand {

	/**
	 * @param string $name The name.
	 *
	 * @return void
	 */
	public function setName(string $name): void {
	}
}
