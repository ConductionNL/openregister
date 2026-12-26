<?php

/**
 * ToolMethodSchema: the input and output JSON Schema an MCP tool's method declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\ToolMethodSchema;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Mcp\ToolMethodSchema
 * @uses   \OCA\OpenRegister\Mcp\ReflectionJsonType
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ToolMethodSchemaTest extends TestCase {

	/**
	 * The schema of one fixture method.
	 *
	 * @param string $method The method name.
	 *
	 * @return ToolMethodSchema
	 */
	private function schema(string $method): ToolMethodSchema {
		// A fixture whose methods stand for MCP tools.
		$tools = new class {

			/**
			 * Two required parameters and an optional nullable one; returns a count.
			 *
			 * @param string   $register The register.
			 * @param int      $limit    The page size.
			 * @param bool|null $deep    Whether to extend.
			 *
			 * @return int
			 */
			public function count(string $register, int $limit, ?bool $deep=null): int {
				return $limit;
			}//end count()

			/**
			 * No parameters; returns an untyped array.
			 *
			 * @return array
			 */
			public function listAll(): array {
				return [];
			}//end listAll()

			/**
			 * An untyped parameter; returns an object.
			 *
			 * @param mixed $anything Anything.
			 *
			 * @return self
			 */
			public function wrap($anything): self {
				return $this;
			}//end wrap()
		};

		return new ToolMethodSchema(method: new ReflectionMethod($tools, $method));
	}//end schema()

	/**
	 * The parameter names come in declaration order.
	 *
	 * @return void
	 */
	public function testParamNamesAreInDeclarationOrder(): void {
		$this->assertSame(['register', 'limit', 'deep'], $this->schema(method: 'count')->paramNames());
		$this->assertSame([], $this->schema(method: 'listAll')->paramNames());
	}//end testParamNamesAreInDeclarationOrder()

	/**
	 * Each parameter gets its JSON type and documented description; only the non-optional ones are required.
	 *
	 * @return void
	 */
	public function testTheInputSchemaTypesDescribesAndRequiresTheParameters(): void {
		$schema = $this->schema(method: 'count')->inferInputSchema(docParams: ['register' => 'The register.']);

		$this->assertSame(
			[
				'type' => 'object',
				'properties' => [
					'register' => ['type' => 'string', 'description' => 'The register.'],
					'limit' => ['type' => 'integer'],
					'deep' => ['type' => ['boolean', 'null']],
				],
				'required' => ['register', 'limit'],
			],
			$schema
		);
	}//end testTheInputSchemaTypesDescribesAndRequiresTheParameters()

	/**
	 * A method without parameters has no required list; an untyped parameter has no type.
	 *
	 * @return void
	 */
	public function testNoRequiredListWithoutParametersAndNoTypeWhenUntyped(): void {
		$this->assertSame(['type' => 'object', 'properties' => []], $this->schema(method: 'listAll')->inferInputSchema(docParams: []));
		$this->assertSame(
			['type' => 'object', 'properties' => ['anything' => []], 'required' => ['anything']],
			$this->schema(method: 'wrap')->inferInputSchema(docParams: [])
		);
	}//end testNoRequiredListWithoutParametersAndNoTypeWhenUntyped()

	/**
	 * A scalar or object return type becomes the output schema; an array return is left out.
	 *
	 * @return void
	 */
	public function testTheOutputSchemaIsTheReturnTypeUnlessItIsAnArray(): void {
		$this->assertSame(['outputSchema' => ['type' => 'integer']], $this->schema(method: 'count')->outputSchemaOf());
		$this->assertSame(['outputSchema' => ['type' => 'object']], $this->schema(method: 'wrap')->outputSchemaOf());
		$this->assertSame([], $this->schema(method: 'listAll')->outputSchemaOf());
	}//end testTheOutputSchemaIsTheReturnTypeUnlessItIsAnArray()
}//end class
