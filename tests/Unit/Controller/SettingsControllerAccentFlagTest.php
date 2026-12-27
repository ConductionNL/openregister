<?php

/**
 * How the accent-insensitive search setting is read from a request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SettingsController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helper; the settings route tests cover updateSearchBackend.
 */
class SettingsControllerAccentFlagTest extends TestCase {

	/**
	 * Booleans and their four spellings are read; anything else is null.
	 *
	 * @return void
	 */
	public function testBooleansAndTheirSpellingsAreRead(): void {
		$accentFlag = new ReflectionMethod(SettingsController::class, 'accentFlag');

		$this->assertTrue($accentFlag->invoke(null, true));
		$this->assertTrue($accentFlag->invoke(null, 'true'));
		$this->assertTrue($accentFlag->invoke(null, '1'));
		$this->assertFalse($accentFlag->invoke(null, false));
		$this->assertFalse($accentFlag->invoke(null, 'false'));
		$this->assertFalse($accentFlag->invoke(null, '0'));
		$this->assertNull($accentFlag->invoke(null, 'yes'));
		$this->assertNull($accentFlag->invoke(null, 1));
		$this->assertNull($accentFlag->invoke(null, null));
	}//end testBooleansAndTheirSpellingsAreRead()
}//end class
