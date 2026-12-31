<?php

/**
 * Direct test of the original-retention normaliser on the anonymisation settings save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins AnonymisationSettingsNormaliser::normaliseRetention, that FileSettingsHandler's
 * delegates, and that a save stores the normalised retention.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
final class OriginalRetentionNormaliserTest extends TestCase {

	/**
	 * A readable ISO 8601 duration is kept; anything else becomes `keep`.
	 *
	 * @return void
	 */
	public function testKeepsADurationAndOtherwiseKeepsTheOriginal(): void {
		$this->assertSame('P90D', AnonymisationSettingsNormaliser::normaliseRetention(value: 'P90D'));
		$this->assertSame('PT12H', AnonymisationSettingsNormaliser::normaliseRetention(value: 'PT12H'));
		foreach (['', 'P', 'PT', '90 days', 90, null, true, ['P90D']] as $unreadable) {
			$this->assertSame(FileSettingsHandler::ORIGINAL_RETENTION_KEEP, AnonymisationSettingsNormaliser::normaliseRetention(value: $unreadable));
		}
	}//end testKeepsADurationAndOtherwiseKeepsTheOriginal()

	/**
	 * A well-shaped duration DateInterval cannot read (an overflowing count) keeps the original.
	 *
	 * @return void
	 */
	public function testAnOverflowingDurationKeepsTheOriginal(): void {
		foreach (['P99999999999999999999Y', 'PT99999999999999999999S'] as $overflow) {
			$this->assertSame(FileSettingsHandler::ORIGINAL_RETENTION_KEEP, AnonymisationSettingsNormaliser::normaliseRetention(value: $overflow));
		}
	}//end testAnOverflowingDurationKeepsTheOriginal()

	/**
	 * FileSettingsHandler::normaliseRetention delegates, so old callers get the same value.
	 *
	 * @return void
	 */
	public function testFileSettingsHandlerAnswersTheSame(): void {
		$this->assertSame('P1Y6M', FileSettingsHandler::normaliseRetention(value: 'P1Y6M'));
		$this->assertSame(FileSettingsHandler::ORIGINAL_RETENTION_KEEP, FileSettingsHandler::normaliseRetention(value: 'forever'));
	}//end testFileSettingsHandlerAnswersTheSame()

	/**
	 * A save's settings carry the normalised retention, and none is added when none was sent.
	 *
	 * @return void
	 */
	public function testASaveStoresTheNormalisedRetention(): void {
		$key = FileSettingsHandler::ORIGINAL_RETENTION_KEY;

		$this->assertSame('P30D', AnonymisationSettingsNormaliser::normalised(settings: [$key => 'P30D'])[$key]);
		$unreadable = AnonymisationSettingsNormaliser::normalised(settings: [$key => 'thirty days']);
		$this->assertSame(FileSettingsHandler::ORIGINAL_RETENTION_KEEP, $unreadable[$key]);
		$this->assertArrayNotHasKey($key, AnonymisationSettingsNormaliser::normalised(settings: []));
	}//end testASaveStoresTheNormalisedRetention()
}//end class
