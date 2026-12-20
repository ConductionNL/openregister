<?php

/**
 * The input and output schemas of one `#[McpTool]` method, inferred by reflection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp;

use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Reads AttributeToolScanner's schemas off one attributed method.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
 */
final class ToolMethodSchema {

	/**
	 * Constructor.
	 *
	 * @param ReflectionMethod $method The attributed method.
	 */
	public function __construct(
		private readonly ReflectionMethod $method,
	) {
	}//end __construct()

	/**
	 * The method's parameter names, in order.
	 *
	 *
	 * @return list<string> The names.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
	 */
	public function paramNames(): array {
		return array_map(
			callback: static fn (ReflectionParameter $param): string => $param->getName(),
			array: $this->method->getParameters()
		);
	}//end paramNames()

	/**
	 * Infer the `inputSchema` from the method's parameter type hints and
	 * docblock `@param` tags. Parameters without a default value are
	 * `required` (REQ-ATTR-001).
	 *
	 * @param array<string, string> $docParams Parameter name → docblock description.
	 *
	 * @return array<string, mixed> JSON-Schema-shaped input schema.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
	 */
	public function inferInputSchema(array $docParams): array {
		$properties = [];
		$required   = [];
		foreach ($this->method->getParameters() as $param) {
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
	 *
	 * @return array{outputSchema?: array<string, mixed>}
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — inputSchema is inferred from type hints and @param)
	 */
	public function outputSchemaOf(): array {
		$outputSchema = $this->inferOutputSchema();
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
	 *
	 * @return array<string, mixed>|null The output schema, or null when not inferable.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-ATTR-001 — outputSchema inferred from return type / @return where available)
	 */
	private function inferOutputSchema(): ?array {
		$type = $this->method->getReturnType();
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
