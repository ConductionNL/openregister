<?php

/**
 * Repairs the $ref and allOf use of a schema inside a generated OpenAPI document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * One repair pass over the schemas of a document.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
class OasReferenceRepair {

	/**
	 * The prefix of a reference to a component schema.
	 */
	private const COMPONENT_PREFIX = '#/components/schemas/';

	/**
	 * Constructor.
	 *
	 * @param list<string>        $componentNames The component schemas of the document
	 * @param OasValidationReport $report         Receives what was repaired
	 */
	public function __construct(
		private readonly array $componentNames,
		private readonly OasValidationReport $report,
	) {
	}//end __construct()

	/**
	 * Repair the component, request-body and response schemas of a document in place.
	 *
	 * A dangling reference in an operation's schema is substituted in the document
	 * exactly as one in a component is, so the document says what the report says
	 * was done.
	 *
	 * @param array<string, mixed> $oas The document
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	public function repairDocument(array &$oas): void {
		$this->repairComponentSchemas(oas: $oas);
		$this->repairPaths(oas: $oas);
	}//end repairDocument()

	/**
	 * Repair every component schema of the document in place.
	 *
	 * @param array<string, mixed> $oas The document
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	private function repairComponentSchemas(array &$oas): void {
		foreach (array_keys($oas['components']['schemas'] ?? []) as $schemaName) {
			if (is_array($oas['components']['schemas'][$schemaName]) === true) {
				$this->repair(schema: $oas['components']['schemas'][$schemaName], context: 'components.schemas.' . $schemaName);
			}
		}
	}//end repairComponentSchemas()

	/**
	 * Repair every operation of every path of the document in place.
	 *
	 * @param array<string, mixed> $oas The document
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	private function repairPaths(array &$oas): void {
		foreach (array_keys($oas['paths'] ?? []) as $pathName) {
			if (is_array($oas['paths'][$pathName]) === false) {
				continue;
			}

			foreach (array_keys($oas['paths'][$pathName]) as $method) {
				$this->repairOperation(operation: $oas['paths'][$pathName][$method], context: 'paths.' . $pathName . '.' . $method);
			}
		}
	}//end repairPaths()

	/**
	 * Repair the request-body and response schemas of one operation in place, for every media type.
	 *
	 * @param mixed  $operation The operation.
	 * @param string $context   The operation's path, for the report
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	private function repairOperation(mixed &$operation, string $context): void {
		if (is_array($operation) === false) {
			return;
		}

		$this->repairRequestBody(operation: $operation, context: $context);
		$this->repairOperationResponses(operation: $operation, context: $context);
	}//end repairOperation()

	/**
	 * Repair the request body of one operation in place, when it has one.
	 *
	 * @param array<string, mixed> $operation The operation
	 * @param string               $context   The operation's path, for the report
	 *
	 * @return void
	 */
	private function repairRequestBody(array &$operation, string $context): void {
		if (is_array($operation['requestBody'] ?? null) === true) {
			$this->repairContent(body: $operation['requestBody'], context: $context . '.requestBody');
		}
	}//end repairRequestBody()

	/**
	 * Repair the responses of one operation in place, when it has any.
	 *
	 * @param array<string, mixed> $operation The operation
	 * @param string               $context   The operation's path, for the report
	 *
	 * @return void
	 */
	private function repairOperationResponses(array &$operation, string $context): void {
		if (is_array($operation['responses'] ?? null) === true) {
			$this->repairResponses(responses: $operation['responses'], context: $context . '.responses');
		}
	}//end repairOperationResponses()

	/**
	 * Repair the content of every response of an operation that is an object.
	 *
	 * @param array  $responses The operation's responses, by status code (modified in place).
	 * @param string $context   The path to the responses, for the warnings.
	 *
	 * @return void
	 */
	private function repairResponses(array &$responses, string $context): void {
		foreach (array_keys($responses) as $statusCode) {
			if (is_array($responses[$statusCode]) === true) {
				$this->repairContent(body: $responses[$statusCode], context: $context . '.' . $statusCode);
			}
		}
	}//end repairResponses()

	/**
	 * Repair the schema of every media type of a request body or response, in place.
	 *
	 * @param array<string, mixed> $body    The request body or response object
	 * @param string               $context Its path, for the report
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	private function repairContent(array &$body, string $context): void {
		if (is_array($body['content'] ?? null) === false) {
			return;
		}

		foreach (array_keys($body['content']) as $mediaType) {
			$this->repairMediaType(media: $body['content'][$mediaType], context: $context);
		}
	}//end repairContent()

	/**
	 * Repair the schema of one media type in place, when it has one.
	 *
	 * @param mixed  $media   The media type object
	 * @param string $context Its path, for the report
	 *
	 * @return void
	 */
	private function repairMediaType(mixed &$media, string $context): void {
		if (is_array($media) === true && is_array($media['schema'] ?? null) === true) {
			$this->repair(schema: $media['schema'], context: $context);
		}
	}//end repairMediaType()

	/**
	 * Repair a schema and the schemas nested in it, in place.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	public function repair(array &$schema, string $context): void {
		$this->repairAllOf(schema: $schema, context: $context);
		$this->repairRef(schema: $schema, context: $context);
		$this->repairProperties(schema: $schema, context: $context);
		$this->repairItems(schema: $schema, context: $context);
		$this->repairCompositions(schema: $schema, context: $context);
	}//end repair()

	/**
	 * Repair the schema under `items` in place, when there is one.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function repairItems(array &$schema, string $context): void {
		if (is_array($schema['items'] ?? null) === true) {
			$this->repair(schema: $schema['items'], context: "{$context}.items");
		}
	}//end repairItems()

	/**
	 * Repair the schemas under oneOf, anyOf and allOf in place.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function repairCompositions(array &$schema, string $context): void {
		foreach (['oneOf', 'anyOf', 'allOf'] as $keyword) {
			if (is_array($schema[$keyword] ?? null) === true) {
				$this->repairComposition(items: $schema[$keyword], context: "{$context}.{$keyword}");
			}
		}
	}//end repairCompositions()

	/**
	 * Keep only the allOf items that carry a $ref, a type or properties; drop an allOf left empty.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function repairAllOf(array &$schema, string $context): void {
		if (isset($schema['allOf']) === false) {
			return;
		}

		$usable = $this->usableAllOfItems(allOf: $schema['allOf']);
		if ($usable !== []) {
			$schema['allOf'] = $usable;
			return;
		}

		if (is_array($schema['allOf']) === true && empty($schema['allOf']) === false) {
			$this->reportRemovedAllOf(context: $context);
		}

		unset($schema['allOf']);
	}//end repairAllOf()

	/**
	 * Report an allOf removed for having no usable item.
	 *
	 * @param string $context The schema's path
	 *
	 * @return void
	 */
	private function reportRemovedAllOf(string $context): void {
		$this->report->addAutoCorrection(
			issue: new OasIssue(
				path: $context . '.allOf',
				message: 'allOf with no valid items was removed.',
				code: OasValidationReport::CODE_INVALID_ALLOF
			)
		);
	}//end reportRemovedAllOf()

	/**
	 * The usable items of an allOf value.
	 *
	 * @param mixed $allOf The allOf value
	 *
	 * @return list<array<int|string, mixed>> The items
	 */
	private function usableAllOfItems(mixed $allOf): array {
		if (is_array($allOf) === false) {
			return [];
		}

		return array_values(
			array_filter($allOf, fn ($item): bool => is_array($item) === true && $this->isUsableAllOfItem(item: $item))
		);
	}//end usableAllOfItems()

	/**
	 * Whether an allOf item carries a non-empty string $ref, a type or properties.
	 *
	 * @param array<int|string, mixed> $item The item
	 *
	 * @return bool
	 */
	private function isUsableAllOfItem(array $item): bool {
		if (empty($item['$ref']) === false && is_string($item['$ref']) === true) {
			return true;
		}

		return $this->hasKey(item: $item, key: 'type') || $this->hasKey(item: $item, key: 'properties');
	}//end isUsableAllOfItem()

	/**
	 * Whether an item carries a key with a value other than null.
	 *
	 * @param array<int|string, mixed> $item The item
	 * @param string                   $key  The key
	 *
	 * @return bool
	 */
	private function hasKey(array $item, string $key): bool {
		return ($item[$key] ?? null) !== null;
	}//end hasKey()

	/**
	 * Repair a $ref: drop an empty or non-string one, then resolve one that names a component.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function repairRef(array &$schema, string $context): void {
		if ($this->hasKey(item: $schema, key: '$ref') === false) {
			return;
		}

		if ($this->isUnusableRef(ref: $schema['$ref']) === true) {
			unset($schema['$ref']);
			return;
		}

		if (str_starts_with($schema['$ref'], self::COMPONENT_PREFIX) === true) {
			$this->resolveComponentRef(schema: $schema, context: $context);
		}
	}//end repairRef()

	/**
	 * Whether a $ref value is empty or not a string.
	 *
	 * @param mixed $ref The $ref value
	 *
	 * @return bool
	 */
	private function isUnusableRef(mixed $ref): bool {
		return empty($ref) === true || is_string($ref) === false;
	}//end isUnusableRef()

	/**
	 * Match a component reference ignoring case, or replace it when nothing matches.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function resolveComponentRef(array &$schema, string $context): void {
		$refPath = str_replace(self::COMPONENT_PREFIX, '', $schema['$ref']);
		if (in_array($refPath, $this->componentNames, true) === true) {
			return;
		}

		$existingName = $this->componentNamedLike(refPath: $refPath);
		if ($existingName !== null) {
			$schema['$ref'] = self::COMPONENT_PREFIX . $existingName;
			return;
		}

		$this->replaceDanglingRef(schema: $schema, context: $context);
	}//end resolveComponentRef()

	/**
	 * Replace a $ref to a missing component with type=string and report it.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function replaceDanglingRef(array &$schema, string $context): void {
		$refPath = str_replace(self::COMPONENT_PREFIX, '', $schema['$ref']);
		unset($schema['$ref']);
		if (isset($schema['type']) === false) {
			$schema['type'] = 'string';
			$schema['description'] = $schema['description'] ?? 'Reference to ' . $refPath;
		}

		$this->report->addError(
			issue: new OasIssue(
				path: $context . '.$ref',
				message: 'Dangling $ref to "' . self::COMPONENT_PREFIX . $refPath . '"; substituted with type=string.',
				code: OasValidationReport::CODE_DANGLING_REF
			)
		);
	}//end replaceDanglingRef()

	/**
	 * The component whose name matches ignoring case, if any.
	 *
	 * @param string $refPath The referenced component name
	 *
	 * @return string|null The existing name
	 */
	private function componentNamedLike(string $refPath): ?string {
		foreach ($this->componentNames as $existingName) {
			if (strtolower($existingName) === strtolower($refPath)) {
				return $existingName;
			}
		}

		return null;
	}//end componentNamedLike()

	/**
	 * Repair the schemas under `properties`.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 */
	private function repairProperties(array &$schema, string $context): void {
		if (($schema['properties'] ?? null) === null) {
			return;
		}

		foreach ($schema['properties'] as $propName => &$property) {
			if (is_array($property) === true) {
				$this->repair(schema: $property, context: "{$context}.properties.{$propName}");
			}
		}

		unset($property);
	}//end repairProperties()

	/**
	 * Repair each schema of a oneOf, anyOf or allOf list.
	 *
	 * @param array<int|string, mixed> $items   The list
	 * @param string                   $context The list's path, for the report
	 *
	 * @return void
	 */
	private function repairComposition(array &$items, string $context): void {
		foreach ($items as $idx => &$item) {
			if (is_array($item) === true) {
				$this->repair(schema: $item, context: "{$context}[{$idx}]");
			}
		}

		unset($item);
	}//end repairComposition()
}//end class
