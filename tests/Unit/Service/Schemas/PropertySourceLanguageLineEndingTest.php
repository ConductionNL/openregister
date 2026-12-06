<?php

/**
 * A property's sourceLanguage with a trailing newline is no BCP-47 tag.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use Exception;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use PHPUnit\Framework\TestCase;

class PropertySourceLanguageLineEndingTest extends TestCase {

	public function testATagIsAccepted(): void {
		$property = ['type' => 'string', 'translatable' => true, 'sourceLanguage' => 'nl-NL'];
		$this->assertTrue((new PropertyValidatorHandler())->validateProperty($property, '/title'));
	}//end testATagIsAccepted()

	public function testATagWithALineEndingIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'sourceLanguage' at '/title' is not a valid BCP-47 language tag");

		$property = ['type' => 'string', 'translatable' => true, 'sourceLanguage' => "nl\n"];
		(new PropertyValidatorHandler())->validateProperty($property, '/title');
	}//end testATagWithALineEndingIsRefused()
}//end class
