<?php

/**
 * ShaclLenientSaveTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A refused shacl block on a hydrated configuration (the updateFromArray path the
 * attach writes through) fails the save and keeps the stored configuration, rather
 * than nulling the whole configuration with no error.
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\AuthorizationCheckState::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\DeclarationChecks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationRule::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ShaclValuePath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelConfigurationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ShaclLenientSaveTest extends TestCase
{

	/**
	 * An oversized slice through hydrate is refused, and the configuration before it stays.
	 *
	 * @return void
	 */
	public function testARefusedBlockOnAHydratedSaveFailsAndKeepsTheConfiguration(): void {
		$before = ['x-rdf-class' => 'https://example.org/P', 'objectNameField' => 'title'];
		$schema = new Schema();
		$schema->hydrate(object: ['configuration' => $before]);
		(new ConfigurationCheck())->settle(schema: $schema);

		$slice = array_merge(ConfigurationEntryRulesTest::slice(), ['body' => str_repeat('#', (ShaclConfigurationRule::SLICE_BYTES + 1))]);
		$schema->hydrate(object: ['configuration' => $before + ['shacl' => ['shapes' => [$slice]]]]);
		try {
			(new ConfigurationCheck())->settle(schema: $schema);
			$this->fail(message: 'An oversized shacl slice must fail the save.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shapes_too_large', actual: $refusal->getErrorCode());
		}

		$this->assertSame(expected: $before, actual: $schema->getConfiguration());
	}//end testARefusedBlockOnAHydratedSaveFailsAndKeepsTheConfiguration()

	/**
	 * A valid block on a hydrated save is kept as given.
	 *
	 * @return void
	 */
	public function testAValidBlockOnAHydratedSaveIsKept(): void {
		$configuration = ['x-rdf-class' => 'https://example.org/P', 'shacl' => ['mode' => 'warn', 'shapes' => [ConfigurationEntryRulesTest::slice()]]];
		$schema        = new Schema();
		$schema->hydrate(object: ['configuration' => $configuration]);
		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertSame(expected: $configuration['shacl'], actual: $schema->getConfiguration()['shacl']);
	}//end testAValidBlockOnAHydratedSaveIsKept()
}//end class
