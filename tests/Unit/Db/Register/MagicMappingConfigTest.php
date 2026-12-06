<?php

/**
 * A register's magic mapping configuration: which schemas get their own table, and how it is changed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Register;

use OCA\OpenRegister\Db\Register\MagicMappingConfig;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MagicMappingConfig.
 */
class MagicMappingConfigTest extends TestCase {

	/**
	 * An empty configuration enables nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyConfigurationEnablesNothing(): void {
		$config = new MagicMappingConfig(config: []);

		$this->assertFalse(condition: $config->isEnabled(schemaId: 4, schemaSlug: 'zaak'));
		$this->assertFalse(condition: $config->isAutoCreateTable(schemaId: 4, schemaSlug: 'zaak'));
		$this->assertSame(expected: [], actual: $config->enabledSchemaIds());
	}//end testAnEmptyConfigurationEnablesNothing()

	/**
	 * A schema entry enables mapping by id or by slug, and either entry switching it on wins.
	 *
	 * @return void
	 */
	public function testASchemaEntryEnablesByIdOrSlug(): void {
		$config = new MagicMappingConfig(
			config: [
				'schemas' => [
					4 => ['magicMapping' => true, 'autoCreateTable' => true],
					'besluit' => ['magicMapping' => true],
					7 => ['magicMapping' => false],
				],
			]
		);

		$this->assertTrue(condition: $config->isEnabled(schemaId: 4, schemaSlug: null));
		$this->assertTrue(condition: $config->isEnabled(schemaId: 9, schemaSlug: 'besluit'));
		$this->assertTrue(condition: $config->isEnabled(schemaId: 7, schemaSlug: 'besluit'));
		$this->assertFalse(condition: $config->isEnabled(schemaId: 7, schemaSlug: null));
		$this->assertFalse(condition: $config->isEnabled(schemaId: 9, schemaSlug: 'zaak'));
	}//end testASchemaEntryEnablesByIdOrSlug()

	/**
	 * The register-wide list enables a schema by id or slug, but only when the switch is on.
	 *
	 * @return void
	 */
	public function testTheRegisterWideListNeedsItsSwitch(): void {
		$listed = ['enableMagicMapping' => true, 'magicMappingSchemas' => ['4', 'besluit']];

		$config = new MagicMappingConfig(config: $listed);
		$this->assertTrue(condition: $config->isEnabled(schemaId: 4, schemaSlug: null));
		$this->assertTrue(condition: $config->isEnabled(schemaId: 9, schemaSlug: 'besluit'));
		$this->assertFalse(condition: $config->isEnabled(schemaId: 5, schemaSlug: 'zaak'));

		$switchedOff = new MagicMappingConfig(config: ['enableMagicMapping' => false] + $listed);
		$this->assertFalse(condition: $switchedOff->isEnabled(schemaId: 4, schemaSlug: 'besluit'));

		$this->assertTrue(condition: $config->isAutoCreateTable(schemaId: 4, schemaSlug: null), message: 'a listed schema without an entry auto-creates');
	}//end testTheRegisterWideListNeedsItsSwitch()

	/**
	 * Auto-create follows the first entry, slug before id, and does not fall back to the list once an entry exists.
	 *
	 * @return void
	 */
	public function testAutoCreateFollowsTheFirstEntry(): void {
		$config = new MagicMappingConfig(
			config: [
				'enableMagicMapping' => true,
				'magicMappingSchemas' => ['4'],
				'schemas' => [
					4 => ['magicMapping' => true],
					'besluit' => ['magicMapping' => true, 'autoCreateTable' => true],
				],
			]
		);

		$this->assertFalse(condition: $config->isAutoCreateTable(schemaId: 4, schemaSlug: null));
		$this->assertTrue(condition: $config->isAutoCreateTable(schemaId: 4, schemaSlug: 'besluit'));
	}//end testAutoCreateFollowsTheFirstEntry()

	/**
	 * The enabled schema ids are those whose entry switches mapping on.
	 *
	 * @return void
	 */
	public function testTheEnabledSchemaIds(): void {
		$schemas = ['4' => ['magicMapping' => true], 7 => ['magicMapping' => false], 9 => ['magicMapping' => true]];
		$config  = new MagicMappingConfig(config: ['schemas' => $schemas]);

		$this->assertSame(expected: [4, 9], actual: $config->enabledSchemaIds());
	}//end testTheEnabledSchemaIds()

	/**
	 * An entry is built with its comment only when one is given, and placed without changing the original.
	 *
	 * @return void
	 */
	public function testAnEntryIsBuiltAndPlaced(): void {
		$config = new MagicMappingConfig(config: ['enableMagicMapping' => false]);

		$entry = $config->entry(autoCreateTable: true, comment: 'Grote tabel');
		$this->assertSame(expected: ['magicMapping' => true, 'autoCreateTable' => true, 'comment' => 'Grote tabel'], actual: $entry);
		$this->assertSame(expected: ['magicMapping' => true, 'autoCreateTable' => false], actual: $config->entry(autoCreateTable: false, comment: null));

		$this->assertSame(expected: ['enableMagicMapping' => false, 'schemas' => [4 => $entry]], actual: $config->with(schemaId: 4, entry: $entry));
		$this->assertSame(expected: [], actual: $config->enabledSchemaIds());
	}//end testAnEntryIsBuiltAndPlaced()

	/**
	 * Disabling switches an existing entry off and keeps its other keys; an unknown schema answers null.
	 *
	 * @return void
	 */
	public function testDisablingSwitchesAnEntryOff(): void {
		$config = new MagicMappingConfig(config: ['schemas' => [4 => ['magicMapping' => true, 'autoCreateTable' => true]]]);

		$this->assertSame(expected: ['schemas' => [4 => ['magicMapping' => false, 'autoCreateTable' => true]]], actual: $config->withDisabled(schemaId: 4));
		$this->assertNull(actual: $config->withDisabled(schemaId: 5));
	}//end testDisablingSwitchesAnEntryOff()
}//end class
