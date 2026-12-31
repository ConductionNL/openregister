<?php

/**
 * Unit test for ToolInvocation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Tool
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/mcp-tool-derivation/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Tool;

use BadMethodCallException;
use InvalidArgumentException;
use OCA\OpenRegister\Mcp\Tool\ToolInvocation;
use OCA\OpenRegister\Mcp\Tool\ToolOperation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * An operation object a tool method can take as its only parameter.
 */
final class ToolInvocationTestOperation implements ToolOperation {

	public function __construct(public readonly string $uuid, public readonly int $limit=10) {
	}
}

/**
 * A tool with a plain method, an operation method and a method with two parameters.
 */
final class ToolInvocationTestTool {

	public function listObjects(string $register, int $limit=20): array {
		return [$register, $limit];
	}

	public function getObject(ToolInvocationTestOperation $operation): string {
		return $operation->uuid;
	}

	public function search(string $term): string {
		return $term;
	}
}

#[CoversClass(\OCA\OpenRegister\Mcp\Tool\ToolInvocation::class)]
class ToolInvocationTest extends TestCase {

	/**
	 * The invocation helper under test.
	 *
	 * @var ToolInvocation
	 */
	private ToolInvocation $invocation;

	protected function setUp(): void {
		$this->invocation = new ToolInvocation();
	}

	public function testASnakeCaseNameResolvesToTheCamelCaseMethod(): void {
		$tool = new ToolInvocationTestTool();

		$this->assertSame(expected: 'listObjects', actual: $this->invocation->existingMethod(tool: $tool, name: 'list_objects'));
		$this->assertSame(expected: 'search', actual: $this->invocation->existingMethod(tool: $tool, name: 'search'));
		$this->assertSame(expected: 'getObject', actual: $this->invocation->existingMethod(tool: $tool, name: 'getObject'));
	}

	public function testAnUnknownMethodIsRefusedNamingBothSpellings(): void {
		$this->expectException(exception: BadMethodCallException::class);
		$this->expectExceptionMessage(message: 'Method delete_object (or deleteObject) does not exist');

		$this->invocation->existingMethod(tool: new ToolInvocationTestTool(), name: 'delete_object');
	}

	public function testAPlainMethodIsItsOwnBindingTarget(): void {
		$target = $this->invocation->bindingTarget(tool: new ToolInvocationTestTool(), methodName: 'listObjects');

		$this->assertSame(expected: 'listObjects', actual: $target->getName());
		$this->assertSame(expected: ToolInvocationTestTool::class, actual: $target->getDeclaringClass()->getName());
	}

	public function testAnOperationMethodBindsToTheOperationConstructor(): void {
		$target = $this->invocation->bindingTarget(tool: new ToolInvocationTestTool(), methodName: 'getObject');

		$this->assertSame(expected: '__construct', actual: $target->getName());
		$this->assertSame(expected: ToolInvocationTestOperation::class, actual: $target->getDeclaringClass()->getName());
	}

	public function testOnlyASingleOperationParameterNamesAnOperationClass(): void {
		$this->assertSame(
			expected: ToolInvocationTestOperation::class,
			actual: $this->invocation->operationClass(method: new ReflectionMethod(ToolInvocationTestTool::class, 'getObject'))
		);
		$this->assertNull(actual: $this->invocation->operationClass(method: new ReflectionMethod(ToolInvocationTestTool::class, 'search')));
		$this->assertNull(actual: $this->invocation->operationClass(method: new ReflectionMethod(ToolInvocationTestTool::class, 'listObjects')));
	}

	public function testRequiredParametersMustAllBeSet(): void {
		$this->invocation->requireParameters(parameters: ['register' => 'r', 'schema' => 's'], required: ['register', 'schema']);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Missing required parameter: schema');

		$this->invocation->requireParameters(parameters: ['register' => 'r', 'schema' => null], required: ['register', 'schema']);
	}

	public function testTheShortNameDropsTheNamespace(): void {
		$this->assertSame(expected: 'ToolInvocationTestTool', actual: $this->invocation->shortName(tool: new ToolInvocationTestTool()));
	}

	public function testTypedArgumentsFollowTheTargetSignature(): void {
		$target    = new ReflectionMethod(ToolInvocationTestTool::class, 'listObjects');

		$this->assertSame(
			expected: ['people', 5],
			actual: $this->invocation->typedArguments(target: $target, arguments: ['register' => 'people', 'limit' => '5'])
		);
		$this->assertSame(
			expected: ['people', 20],
			actual: $this->invocation->typedArguments(target: $target, arguments: ['register' => 'people', 'limit' => 'null'])
		);
	}
}//end class
