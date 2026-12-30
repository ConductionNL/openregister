<?php

/**
 * Tests for PersonRegisterSettings: the persons register and the boost a match adds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonRegisterSettings::class)]
final class PersonRegisterSettingsTest extends TestCase {

	/**
	 * The settings keep the register and the boost they were given, unchanged.
	 *
	 * @return void
	 */
	public function testItHoldsTheRegisterAndTheBoost(): void {
		$register = ['type' => 'schema', 'register' => '7', 'schema' => '3', 'nameProperty' => 'name', 'purpose' => 'anonimiseren'];

		$settings = new PersonRegisterSettings(personRegister: $register, boost: 0.3);

		$this->assertSame($register, $settings->personRegister);
		$this->assertSame(0.3, $settings->boost);
	}//end testItHoldsTheRegisterAndTheBoost()

	/**
	 * No configured persons register is held as null.
	 *
	 * @return void
	 */
	public function testNoRegisterIsNull(): void {
		$this->assertNull((new PersonRegisterSettings(personRegister: null, boost: 0.2))->personRegister);
	}//end testNoRegisterIsNull()
}//end class
