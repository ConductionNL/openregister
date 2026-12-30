<?php

/**
 * Every schema of the BRP, KVK and BAG mock registers names its objects.
 *
 * The unified search titles a hit by the object's name and falls back to its
 * uuid. A schema whose objects carry none of the common name properties
 * (`naam`, `name`, `title`, `label`, `titel`) must say which property or
 * template names them, or a search for a company, a person or an address
 * answers with a list of uuids.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/base-register-search-names/specs/mock-registers/spec.md#requirement-every-base-register-schema-names-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversNothing]
class BaseRegisterSearchNamesTest extends TestCase {

	/**
	 * The property names an object's name is read from when a schema names none.
	 *
	 * @var list<string>
	 */
	private const COMMON_NAMES = ['naam', 'name', 'title', 'label', 'titel'];

	/**
	 * The mock base registers searched from the top bar.
	 *
	 * @var list<string>
	 */
	private const FILES = ['brp_register.json', 'kvk_register.json', 'bag_register.json'];

	/**
	 * Each schema either declares a valid name field or has a common name property.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/base-register-search-names/specs/mock-registers/spec.md#requirement-every-base-register-schema-names-its-objects
	 */
	public function testEverySchemaNamesItsObjects(): void {
		foreach (self::schemas() as $key => $definition) {
			$nameField  = ($definition['configuration']['objectNameField'] ?? null);
			$properties = array_keys($definition['properties'] ?? []);
			if (is_string($nameField) === false || trim($nameField) === '') {
				self::assertNotEmpty(
					array_intersect(self::COMMON_NAMES, $properties),
					$key . ' declares no objectNameField and has no common name property: its search hits read as uuids'
				);
				continue;
			}

			$schema = new Schema();
			$schema->setProperties($definition['properties']);
			$schema->setConfiguration($definition['configuration']);
			(new ConfigurationFields(schema: $schema))->validate();
			$this->addToAssertionCount(1);
		}
	}//end testEverySchemaNamesItsObjects()

	/**
	 * The declared names render to what a reader searches for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/base-register-search-names/specs/mock-registers/spec.md#requirement-every-base-register-schema-names-its-objects
	 */
	public function testTheNamesReadAsAPersonAnAddressAndABranch(): void {
		$cases = [
			'brp_register.json#ingeschreven-persoon' => [
				['voornamen' => 'Fenna Marije', 'voorvoegsel' => '', 'geslachtsnaam' => 'Roelofs'],
				'Fenna Marije Roelofs',
			],
			'brp_register.json#ingeschreven-persoon#voorvoegsel' => [
				['voornamen' => 'Sem', 'voorvoegsel' => 'de', 'geslachtsnaam' => 'Bruijn'],
				'Sem de Bruijn',
			],
			'bag_register.json#nummeraanduiding' => [
				['openbareRuimteNaam' => 'Oudegracht', 'huisnummer' => 12, 'huisletter' => 'a', 'postcode' => '3511 AB', 'woonplaatsNaam' => 'Utrecht'],
				'Oudegracht 12a, 3511 AB Utrecht',
			],
			'kvk_register.json#vestiging' => [
				['vestigingsnummer' => '000012345678', 'eersteHandelsnaam' => 'Bakkerij De Gouden Korst'],
				'Bakkerij De Gouden Korst',
			],
		];

		$schemas = self::schemas();
		$handler = new MetadataHydrationHandler(
			logger: new NullLogger(),
			cacheHandler: $this->createMock(CacheHandlerInterface::class)
		);
		foreach ($cases as $key => [$data, $expected]) {
			$schemaKey  = implode('#', array_slice(explode('#', $key), 0, 2));
			$definition = $schemas[$schemaKey];
			$name       = $handler->metadataText(
				fieldPath: $definition['configuration']['objectNameField'],
				source: new TemplateSource(data: $data, schemaProperties: $definition['properties'])
			);
			self::assertSame($expected, $name, $key);
		}
	}//end testTheNamesReadAsAPersonAnAddressAndABranch()

	/**
	 * The schemas of the mock base registers, as "<file>#<schema>".
	 *
	 * @return array<string, array<string, mixed>> The schema definitions.
	 */
	private static function schemas(): array {
		$out = [];
		foreach (self::FILES as $file) {
			$decoded = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/' . $file), true);
			self::assertIsArray($decoded, $file . ' must be valid JSON');
			foreach (($decoded['components']['schemas'] ?? []) as $name => $schema) {
				$out[$file . '#' . $name] = $schema;
			}
		}

		self::assertNotEmpty($out);

		return $out;
	}//end schemas()
}//end class
