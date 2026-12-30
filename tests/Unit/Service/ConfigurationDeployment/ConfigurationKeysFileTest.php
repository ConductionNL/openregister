<?php

/**
 * The key tables ConfigurationKeyRegistry reads from configuration-keys.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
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

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The key tables ConfigurationKeyRegistry reads from configuration-keys.json:
 * every declared key has one of the registry's TYPE_* shapes, every reserved
 * key gives a reason, and every open prefix ends in a dot.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry::class)]
class ConfigurationKeysFileTest extends TestCase {

	/**
	 * @param string $table The table's key in the JSON file
	 *
	 * @return array<int|string, string>
	 */
	private static function keys(string $table): array {
		return (new ReflectionMethod(ConfigurationKeyRegistry::class, 'keys'))->invoke(null, $table);
	}

	public function testEveryDeclaredKeyHasOneOfTheRegistrysShapes(): void {
		$shapes = [
			ConfigurationKeyRegistry::TYPE_OBJECT,
			ConfigurationKeyRegistry::TYPE_STRING,
			ConfigurationKeyRegistry::TYPE_BOOLEAN,
			ConfigurationKeyRegistry::TYPE_INTEGER,
		];

		$this->assertCount(12, self::keys('declared'));
		$this->assertSame([], array_diff(self::keys('declared'), $shapes));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_OBJECT, self::keys('declared')['rbac']);
		$this->assertSame(ConfigurationKeyRegistry::TYPE_BOOLEAN, self::keys('declared')['flow_kill_switch']);
		$this->assertSame(ConfigurationKeyRegistry::TYPE_INTEGER, self::keys('declared')['party_query_cap']);
	}

	public function testEveryReservedKeyGivesAReasonAndIsNotDeclared(): void {
		$this->assertSame(
			['configuration_four_eyes', 'configuration_drafting', 'configuration_draft_set'],
			array_keys(self::keys('reserved'))
		);
		foreach (self::keys('reserved') as $key => $reason) {
			$this->assertNotSame('', trim($reason), $key);
			$this->assertArrayNotHasKey($key, self::keys('declared'));
		}
	}

	public function testEveryOpenPrefixEndsInADot(): void {
		$this->assertSame(
			['register.', 'schema.', 'integration.', 'notification.', 'lifecycle.', 'permission.', 'bundle.'],
			self::keys('openPrefixes')
		);
	}

	public function testTheFileHoldsTheThreeTables(): void {
		$this->assertSame(['declared', 'reserved', 'openPrefixes'], array_keys(self::tables()));
	}

	public function testTheRegistryAnswersFromTheFile(): void {
		$registry   = new ConfigurationKeyRegistry();
		$tables     = self::tables();
		$vocabulary = $registry->vocabulary();
		$this->assertSame($tables['declared'], $vocabulary['instanceKeys']);
		$this->assertSame($tables['openPrefixes'], $vocabulary['openPrefixes']);
		$this->assertSame($tables['reserved'], $vocabulary['reserved']);
		$this->assertSame(ConfigurationKeyRegistry::TYPE_INTEGER, $registry->typeOf('party_query_cap'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_ANY, $registry->typeOf('register.anything'));
	}

	/**
	 * @return array<string, array<int|string, string>>
	 */
	private static function tables(): array {
		$file = __DIR__.'/../../../../lib/Service/ConfigurationDeployment/configuration-keys.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}
}
