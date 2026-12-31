<?php

/**
 * Scenario of data-import-export: an administrator flags a schema exportable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md#scenario-an-administrator-flags-a-schema-exportable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A schema saved with `configuration.exportable` reads back with the flag in both places.
 */
#[CoversClass(Schema::class)]
#[CoversClass(Schema\SchemaJson::class)]
#[CoversClass(Schema\TopLevelConfigurationFold::class)]
final class SchemaExportableFlagScenarioTest extends TestCase {

	/**
	 * The body of `PUT /api/schemas/{id}` with `configuration: { "exportable": true }`, hydrated and read back.
	 *
	 * @return void
	 */
	public function testAFlagSavedInConfigurationIsReadInConfigurationAndAtTheTopLevel(): void {
		$schema = new Schema();
		$schema->hydrate(object: ['title' => 'contract', 'configuration' => ['exportable' => true]]);

		$json = $schema->jsonSerialize();

		$this->assertTrue($json['configuration']['exportable']);
		$this->assertTrue($json['exportable']);
	}//end testAFlagSavedInConfigurationIsReadInConfigurationAndAtTheTopLevel()

	/**
	 * Saving the configuration without the flag reads back as not exportable in both places.
	 *
	 * @return void
	 */
	public function testAConfigurationWithoutTheFlagIsNotExportable(): void {
		$schema = new Schema();
		$schema->hydrate(object: ['title' => 'contract', 'configuration' => ['exportable' => false]]);

		$json = $schema->jsonSerialize();

		$this->assertFalse($json['configuration']['exportable']);
		$this->assertFalse($json['exportable']);
	}//end testAConfigurationWithoutTheFlagIsNotExportable()
}//end class
