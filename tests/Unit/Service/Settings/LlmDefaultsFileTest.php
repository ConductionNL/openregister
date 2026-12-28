<?php

/**
 * Pins the LLM settings defaults, read from the JSON file beside LlmSettingsHandler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\LlmSettingsHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Settings\LlmSettingsHandler
 */
final class LlmDefaultsFileTest extends TestCase {

	public function testTheDefaultsAreTheConstantTheyReplaced(): void {
		$defaults = (new ReflectionMethod(LlmSettingsHandler::class, 'llmDefaults'))->invoke(null);

		// The sha256 of serialize() of the LLM_DEFAULTS constant this file replaced, nulls and types included.
		$this->assertSame('4077aa04a14d9ecbaf7ea95af87e2415188f50b2c391204ca92bb309d6cc17eb', hash('sha256', serialize($defaults)));
	}//end testTheDefaultsAreTheConstantTheyReplaced()

	public function testNoProviderIsChosenAndNoKeyIsStoredByDefault(): void {
		$defaults = (new ReflectionMethod(LlmSettingsHandler::class, 'llmDefaults'))->invoke(null);

		$this->assertFalse($defaults['enabled']);
		$this->assertNull($defaults['chatProvider']);
		$this->assertSame('', $defaults['openaiConfig']['apiKey']);
		$this->assertSame('', $defaults['fireworksConfig']['apiKey']);
	}//end testNoProviderIsChosenAndNoKeyIsStoredByDefault()
}//end class
