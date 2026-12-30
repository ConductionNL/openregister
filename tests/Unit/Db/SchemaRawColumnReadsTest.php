<?php

/**
 * Schema getters on the raw column values a database row can leave behind:
 * a NULL `required`, JSON strings in `configuration` and `facets`, and a JSON-string `required` passed to the setter.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
class SchemaRawColumnReadsTest extends TestCase {

	/**
	 * Write a raw column value, bypassing the setter.
	 *
	 * @param Schema $schema The schema.
	 * @param string $field  The property name.
	 * @param mixed  $value  The raw value.
	 *
	 * @return void
	 */
	private function setRaw(Schema $schema, string $field, mixed $value): void {
		$property = new ReflectionProperty(Schema::class, $field);
		$property->setValue($schema, $value);
	}//end setRaw()

	/**
	 * A NULL `required` reads as an empty list.
	 *
	 * @return void
	 */
	public function testNullRequiredReadsAsEmptyList(): void {
		$schema = new Schema();
		$this->setRaw($schema, 'required', null);

		$this->assertSame([], $schema->getRequired());
	}//end testNullRequiredReadsAsEmptyList()

	/**
	 * The setter decodes a JSON-string list and marks the field updated.
	 *
	 * @return void
	 */
	public function testSetRequiredDecodesJsonList(): void {
		$schema = new Schema();
		$schema->setRequired('["title"]');

		$this->assertSame(['title'], $schema->getRequired());
		$this->assertArrayHasKey('required', $schema->getUpdatedFields());
	}//end testSetRequiredDecodesJsonList()

	/**
	 * The setter turns a JSON string that is not a list into an empty list.
	 *
	 * @return void
	 */
	public function testSetRequiredWithInvalidJsonStoresEmptyList(): void {
		$schema = new Schema();
		$schema->setRequired('{broken');

		$this->assertSame([], $schema->getRequired());
	}//end testSetRequiredWithInvalidJsonStoresEmptyList()

	/**
	 * A configuration string that is not valid JSON reads as null.
	 *
	 * @return void
	 */
	public function testInvalidJsonConfigurationReadsAsNull(): void {
		$schema = new Schema();
		$this->setRaw($schema, 'configuration', '{broken');

		$this->assertNull($schema->getConfiguration());
	}//end testInvalidJsonConfigurationReadsAsNull()

	/**
	 * A valid JSON configuration string is decoded on read.
	 *
	 * @return void
	 */
	public function testJsonConfigurationIsDecodedOnRead(): void {
		$schema = new Schema();
		$this->setRaw($schema, 'configuration', '{"objectNameField":"title"}');

		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
	}//end testJsonConfigurationIsDecodedOnRead()

	/**
	 * A JSON-string facets column is decoded on read; invalid JSON reads as null.
	 *
	 * @return void
	 */
	public function testFacetsStringColumnIsDecodedOrNull(): void {
		$schema = new Schema();
		$this->setRaw($schema, 'facets', '{"status":{"type":"terms"}}');
		$this->assertSame(['status' => ['type' => 'terms']], $schema->getFacets());

		$this->setRaw($schema, 'facets', '{broken');
		$this->assertNull($schema->getFacets());
	}//end testFacetsStringColumnIsDecodedOrNull()
}//end class
