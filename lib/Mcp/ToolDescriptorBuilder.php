<?php

/**
 * Builds one MCP tool descriptor from an attributed method (ADR-063 chain 3/3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp;

use OCA\OpenRegister\Mcp\Attribute\McpTool;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Turns one `#[McpTool]` method into its descriptor: id, name, description and input and output schema.
 *
 * Split from AttributeToolScanner, which finds the methods; this reads what each one declares.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class ToolDescriptorBuilder {

	/**
	 * Build one descriptor for an attributed method: the inferred core, the
	 * output schema when inferable, then the author-declared extras.
	 *
	 * @param MethodScanRun $run       The owning app, the declaring class and the attributed method.
	 * @param McpTool       $attribute The resolved attribute instance.
	 *
	 * @return array{id: string, name: string, description: string, inputSchema: array,
	 *         outputSchema?: array, class: class-string, method: string, paramNames: list<string>,
	 *         readOnlyHint?: bool, destructiveHint?: bool, idempotentHint?: bool, scope?: string}
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — Attribute with defaults infers name and description)
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-005 — Attribute-declared hints/scope reach both MCP surfaces)
	 */
	public function build(MethodScanRun $run, McpTool $attribute): array {
		$method   = $run->method;
		$docLines = ToolDocblock::lines(docComment: $method->getDocComment());
		$name     = $attribute->name ?? $method->getName();

		$descriptor = [
			'id' => $run->subject->appId . '.' . $name,
			'name' => $name,
			'description' => $this->describe(run: $run, attribute: $attribute),
			'inputSchema' => $this->inferInputSchema(method: $method, docParams: ToolDocblock::params(docLines: $docLines)),
			'class' => $run->subject->className,
			'method' => $method->getName(),
			'paramNames' => $this->paramNames(method: $method),
		];

		return ($descriptor + $this->outputSchemaOf(method: $method) + ToolDescriptorExtras::of(attribute: $attribute, method: $method));
	}//end build()

	/**
	 * The declared description, else the docblock summary, else a placeholder.
	 *
	 * @param MethodScanRun $run       The declaring class and the attributed method.
	 * @param McpTool       $attribute The attribute instance.
	 *
	 * @return string The description.
	 */
	private function describe(MethodScanRun $run, McpTool $attribute): string {
		$docLines    = ToolDocblock::lines(docComment: $run->method->getDocComment());
		$description = $attribute->description ?? ToolDocblock::summary(docLines: $docLines);
		if ($description === null || $description === '') {
			$description = sprintf('%s::%s (no description declared).', $run->subject->className, $run->method->getName());
		}

		return $description;
	}//end describe()

	/**
	 * The method's parameter names, in order.
	 *
	 * @param ReflectionMethod $method The attributed method.
	 *
	 * @return list<string> The names.
	 */
	private function paramNames(ReflectionMethod $method): array {
		return array_map(
			callback: static fn (ReflectionParameter $param): string => $param->getName(),
			array: $method->getParameters()
		);
	}//end paramNames()

	/**
	 * Infer the `inputSchema` from the method's parameter type hints and
	 * docblock `@param` tags. Parameters without a default value are
	 * `required` (REQ-ATTR-001).
	 *
	 * @param ReflectionMethod $method The attributed method.
	 * @param array<string, string> $docParams Parameter name → docblock description.
	 *
	 * @return array<string, mixed> JSON-Schema-shaped input schema.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
	 */
	private function inferInputSchema(ReflectionMethod $method, array $docParams): array {
		$properties = [];
		$required   = [];
		foreach ($method->getParameters() as $param) {
			$properties[$param->getName()] = $this->paramSchema(param: $param, description: ($docParams[$param->getName()] ?? ''));
			if ($param->isOptional() === false) {
				$required[] = $param->getName();
			}
		}

		$schema = ['type' => 'object', 'properties' => $properties];
		if ($required !== []) {
			$schema['required'] = $required;
		}

		return $schema;
	}//end inferInputSchema()

	/**
	 * JSON-Schema-shaped property for a single parameter, from its PHP type
	 * hint and its docblock description.
	 *
	 * @param ReflectionParameter $param       The parameter to describe.
	 * @param string              $description The `@param` description, or ''.
	 *
	 * @return array<string, mixed> The property schema (possibly empty when nothing can be inferred).
	 */
	private function paramSchema(ReflectionParameter $param, string $description): array {
		$property = [];
		$jsonType = ReflectionJsonType::of(type: $param->getType());
		if ($jsonType !== null) {
			$property['type'] = $jsonType;
		}

		if ($description !== '') {
			$property['description'] = $description;
		}

		return $property;
	}//end paramSchema()

	/**
	 * The `outputSchema` descriptor key, when an output schema is inferable.
	 *
	 * @param ReflectionMethod $method The attributed method.
	 *
	 * @return array{outputSchema?: array<string, mixed>}
	 */
	private function outputSchemaOf(ReflectionMethod $method): array {
		$outputSchema = $this->inferOutputSchema(method: $method);
		if ($outputSchema === null) {
			return [];
		}

		return ['outputSchema' => $outputSchema];
	}//end outputSchemaOf()

	/**
	 * Best-effort `outputSchema` from the return type.
	 * Omitted (null) for untyped/void/mixed/bare-array returns per
	 * design.md's "best-effort" contract.
	 *
	 * @param ReflectionMethod $method The attributed method.
	 *
	 * @return array<string, mixed>|null The output schema, or null when not inferable.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — outputSchema inferred from return type / @return where available)
	 */
	private function inferOutputSchema(ReflectionMethod $method): ?array {
		$type = $method->getReturnType();
		if (($type instanceof ReflectionNamedType) === false) {
			return null;
		}

		$jsonType = ReflectionJsonType::named(type: $type);
		if ($jsonType === null || $jsonType === 'array') {
			// Untyped array / mixed / void — too little information to be
			// useful; deliberately omitted (design.md "best-effort").
			return null;
		}

		return ['type' => ReflectionJsonType::of(type: $type)];
	}//end inferOutputSchema()
}//end class
