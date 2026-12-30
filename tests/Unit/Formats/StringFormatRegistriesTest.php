<?php

/**
 * Unit tests for the Dutch and web string format registries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\BsnFormat;
use OCA\OpenRegister\Formats\DutchStringFormats;
use OCA\OpenRegister\Formats\EmailFormat;
use OCA\OpenRegister\Formats\IbanFormat;
use OCA\OpenRegister\Formats\LicensePlateNlFormat;
use OCA\OpenRegister\Formats\NlPhoneFormat;
use OCA\OpenRegister\Formats\WebsiteFormat;
use OCA\OpenRegister\Formats\WebStringFormats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each registry names its formats and hands back the resolver that validates them.
 *
 * @spec openspec/specs/extended-field-types/spec.md#requirement-the-schema-editor-and-the-openapi-document-know-both-types
 */
#[CoversClass(DutchStringFormats::class)]
#[CoversClass(WebStringFormats::class)]
class StringFormatRegistriesTest extends TestCase {

	public function testDutchRegistryNamesItsFourFormats(): void {
		$formats = DutchStringFormats::all();

		$this->assertSame(['bsn', 'license-plate-nl', 'iban', 'nl-phone'], array_keys($formats));
		$this->assertInstanceOf(BsnFormat::class, $formats['bsn']);
		$this->assertInstanceOf(LicensePlateNlFormat::class, $formats['license-plate-nl']);
		$this->assertInstanceOf(IbanFormat::class, $formats['iban']);
		$this->assertInstanceOf(NlPhoneFormat::class, $formats['nl-phone']);
	}//end testDutchRegistryNamesItsFourFormats()

	public function testWebRegistryNamesItsTwoFormats(): void {
		$formats = WebStringFormats::all();

		$this->assertSame(['website', 'email'], array_keys($formats));
		$this->assertInstanceOf(WebsiteFormat::class, $formats['website']);
		$this->assertInstanceOf(EmailFormat::class, $formats['email']);
	}//end testWebRegistryNamesItsTwoFormats()

	public function testNoFormatNameIsRegisteredByBothRegistries(): void {
		$this->assertSame([], array_intersect_key(DutchStringFormats::all(), WebStringFormats::all()));
	}//end testNoFormatNameIsRegisteredByBothRegistries()

	public function testRegistryResolversValidateTheirOwnFormat(): void {
		$dutch = DutchStringFormats::all();
		$web   = WebStringFormats::all();

		// 111222333 passes the eleven test; 111222334 does not.
		$this->assertTrue($dutch['bsn']->validate('111222333'));
		$this->assertFalse($dutch['bsn']->validate('111222334'));
		$this->assertTrue($web['email']->validate('jan@example.nl'));
		$this->assertFalse($web['email']->validate('not-an-address'));
	}//end testRegistryResolversValidateTheirOwnFormat()

	public function testEachCallBuildsFreshResolvers(): void {
		$this->assertNotSame(DutchStringFormats::all()['bsn'], DutchStringFormats::all()['bsn']);
		$this->assertNotSame(WebStringFormats::all()['email'], WebStringFormats::all()['email']);
	}//end testEachCallBuildsFreshResolvers()
}//end class
