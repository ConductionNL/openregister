<?php

/**
 * ConfigurationEntryRulesTest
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

use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The `shacl` block survives a schema save whole, and a refused block fails
 * the save instead of being dropped (shacl-validation REQ-SHV-002).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
class ConfigurationEntryRulesTest extends TestCase
{

	/**
	 * One valid slice.
	 *
	 * @return array<string, mixed> The slice.
	 */
	public static function slice(): array {
		return [
			'uuid'       => '6f1c2d3e-0000-4000-8000-000000000001',
			'title'      => 'Nummeraanduiding',
			'format'     => 'turtle',
			'body'       => "@prefix sh: <http://www.w3.org/ns/shacl#> .\n"
				."<https://example.org/S> a sh:NodeShape ; sh:targetClass <https://example.org/Nummeraanduiding> .\n",
			'sha256'     => str_repeat('3f', 32),
			'shapeCount' => 1,
			'targetIris' => ['https://example.org/Nummeraanduiding'],
			'source'     => ['kind' => 'url', 'url' => 'https://example.org/shapes.ttl', 'importedBy' => 'admin'],
		];
	}//end slice()

	/**
	 * A saved `shacl` block reads back the same, slice body and importedBy included.
	 *
	 * @return void
	 */
	public function testTheShaclBlockPassesThrough(): void {
		$block = ['mode' => 'warn', 'neighbourDepth' => 1, 'shapes' => [self::slice()]];

		$checked = (new ConfigurationCheck())->checked(
			configuration: ['objectNameField' => 'title', 'shacl' => $block],
			properties: ['title' => ['type' => 'string']]
		);

		$this->assertSame(expected: $block, actual: $checked['shacl']);
		$this->assertSame(expected: 'title', actual: $checked['objectNameField']);
	}//end testTheShaclBlockPassesThrough()

	/**
	 * The schema's RDF class IRI survives a save, so shapes can be sliced for it.
	 *
	 * @return void
	 */
	public function testTheRdfClassIriPassesThrough(): void {
		$checked = (new ConfigurationCheck())->checked(
			configuration: ['x-rdf-class' => 'https://lod.gemeentelijkgegevensmodel.nl/kern/bag/nummeraanduiding'],
			properties: ['title' => ['type' => 'string']]
		);

		$this->assertSame(expected: 'https://lod.gemeentelijkgegevensmodel.nl/kern/bag/nummeraanduiding', actual: $checked['x-rdf-class']);
	}//end testTheRdfClassIriPassesThrough()

	/**
	 * An unknown key fails the whole save with shacl_config_invalid naming it; it is never dropped.
	 *
	 * @return void
	 */
	public function testAnUnknownShaclKeyIsRefused(): void {
		try {
			(new ConfigurationCheck())->checked(
				configuration: ['objectNameField' => 'title', 'shacl' => ['mode' => 'warn', 'strict' => true]],
				properties: ['title' => ['type' => 'string']]
			);
			$this->fail(message: 'An unknown shacl key must refuse the save.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shacl_config_invalid', actual: $refusal->getErrorCode());
			$this->assertSame(expected: ['key' => 'strict'], actual: $refusal->getDetail());
			$this->assertSame(expected: 'shacl_config_invalid', actual: $refusal->getErrors()[0]['code']);
		}
	}//end testAnUnknownShaclKeyIsRefused()
}//end class
