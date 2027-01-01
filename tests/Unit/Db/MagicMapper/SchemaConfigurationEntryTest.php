<?php

/**
 * SchemaConfigurationEntry tells a schema keyword from a property of the same name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\SchemaConfigurationEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\SchemaConfigurationEntry::class)]
final class SchemaConfigurationEntryTest extends TestCase {

	public function testAKeywordHoldingAListOrAStringConfiguresTheSchema(): void {
		$this->assertTrue(SchemaConfigurationEntry::matches(name: 'required', config: ['title']));
		$this->assertTrue(SchemaConfigurationEntry::matches(name: 'required', config: []));
		$this->assertTrue(SchemaConfigurationEntry::matches(name: 'objectNameField', config: 'title'));
	}

	public function testAKeywordHoldingADefinitionObjectIsAProperty(): void {
		$this->assertFalse(SchemaConfigurationEntry::matches(name: 'required', config: ['type' => 'boolean']));
		$this->assertFalse(SchemaConfigurationEntry::matches(name: 'objectSummaryField', config: ['type' => 'string']));
	}

	public function testDollarKeysAreNeverAProperty(): void {
		$this->assertTrue(SchemaConfigurationEntry::matches(name: '$schema', config: ['type' => 'string']));
		$this->assertTrue(SchemaConfigurationEntry::matches(name: '$id', config: 'https://example.org/s'));
	}

	public function testOtherNamesAreAlwaysAProperty(): void {
		$this->assertFalse(SchemaConfigurationEntry::matches(name: 'title', config: 'x'));
		$this->assertFalse(SchemaConfigurationEntry::matches(name: 'type', config: []));
		$this->assertFalse(SchemaConfigurationEntry::matches(name: 0, config: []));
	}

	public function testMagicSchemaColumnsKeepsTheSameAnswer(): void {
		$this->assertSame(SchemaConfigurationEntry::FIELDS, MagicSchemaColumns::CONFIGURATION_FIELDS);
		$this->assertTrue(MagicSchemaColumns::isConfigurationEntry(name: 'required', config: ['a']));
		$this->assertFalse(MagicSchemaColumns::isConfigurationEntry(name: 'required', config: ['type' => 'boolean']));
	}
}//end class
