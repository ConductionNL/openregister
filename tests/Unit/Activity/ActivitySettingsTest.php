<?php

/**
 * Tests for the OpenRegister activity settings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Activity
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

namespace OCA\OpenRegister\Tests\Unit\Activity;

use OCA\OpenRegister\Activity\Setting\ObjectSetting;
use OCA\OpenRegister\Activity\Setting\RegisterSetting;
use OCA\OpenRegister\Activity\Setting\SchemaSetting;
use OCP\Activity\ActivitySettings;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each activity setting answers its identifier, name, group, priority and stream/mail defaults.
 */
#[CoversClass(\OCA\OpenRegister\Activity\Setting\OpenRegisterActivitySetting::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\ObjectSetting::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\RegisterSetting::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\SchemaSetting::class)]
class ActivitySettingsTest extends TestCase {

	/**
	 * The three settings and what each must answer.
	 *
	 * @return array<string, array{0: class-string, 1: array<int, mixed>}>
	 */
	public static function settings(): array {
		$tail = ['openregister', 't:Open Register'];
		$flags = [true, true, true, false];
		return [
			'object' => [ObjectSetting::class, ['openregister_objects', 't:Object changes', ...$tail, 51, ...$flags]],
			'register' => [RegisterSetting::class, ['openregister_registers', 't:Register changes', ...$tail, 52, ...$flags]],
			'schema' => [SchemaSetting::class, ['openregister_schemas', 't:Schema changes', ...$tail, 53, ...$flags]],
		];
	}

	/**
	 * The setting answers as recorded.
	 *
	 *
	 * @param class-string $class The setting class.
	 * @param array<int, mixed> $expected Identifier, name, group id, group name, priority and the four flags.
	 *
	 * @return void
	 * @spec openspec/specs/activity-provider/spec.md#scenario-object-activity-setting
	 * @spec openspec/specs/activity-provider/spec.md#scenario-register-activity-setting
	 * @spec openspec/specs/activity-provider/spec.md#scenario-schema-activity-setting
	 */
	#[DataProvider('settings')]
	public function testTheSettingAnswersAsRecorded(string $class, array $expected): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text): string => 't:' . $text);
		$setting = new $class($l);
		$this->assertInstanceOf(ActivitySettings::class, $setting);
		$this->assertSame($expected, [
			$setting->getIdentifier(), $setting->getName(), $setting->getGroupIdentifier(), $setting->getGroupName(),
			$setting->getPriority(), $setting->canChangeStream(), $setting->isDefaultEnabledStream(),
			$setting->canChangeMail(), $setting->isDefaultEnabledMail(),
		]);
	}
}
