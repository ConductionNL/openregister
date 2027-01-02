<?php

/**
 * RequireReviewSettingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Review before anonymised output is released is off unless an administrator stored `true`.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
final class RequireReviewSettingTest extends TestCase {

	/**
	 * A handler over the given stored fileManagement value.
	 *
	 * @param string $stored The stored JSON, or '' for nothing.
	 *
	 * @return FileSettingsHandler
	 */
	private function handler(string $stored): RedactionSettingsReader {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($stored): string {
				return ($app === 'openregister' && $key === 'fileManagement') ? $stored : $default;
			}
		);

		return new RedactionSettingsReader($appConfig, rules: new FileSettingRules());
	}//end handler()

	/**
	 * The stored block, encoded.
	 *
	 * @param array<string, mixed> $anonymisation The anonymisation block.
	 *
	 * @return string
	 */
	private static function stored(array $anonymisation): string {
		return (string) json_encode(['anonymisation' => $anonymisation]);
	}//end stored()

	public function testOnlyTrueSwitchesReviewOn(): void {
		$this->assertTrue($this->handler(self::stored(['requireReview' => true]))->requireReview());
		$this->assertFalse($this->handler(self::stored(['requireReview' => 'true']))->requireReview());
		$this->assertFalse($this->handler(self::stored(['requireReview' => 1]))->requireReview());
		$this->assertFalse($this->handler(self::stored(['requireReview' => false]))->requireReview());
	}

	public function testNothingStoredOrUnreadableIsOff(): void {
		$this->assertFalse($this->handler('')->requireReview());
		$this->assertFalse($this->handler('{not json')->requireReview());
		$this->assertFalse($this->handler(self::stored([]))->requireReview());
		$this->assertFalse($this->handler((string) json_encode(['anonymisation' => 'on']))->requireReview());
	}

	public function testReadsItsOwnKeyNotFourEyes(): void {
		$this->assertFalse($this->handler(self::stored(['fourEyes' => true]))->requireReview());
		$this->assertFalse($this->handler(self::stored(['requireReview' => true]))->fourEyes());
	}
}
