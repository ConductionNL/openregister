<?php

/**
 * ConfigurationEntryFieldsFileTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\Schema
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\ConfigurationEntryRules;
use PHPUnit\Framework\TestCase;

/**
 * The stored configuration fields live in configuration-entry-fields.json beside
 * ConfigurationEntryRules: per kind, each field with the reason it is stored.
 */
class ConfigurationEntryFieldsFileTest extends TestCase {

	/**
	 * The file, decoded.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function fieldFile(): array {
		$path = dirname(__DIR__, 4).'/lib/Db/Schema/configuration-entry-fields.json';

		return json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
	}

	public function testTheFileHoldsTheThreeKindsWithTheirFields(): void {
		$fields = self::fieldFile();

		$this->assertSame(['string', 'bool', 'passThrough'], array_keys($fields));
		$this->assertCount(7, $fields['string']);
		$this->assertCount(14, $fields['bool']);
		$this->assertCount(13, $fields['passThrough']);
		foreach ($fields as $kind => $listed) {
			$this->assertContainsOnly('string', $listed, true, $kind);
		}
	}

	public function testNoFieldIsListedUnderTwoKinds(): void {
		$fields = self::fieldFile();
		$keys   = array_merge(array_keys($fields['string']), array_keys($fields['bool']), array_keys($fields['passThrough']));

		$this->assertSame(count($keys), count(array_unique($keys)));
	}

	public function testEveryStringFieldIsStored(): void {
		$rules = new ConfigurationEntryRules(null);
		foreach (array_keys(self::fieldFile()['string']) as $key) {
			$this->assertSame(['title'], $rules->validateConfigurationEntry($key, 'title'), $key);
		}
	}

	public function testEveryBoolFieldIsStored(): void {
		$rules = new ConfigurationEntryRules(null);
		foreach (array_keys(self::fieldFile()['bool']) as $key) {
			$this->assertSame([true], $rules->validateConfigurationEntry($key, true), $key);
		}
	}

	public function testABoolFieldRefusesAString(): void {
		$this->expectException(\InvalidArgumentException::class);

		(new ConfigurationEntryRules(null))->validateConfigurationEntry('exportable', 'yes');
	}

	public function testAPassThroughFieldIsStoredAsGiven(): void {
		$value = ['resourceType' => 'offering'];

		$this->assertSame([$value], (new ConfigurationEntryRules(null))->validateConfigurationEntry('x-ooapi', $value));
	}

	public function testAnUnlistedOrNumericKeyIsDropped(): void {
		$rules = new ConfigurationEntryRules(null);

		$this->assertSame([], $rules->validateConfigurationEntry('notAField', 'x'));
		$this->assertSame([], $rules->validateConfigurationEntry(0, 'x'));
	}
}//end class
