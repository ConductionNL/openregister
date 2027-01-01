<?php

/**
 * OpenRegister tool invocation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tool
 * @package  OCA\OpenRegister\Tool
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Mcp\Tool;

use BadMethodCallException;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * How a tool function is invoked: the method a function name calls, the
 * signature its arguments bind to, the arguments it requires, and the class
 * name a log line shows.
 *
 * Stateless. Split out of AbstractTool (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ToolInvocation {
	/**
	 * The camelCase method of a snake_case function name, refused when the tool has no such method.
	 *
	 * @param object $tool The tool.
	 * @param string $name The function name, snake_case or camelCase.
	 *
	 * @return string The method name.
	 *
	 * @throws BadMethodCallException If the camelCase method doesn't exist.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function existingMethod(object $tool, string $name): string {
		$camelCaseMethod = lcfirst(str_replace('_', '', ucwords($name, '_')));
		if (method_exists($tool, $camelCaseMethod) === false) {
			// Method doesn't exist in either snake_case or camelCase format.
			throw new BadMethodCallException("Method {$name} (or {$camelCaseMethod}) does not exist");
		}

		return $camelCaseMethod;
	}//end existingMethod()

	/**
	 * The arguments as the binding signature takes them: matched by name or position, defaulted and type-cast.
	 *
	 * @param ReflectionMethod $target    The signature the arguments bind to.
	 * @param array<mixed>     $arguments The arguments the model sent.
	 *
	 * @return array<mixed> The typed arguments.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function typedArguments(ReflectionMethod $target, array $arguments): array {
		return (new ToolArgumentCoercer())->argumentsFor(method: $target, arguments: $arguments);
	}//end typedArguments()

	/**
	 * The signature a tool method's arguments bind to: the method, or the constructor of the operation it takes.
	 *
	 * @param object $tool       The tool.
	 * @param string $methodName The camelCase method name.
	 *
	 * @return ReflectionMethod The binding signature.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function bindingTarget(object $tool, string $methodName): ReflectionMethod {
		$method    = new ReflectionMethod($tool, $methodName);
		$operation = $this->operationClass(method: $method);
		if ($operation === null) {
			return $method;
		}

		return new ReflectionMethod($operation, '__construct');
	}//end bindingTarget()

	/**
	 * The operation class a tool method takes as its one parameter, if any.
	 *
	 * @param ReflectionMethod $method The tool method
	 *
	 * @return class-string<ToolOperation>|null The operation class, or null when the method takes its arguments one by one
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function operationClass(ReflectionMethod $method): ?string {
		$parameters = $method->getParameters();
		$type       = null;
		if (count($parameters) === 1) {
			$type = $parameters[0]->getType();
		}

		if ($type instanceof ReflectionNamedType === false || is_subclass_of($type->getName(), ToolOperation::class) === false) {
			return null;
		}

		return $type->getName();
	}//end operationClass()

	/**
	 * Refuse parameters that lack a required one; isset() checks both existence and a non-null value.
	 *
	 * @param array<string, mixed> $parameters Function parameters to validate
	 * @param array<string>        $required   Required parameter names
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If any required parameter is missing
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function requireParameters(array $parameters, array $required): void {
		foreach ($required as $param) {
			if (isset($parameters[$param]) === false) {
				throw new InvalidArgumentException("Missing required parameter: {$param}");
			}
		}
	}//end requireParameters()

	/**
	 * The class name a log line shows.
	 *
	 * @param object $tool The tool.
	 *
	 * @return string The short class name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function shortName(object $tool): string {
		return (new ReflectionClass($tool))->getShortName();
	}//end shortName()
}//end class
