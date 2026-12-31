<?php

/**
 * SchemaHydrateConfigurationOrderTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * hydrate() checks a configuration against the properties the same write
 * leaves, whatever order the body lists `configuration` and `properties` in.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\WriteOnlyPathsDeclaration::class)]
class SchemaHydrateConfigurationOrderTest extends TestCase {
	private const CONFIGURATION = ['objectNameField' => 'title', 'x-openregister-writeonly-paths' => ['secret.key']];

	private const PROPERTIES = ['title' => ['type' => 'string'], 'secret' => ['type' => 'object']];

	/**
	 * A stored schema that has only a title property.
	 *
	 * @return Schema The schema.
	 */
	private static function stored(): Schema {
		return CheckedSchema::settled((new Schema())->hydrate(['title' => 't', 'properties' => ['title' => ['type' => 'string']], 'configuration' => ['objectNameField' => 'title']]));
	}

	public function testAWriteOnlyPathToAPropertyAddedInTheSameBodyIsKeptWhenTheConfigurationComesFirst(): void {
		$schema = CheckedSchema::settled(self::stored()->hydrate(['configuration' => self::CONFIGURATION, 'properties' => self::PROPERTIES]));

		$this->assertSame(self::CONFIGURATION, $schema->getConfiguration());
		$this->assertSame(self::PROPERTIES, $schema->getProperties());
	}

	public function testTheOrderOfTheKeysDoesNotChangeTheOutcome(): void {
		$configurationFirst = CheckedSchema::settled(self::stored()->hydrate(['configuration' => self::CONFIGURATION, 'properties' => self::PROPERTIES]));
		$propertiesFirst    = CheckedSchema::settled(self::stored()->hydrate(['properties' => self::PROPERTIES, 'configuration' => self::CONFIGURATION]));

		$this->assertSame($propertiesFirst->getConfiguration(), $configurationFirst->getConfiguration());
	}

	public function testAPathToAPropertyTheSameBodyRemovesIsRefusedWhicheverComesFirst(): void {
		$stored = CheckedSchema::settled((new Schema())->hydrate(['properties' => self::PROPERTIES, 'configuration' => self::CONFIGURATION]));
		$this->assertSame(self::CONFIGURATION, $stored->getConfiguration());

		CheckedSchema::settled($stored->hydrate(['configuration' => self::CONFIGURATION, 'properties' => ['title' => ['type' => 'string']]]));

		$this->assertNull($stored->getConfiguration(), 'checked against the properties this write leaves, as when properties come first');
	}

	public function testABodyWithoutPropertiesIsCheckedAgainstTheStoredOnes(): void {
		$stored = CheckedSchema::settled((new Schema())->hydrate(['properties' => self::PROPERTIES]));

		CheckedSchema::settled($stored->hydrate(['configuration' => self::CONFIGURATION, 'title' => 'renamed']));

		$this->assertSame(self::CONFIGURATION, $stored->getConfiguration());
		$this->assertSame('renamed', $stored->getTitle());
	}
}
