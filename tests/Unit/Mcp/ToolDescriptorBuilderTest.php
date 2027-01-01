<?php

/**
 * ToolDescriptorBuilder: the descriptor of an #[McpTool] method carries its id, name,
 * description, input schema from the signature and docblock, and an output schema only
 * when the return type says something useful.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\OpenRegister\Mcp\MethodScanRun;
use OCA\OpenRegister\Mcp\ToolDescriptorBuilder;
use OCA\OpenRegister\Mcp\ToolScanSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[UsesClass(\OCA\OpenRegister\Mcp\Attribute\McpTool::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\MethodScanRun::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ReflectionJsonType::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolDescriptorExtras::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolDocblock::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolScanSubject::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\ToolDescriptorBuilder::class)]
final class ToolDescriptorBuilderTest extends TestCase {

	/**
	 * Build the descriptor of one fixture method.
	 *
	 * @param string  $method    The fixture method.
	 * @param McpTool $attribute The attribute as declared.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function describe(string $method, McpTool $attribute): array {
		$subject = new ToolScanSubject(appId: 'demoapp', className: ToolDescriptorBuilderFixture::class, logger: new NullLogger());
		$run     = new MethodScanRun(subject: $subject, method: new ReflectionMethod(ToolDescriptorBuilderFixture::class, $method));

		return (new ToolDescriptorBuilder())->build(run: $run, attribute: $attribute);
	}//end describe()

	/**
	 * Without a declared name the method name is the tool name, and the id is app-scoped.
	 *
	 * @return void
	 */
	public function testIdNameClassAndMethodComeFromTheMethod(): void {
		$descriptor = $this->describe(method: 'findTitles', attribute: new McpTool());

		$this->assertSame('demoapp.findTitles', $descriptor['id']);
		$this->assertSame('findTitles', $descriptor['name']);
		$this->assertSame(ToolDescriptorBuilderFixture::class, $descriptor['class']);
		$this->assertSame('findTitles', $descriptor['method']);
		$this->assertSame(['title', 'limit', 'exact'], $descriptor['paramNames']);
	}//end testIdNameClassAndMethodComeFromTheMethod()

	/**
	 * A declared name renames the tool and its id, but the method stays the one called.
	 *
	 * @return void
	 */
	public function testDeclaredNameRenamesTheTool(): void {
		$descriptor = $this->describe(method: 'findTitles', attribute: new McpTool(name: 'search_titles'));

		$this->assertSame('demoapp.search_titles', $descriptor['id']);
		$this->assertSame('search_titles', $descriptor['name']);
		$this->assertSame('findTitles', $descriptor['method']);
	}//end testDeclaredNameRenamesTheTool()

	/**
	 * The description is the declared one, else the docblock summary, else a fallback naming the method.
	 *
	 * @return void
	 */
	public function testDescriptionFallsBackFromAttributeToDocblockToMethodName(): void {
		$declared = $this->describe(method: 'findTitles', attribute: new McpTool(description: 'Declared text.'));
		$this->assertSame('Declared text.', $declared['description']);

		$summary = $this->describe(method: 'findTitles', attribute: new McpTool());
		$this->assertSame('Find the titles that match.', $summary['description']);

		$fallback = $this->describe(method: 'undocumented', attribute: new McpTool());
		$this->assertSame(ToolDescriptorBuilderFixture::class.'::undocumented (no description declared).', $fallback['description']);
	}//end testDescriptionFallsBackFromAttributeToDocblockToMethodName()

	/**
	 * The input schema types each parameter, describes it from @param, and requires only the non-optional ones.
	 *
	 * @return void
	 */
	public function testInputSchemaFollowsTheSignatureAndDocblock(): void {
		$schema = $this->describe(method: 'findTitles', attribute: new McpTool())['inputSchema'];

		$this->assertSame('object', $schema['type']);
		$this->assertSame(['title'], $schema['required']);
		$this->assertSame('string', $schema['properties']['title']['type']);
		$this->assertSame('The text to look for.', $schema['properties']['title']['description']);
		$this->assertSame('integer', $schema['properties']['limit']['type']);
		$this->assertSame('boolean', $schema['properties']['exact']['type']);
	}//end testInputSchemaFollowsTheSignatureAndDocblock()

	/**
	 * A method whose parameters are all optional, or that has none, has no `required` list.
	 *
	 * @return void
	 */
	public function testNoRequiredListWithoutRequiredParameters(): void {
		$schema = $this->describe(method: 'undocumented', attribute: new McpTool())['inputSchema'];

		$this->assertSame(['type' => 'object', 'properties' => []], $schema);
	}//end testNoRequiredListWithoutRequiredParameters()

	/**
	 * An untyped parameter has no type in its schema, and one without @param has no description.
	 *
	 * @return void
	 */
	public function testUntypedParameterHasNoType(): void {
		$schema = $this->describe(method: 'loose', attribute: new McpTool())['inputSchema'];

		$this->assertSame([], $schema['properties']['anything']);
		$this->assertSame(['anything'], $schema['required']);
	}//end testUntypedParameterHasNoType()

	/**
	 * A scalar return type gives an output schema; an array, a missing or a void return gives none.
	 *
	 * @return void
	 */
	public function testOutputSchemaOnlyForAUsefulReturnType(): void {
		$this->assertSame(['type' => 'integer'], $this->describe(method: 'count', attribute: new McpTool())['outputSchema']);
		$this->assertArrayNotHasKey('outputSchema', $this->describe(method: 'findTitles', attribute: new McpTool()));
		$this->assertArrayNotHasKey('outputSchema', $this->describe(method: 'loose', attribute: new McpTool()));
		$this->assertArrayNotHasKey('outputSchema', $this->describe(method: 'undocumented', attribute: new McpTool()));
	}//end testOutputSchemaOnlyForAUsefulReturnType()

	/**
	 * Declared hints and scope are added to the descriptor.
	 *
	 * @return void
	 */
	public function testDeclaredExtrasAreAdded(): void {
		$descriptor = $this->describe(method: 'count', attribute: new McpTool(readOnlyHint: true, scope: 'register'));

		$this->assertTrue($descriptor['readOnlyHint']);
		$this->assertSame('register', $descriptor['scope']);
	}//end testDeclaredExtrasAreAdded()
}//end class

/**
 * Methods the builder describes.
 */
final class ToolDescriptorBuilderFixture {

	/**
	 * Find the titles that match.
	 *
	 * @param string $title The text to look for.
	 * @param int    $limit The most titles to return.
	 * @param bool   $exact Whether the whole title must match.
	 *
	 * @return array<int, string> The titles.
	 */
	public function findTitles(string $title, int $limit = 10, bool $exact = false): array {
		return [$title, (string)$limit, (string)$exact];
	}//end findTitles()

	public function undocumented(): void {
	}//end undocumented()

	/**
	 * Take anything.
	 *
	 * @return mixed What it was given.
	 */
	public function loose($anything) {
		return $anything;
	}//end loose()

	/**
	 * Count the titles.
	 *
	 * @return int The count.
	 */
	public function count(): int {
		return 3;
	}//end count()
}//end class
