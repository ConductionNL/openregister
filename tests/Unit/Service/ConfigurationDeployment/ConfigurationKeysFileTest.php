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
use PHPUnit\Framework\TestCase;

/**
 * Every declared key is stored in one of the registry's types, reserved keys say why and are
 * never also declared, and the registry answers from the file.
 *
 * @covers \OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry
 */
class ConfigurationKeysFileTest extends TestCase {
	private const FILE = __DIR__ . '/../../../../lib/Service/ConfigurationDeployment/configuration-keys.json';

	private function tables(): array {
		return json_decode((string) file_get_contents(self::FILE), true, 3, JSON_THROW_ON_ERROR);
	}

	public function testTheFileHoldsTheThreeTables(): void {
		$this->assertSame(['declared', 'reserved', 'openPrefixes'], array_keys($this->tables()));
	}

	public function testEveryDeclaredKeyHasAKnownType(): void {
		$types = [
			ConfigurationKeyRegistry::TYPE_OBJECT,
			ConfigurationKeyRegistry::TYPE_STRING,
			ConfigurationKeyRegistry::TYPE_BOOLEAN,
			ConfigurationKeyRegistry::TYPE_INTEGER,
		];
		foreach ($this->tables()['declared'] as $key => $type) {
			$this->assertContains($type, $types, $key);
		}
	}

	public function testReservedKeysSayWhyAndAreNotDeclared(): void {
		$tables = $this->tables();
		foreach ($tables['reserved'] as $key => $reason) {
			$this->assertNotSame('', $reason, $key);
			$this->assertArrayNotHasKey($key, $tables['declared']);
		}
	}

	public function testOpenPrefixesAreAListEndingInADot(): void {
		$prefixes = $this->tables()['openPrefixes'];
		$this->assertTrue(array_is_list($prefixes));
		foreach ($prefixes as $prefix) {
			$this->assertStringEndsWith('.', $prefix);
		}
	}

	public function testTheRegistryAnswersFromTheFile(): void {
		$registry = new ConfigurationKeyRegistry();
		$tables = $this->tables();
		$vocabulary = $registry->vocabulary();
		$this->assertSame($tables['declared'], $vocabulary['instanceKeys']);
		$this->assertSame($tables['openPrefixes'], $vocabulary['openPrefixes']);
		$this->assertSame($tables['reserved'], $vocabulary['reserved']);
		$this->assertSame(ConfigurationKeyRegistry::TYPE_INTEGER, $registry->typeOf('party_query_cap'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_ANY, $registry->typeOf('register.anything'));
	}
}
