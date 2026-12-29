<?php

/**
 * Walks a generated OpenAPI document to the schemas whose references OasReferenceRepair repairs.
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
 * Walks an OpenAPI document to every schema that can carry a reference: each
 * component schema, and each operation's request body and response bodies,
 * per media type; and hands each to OasReferenceRepair with its dotted
 * context (for example `paths./items.get.responses.200`).
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class OasDocumentReferenceWalk {

	/**
	 * Constructor.
	 *
	 * @param OasReferenceRepair $schemas Repairs the references of one schema.
	 */
	public function __construct(private readonly OasReferenceRepair $schemas) {
	}//end __construct()

	/**
	 * Repair every component schema of the document in place.
	 *
	 * @param array<string, mixed> $oas The document
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
	 */
	public function repairComponentSchemas(array &$oas): void {
		foreach (array_keys($oas['components']['schemas'] ?? []) as $schemaName) {
			if (is_array($oas['components']['schemas'][$schemaName]) === true) {
				$this->schemas->repair(schema: $oas['components']['schemas'][$schemaName], context: 'components.schemas.' . $schemaName);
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
	public function repairPaths(array &$oas): void {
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
			$this->schemas->repair(schema: $media['schema'], context: $context);
		}
	}//end repairMediaType()
}//end class
