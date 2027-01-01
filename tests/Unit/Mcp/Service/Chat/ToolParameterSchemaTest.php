<?php

/**
 * ToolParameterSchema tests.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use OCA\OpenRegister\Mcp\Service\Chat\ToolParameterSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * JSON-schema parameter definitions become LLPhant parameters: scalars as
 * they are, objects with nested properties, free-form objects as a JSON
 * string, and arrays by their item type.
 *
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\ToolParameterSchema::class)]
class ToolParameterSchemaTest extends TestCase {

	/**
	 * A scalar keeps its type, description, enum and format; a non-array definition is an empty string parameter.
	 *
	 * @return void
	 */
	public function testAScalarKeepsItsSchema(): void {
		$schema = new ToolParameterSchema();
		$param = $schema->parameterFor(name: 'status', def: ['type' => 'string', 'description' => 'The status', 'enum' => ['a', 'b'], 'format' => 'uuid']);

		$this->assertSame(['status', 'string', 'The status', ['a', 'b'], 'uuid'], [$param->name, $param->type, $param->description, $param->enum, $param->format]);

		$bare = $schema->parameterFor(name: 3, def: 'not a schema');
		$this->assertSame(['3', 'string', ''], [$bare->name, $bare->type, $bare->description]);
	}//end testAScalarKeepsItsSchema()

	/**
	 * An object with properties carries them as nested parameters.
	 *
	 * @return void
	 */
	public function testAnObjectCarriesItsProperties(): void {
		$param = (new ToolParameterSchema())->parameterFor(
			name: 'filter',
			def: ['type' => 'object', 'properties' => ['owner' => ['type' => 'string'], 'limit' => ['type' => 'integer']]]
		);

		$this->assertSame('object', $param->type);
		$this->assertSame(['owner', 'limit'], array_map(static fn ($p) => $p->name, $param->itemsOrProperties));
		$this->assertSame('integer', $param->itemsOrProperties[1]->type);
	}//end testAnObjectCarriesItsProperties()

	/**
	 * An object without properties is passed as a JSON string, its description saying so.
	 *
	 * @return void
	 */
	public function testAFreeFormObjectIsAJsonString(): void {
		$schema = new ToolParameterSchema();
		$described = $schema->parameterFor(name: 'data', def: ['type' => 'object', 'description' => 'The data']);
		$plain = $schema->parameterFor(name: 'data', def: ['type' => 'object']);

		$this->assertSame(['string', 'The data (pass as a JSON object).', null], [$described->type, $described->description, $described->itemsOrProperties]);
		$this->assertSame('A JSON object.', $plain->description);
	}//end testAFreeFormObjectIsAJsonString()

	/**
	 * An array names its item type, carries object item properties, and falls back to string items.
	 *
	 * @return void
	 */
	public function testAnArrayDescribesItsItems(): void {
		$schema = new ToolParameterSchema();

		$this->assertSame('integer', $schema->parameterFor(name: 'ids', def: ['type' => 'array', 'items' => ['type' => 'integer']])->itemsOrProperties);
		$this->assertSame('string', $schema->parameterFor(name: 'tags', def: ['type' => 'array'])->itemsOrProperties);
		$this->assertSame('string', $schema->parameterFor(name: 'rows', def: ['type' => 'array', 'items' => ['type' => 'object']])->itemsOrProperties);

		$rows = $schema->parameterFor(name: 'rows', def: ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]]]);
		$this->assertSame('id', $rows->itemsOrProperties[0]->name);
	}//end testAnArrayDescribesItsItems()
}//end class
