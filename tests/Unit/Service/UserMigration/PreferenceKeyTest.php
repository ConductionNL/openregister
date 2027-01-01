<?php

/**
 * Direct test of the stateless notification preference key check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PreferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins PreferenceKey::matches and that PersonalStateReader answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PreferenceKey::class)]
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateReader::class)]
final class PreferenceKeyTest extends TestCase {

	/**
	 * Keys and whether they are a user's own notification preference.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function keys(): array {
		return [
			'global preference'      => ['notification_pref/zaak/closed', true],
			'scoped preference'      => ['notif_pref_s/register:zaken/zaak/assigned', true],
			'group default'          => ['notif_grp_pref/team-a/global/zaak/closed', false],
			'other key'              => ['pref_theme', false],
			'bare prefix'            => ['notification_pref/', false],
			'64 characters'          => ['notification_pref/' . str_repeat('a', 46), true],
			'65 characters'          => ['notification_pref/' . str_repeat('a', 47), false],
		];
	}//end keys()

	/**
	 * The same answer from both entry points.
	 *
	 * @param string $key      The key.
	 * @param bool   $expected Whether it is a preference.
	 *
	 * @return void
	 */
	#[DataProvider('keys')]
	public function testWhetherAKeyIsAPreference(string $key, bool $expected): void {
		$this->assertSame($expected, PreferenceKey::matches(key: $key));
		$this->assertSame($expected, PersonalStateReader::isPreferenceKey(key: $key));
	}//end testWhetherAKeyIsAPreference()

	/**
	 * The reader's constants are the split-out class's.
	 *
	 * @return void
	 */
	public function testTheReaderKeepsItsConstants(): void {
		$this->assertSame(PreferenceKey::PREFIXES, PersonalStateReader::PREFERENCE_PREFIXES);
		$this->assertSame(64, PersonalStateReader::MAX_PREFERENCE_KEY_LENGTH);
	}//end testTheReaderKeepsItsConstants()
}//end class
