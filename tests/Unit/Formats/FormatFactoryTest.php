<?php

/**
 * The format factory: which validator answers each custom string format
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
use OCA\OpenRegister\Formats\CronFormat;
use OCA\OpenRegister\Formats\EmailFormat;
use OCA\OpenRegister\Formats\ExtendedFieldTypeValidator;
use OCA\OpenRegister\Formats\FormatFactory;
use OCA\OpenRegister\Formats\IbanFormat;
use OCA\OpenRegister\Formats\Iso8601DateTimeFormat;
use OCA\OpenRegister\Formats\LicensePlateNlFormat;
use OCA\OpenRegister\Formats\NlPhoneFormat;
use OCA\OpenRegister\Formats\SemVerFormat;
use OCA\OpenRegister\Formats\TimeZoneFormat;
use OCA\OpenRegister\Formats\UserFormat;
use OCA\OpenRegister\Formats\WebsiteFormat;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The factory tested on its own rather than only through the validator and
 * OAS documents that use it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class FormatFactoryTest extends TestCase {

	/**
	 * Each custom format name is answered by its own validator, and no other
	 * name is registered.
	 *
	 * @return void
	 */
	public function testEachFormatNameHasItsValidator(): void {
		$formats = FormatFactory::customStringFormats($this->createMock(IUserManager::class), static fn (): bool => false);

		$this->assertSame(
			[
				'bsn'              => BsnFormat::class,
				'license-plate-nl' => LicensePlateNlFormat::class,
				'iban'             => IbanFormat::class,
				'semver'           => SemVerFormat::class,
				'cron'             => CronFormat::class,
				'time-zone'        => TimeZoneFormat::class,
				'user'             => UserFormat::class,
				'date-time'        => Iso8601DateTimeFormat::class,
				'website'          => WebsiteFormat::class,
				'nl-phone'         => NlPhoneFormat::class,
				'email'            => EmailFormat::class,
			],
			array_map(static fn (object $format): string => $format::class, $formats)
		);
	}//end testEachFormatNameHasItsValidator()

	/**
	 * Every call builds fresh validators, so one schema's validation cannot
	 * leave state in another's.
	 *
	 * @return void
	 */
	public function testEveryCallBuildsFreshValidators(): void {
		$users  = $this->createMock(IUserManager::class);
		$first  = FormatFactory::customStringFormats($users, static fn (): bool => false);
		$second = FormatFactory::customStringFormats($users, static fn (): bool => false);

		$this->assertNotSame($first['bsn'], $second['bsn']);
		$this->assertNotSame(FormatFactory::extendedFieldTypes(), FormatFactory::extendedFieldTypes());
	}//end testEveryCallBuildsFreshValidators()

	/**
	 * The extended field types are validated by the extended field-type
	 * validator.
	 *
	 * @return void
	 */
	public function testExtendedFieldTypesUseTheirValidator(): void {
		$this->assertInstanceOf(ExtendedFieldTypeValidator::class, FormatFactory::extendedFieldTypes());
	}//end testExtendedFieldTypesUseTheirValidator()

	/**
	 * The semantic-version check answers as the semver format does.
	 *
	 * @return void
	 */
	public function testTheSemanticVersionCheckFollowsTheFormat(): void {
		$factory = new FormatFactory();

		$this->assertTrue($factory->isSemanticVersion('2.1.0-beta.1'));
		$this->assertFalse($factory->isSemanticVersion('2.1'));
		$this->assertFalse($factory->isSemanticVersion("2.1.0\n"));
		$this->assertFalse($factory->isSemanticVersion(210));
	}//end testTheSemanticVersionCheckFollowsTheFormat()
}//end class
