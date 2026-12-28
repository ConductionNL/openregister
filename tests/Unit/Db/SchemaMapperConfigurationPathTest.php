<?php

/**
 * A schema's name and description fields may be dot-notation paths.
 *
 * The reader (MetadataHydrationHandler::getValueFromPath) walks
 * `description.nl.longDescription` into an object property, but the save-time
 * check compared the whole path with the top-level property keys and refused
 * the schema. opencatalogi's `publiccode` schema was rejected on every import
 * for it. These tests drive the private `validateConfigurationFields()`
 * directly, because the public insert/update paths are DB-bound.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields;
use PHPUnit\Framework\TestCase;

/**
 * Save-time check of objectNameField and objectDescriptionField paths.
 *
 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
 */
class SchemaMapperConfigurationPathTest extends TestCase {

	/**
	 * Run the private check against a schema with these properties and configuration.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return void
	 */
	private function validate(array $configuration): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name'        => ['type' => 'string'],
				'description' => ['type' => 'object'],
			]
		);
		$schema->setConfiguration($configuration);

		(new ConfigurationFields(schema: $schema))->validate();
	}//end validate()

	/**
	 * The publiccode shape: fallbacks that are paths into an object property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
	 */
	public function testAFallbackOfPathsIntoAnObjectPropertyIsAccepted(): void {
		$refusal = $this->refusalOf(['objectNameField' => 'name', 'objectDescriptionField' => 'description.nl.longDescription | description.en.longDescription']);

		// Pair: testAPathIntoAPropertyTheSchemaDoesNotHaveIsRefused, 'summary' for 'description'.
		$this->assertNull($refusal);
	}//end testAFallbackOfPathsIntoAnObjectPropertyIsAccepted()

	/**
	 * A single path into an object property is accepted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
	 */
	public function testASinglePathIntoAnObjectPropertyIsAccepted(): void {
		$refusal = $this->refusalOf(['objectDescriptionField' => 'description.en.longDescription']);

		// Pair: testASinglePathIntoAPropertyTheSchemaDoesNotHaveIsRefused.
		$this->assertNull($refusal);
	}//end testASinglePathIntoAnObjectPropertyIsAccepted()

	/**
	 * Refusal pair for the single-path case: the same path rooted in a
	 * property the schema does not have is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
	 */
	public function testASinglePathIntoAPropertyTheSchemaDoesNotHaveIsRefused(): void {
		$refusal = $this->refusalOf(['objectDescriptionField' => 'summary.en.longDescription']);

		$this->assertInstanceOf(Exception::class, $refusal);
		$this->assertStringContainsString('objectDescriptionField', $refusal->getMessage());
	}//end testASinglePathIntoAPropertyTheSchemaDoesNotHaveIsRefused()

	/**
	 * Run the check and return its refusal, or null when the configuration is accepted.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return Exception|null The refusal.
	 */
	private function refusalOf(array $configuration): ?Exception {
		try {
			$this->validate($configuration);
		} catch (Exception $refusal) {
			return $refusal;
		}

		return null;
	}//end refusalOf()

	/**
	 * Control: a path whose first segment is no property is still refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
	 */
	public function testAPathIntoAPropertyTheSchemaDoesNotHaveIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("None of the fallback fields in objectDescriptionField");

		$this->validate(['objectDescriptionField' => 'summary.nl.longDescription | summary.en.longDescription']);
	}//end testAPathIntoAPropertyTheSchemaDoesNotHaveIsRefused()

	/**
	 * Control: a plain name that is no property is still refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-configuration-paths/spec.md#requirement-a-name-or-description-field-may-be-a-dot-notation-path-req-scp-001
	 */
	public function testAPlainNameTheSchemaDoesNotHaveIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("('title') does not exist as a property");

		$this->validate(['objectNameField' => 'title']);
	}//end testAPlainNameTheSchemaDoesNotHaveIsRefused()
}//end class
