<?php

/**
 * StringFormatGroupsTest: the Dutch and web string format groups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\BsnFormat;
use OCA\OpenRegister\Formats\DutchStringFormats;
use OCA\OpenRegister\Formats\EmailFormat;
use OCA\OpenRegister\Formats\IbanFormat;
use OCA\OpenRegister\Formats\LicensePlateNlFormat;
use OCA\OpenRegister\Formats\NlPhoneFormat;
use OCA\OpenRegister\Formats\WebsiteFormat;
use OCA\OpenRegister\Formats\WebStringFormats;
use PHPUnit\Framework\TestCase;

/**
 * Each group names its formats with their validators, builds fresh ones on every call,
 * and the validators it hands out check values the way the format does.
 */
final class StringFormatGroupsTest extends TestCase {

	/**
	 * The Dutch group: the citizen service number, licence plate, IBAN and phone number.
	 *
	 * @return void
	 */
	public function testTheDutchGroupNamesItsFormats(): void {
		$this->assertSame(
			[
				'bsn'              => BsnFormat::class,
				'license-plate-nl' => LicensePlateNlFormat::class,
				'iban'             => IbanFormat::class,
				'nl-phone'         => NlPhoneFormat::class,
			],
			array_map(static fn (object $format): string => $format::class, DutchStringFormats::all())
		);
	}//end testTheDutchGroupNamesItsFormats()

	/**
	 * The web group: a website and an e-mail address.
	 *
	 * @return void
	 */
	public function testTheWebGroupNamesItsFormats(): void {
		$this->assertSame(
			['website' => WebsiteFormat::class, 'email' => EmailFormat::class],
			array_map(static fn (object $format): string => $format::class, WebStringFormats::all())
		);
	}//end testTheWebGroupNamesItsFormats()

	/**
	 * Every call builds new validators, as the factory did before.
	 *
	 * @return void
	 */
	public function testEveryCallBuildsFreshValidators(): void {
		$this->assertNotSame(DutchStringFormats::all()['bsn'], DutchStringFormats::all()['bsn']);
		$this->assertNotSame(WebStringFormats::all()['email'], WebStringFormats::all()['email']);
	}//end testEveryCallBuildsFreshValidators()

	/**
	 * The validators the groups hand out accept and refuse values.
	 *
	 * @return void
	 */
	public function testTheValidatorsCheckValues(): void {
		$this->assertTrue(DutchStringFormats::all()['bsn']->validate('111222333'));
		$this->assertFalse(DutchStringFormats::all()['bsn']->validate('123456789'));
		$this->assertTrue(WebStringFormats::all()['email']->validate('info@example.com'));
		$this->assertFalse(WebStringFormats::all()['email']->validate('not an address'));
	}//end testTheValidatorsCheckValues()

	/**
	 * No format name is registered by both groups.
	 *
	 * @return void
	 */
	public function testNoFormatNameIsInBothGroups(): void {
		$this->assertSame([], array_intersect_key(DutchStringFormats::all(), WebStringFormats::all()));
	}//end testNoFormatNameIsInBothGroups()
}//end class
