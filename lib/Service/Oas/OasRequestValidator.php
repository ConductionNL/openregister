<?php

/**
 * OasRequestValidator — runtime request-body validation against an OAS schema.
 *
 * Wraps `opis/json-schema` to validate decoded request bodies against the
 * OAS operation's `requestBody.content."application/json".schema`. The
 * primitive is pure-PHP (no NC framework dep) so it can be unit-tested in
 * isolation; the NC middleware that wires it into `before-controller` is
 * a thin adapter on top.
 *
 * Validation errors are emitted in a flat list of `{ path, message }`
 * tuples ready to be wrapped by `ProblemDetailsBuilder::validationFailed`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md "Request/Response Validation Against OAS Schema"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use OCA\OpenRegister\Service\Object\RefLoopGuardParser;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Validates a request body against a JSON-Schema.
 */
class OasRequestValidator implements OasRequestValidatorInterface {
	/**
	 * Validate `$body` against `$schema`. Returns the list of errors —
	 * empty array on success. Each error is `{ path, message }`.
	 *
	 * @param mixed $body The decoded request body (array / scalar / null).
	 * @param array $schema The JSON-Schema to validate against (decoded).
	 *
	 * @return array<int, array{path: string, message: string}>
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-request-validation-against-oas-schema
	 */
	#[\Override]
	public function validate(mixed $body, array $schema): array {
		// The opis/json-schema library operates on object-shaped values; convert
		// the schema + body via JSON round-trip so we get the right
		// PHP shape (stdClass for objects, array for lists).
		$schemaObj = json_decode((string)json_encode($this->bindLocalDynamicRefs(schema: $schema)));
		$bodyObj = json_decode((string)json_encode($body));

		$result = self::judgingValidator()->validate(data: $bodyObj, schema: $schemaObj);
		if ($result->isValid() === true) {
			return [];
		}

		$errors = [];
		$error = $result->error();
		if ($error === null) {
			return [];
		}

		$this->collectErrors(error: $error, errors: $errors);
		return $errors;
	}//end validate()

	/**
	 * A validator that judges a value without writing into it.
	 *
	 * Validation MUST NOT write into the data it judges. opis applies
	 * `default` values by default, and a default injected inside an
	 * `if`/`then` branch is then refused by `unevaluatedProperties` as a
	 * property the caller never sent. The OAS 3.1 meta-schema does exactly
	 * that with a query parameter's `allowEmptyValue`.
	 *
	 * @return Validator The validator, with the $ref loop guard and defaults off.
	 *
	 * @spec exclude Refactoring: split out of validate() for unit size, no behaviour change.
	 */
	private static function judgingValidator(): Validator {
		$validator = new Validator();
		$validator->setParser((new RefLoopGuardParser(keyword: '$ref'))->schemaParser());
		$validator->parser()->setOption('allowDefaults', false);

		return $validator;
	}//end judgingValidator()

	/**
	 * Test whether `$body` validates against `$schema`.
	 *
	 * @param mixed $body The decoded request body.
	 * @param array $schema The JSON-Schema.
	 *
	 * @return bool
	 */
	public function isValid(mixed $body, array $schema): bool {
		return ($this->validate(body: $body, schema: $schema) === []);
	}//end isValid()

	/**
	 * Recursively walk the opis error tree and flatten into the
	 * `{ path, message }` shape consumers expect.
	 *
	 * @param mixed $error The opis ValidationError or sub-error.
	 * @param array $errors The accumulator (mutated by reference).
	 *
	 * @return void
	 */
	private function collectErrors(mixed $error, array &$errors): void {
		if (is_object($error) === false) {
			return;
		}

		$errors[] = [
			'path' => self::errorPath(error: $error),
			'message' => self::errorMessage(error: $error),
		];

		if (method_exists($error, 'subErrors') === true) {
			foreach ((array)$error->subErrors() as $sub) {
				$this->collectErrors(error: $sub, errors: $errors);
			}
		}

	}//end collectErrors()

	/**
	 * The JSON pointer of the value an error is about, or the root when it names none.
	 *
	 * Each method_exists guard is a fallback against opis ValidationError shape
	 * variability across versions.
	 *
	 * @param object $error The opis ValidationError or sub-error.
	 *
	 * @return string The path.
	 */
	private static function errorPath(object $error): string {
		if (method_exists($error, 'data') === false) {
			return '/';
		}

		$data = $error->data();
		if (is_object($data) === true && method_exists($data, 'fullPath') === true) {
			return '/' . implode('/', (array)$data->fullPath());
		}

		return '/';

	}//end errorPath()

	/**
	 * What an error says is wrong, or a generic message when it says nothing.
	 *
	 * @param object $error The opis ValidationError or sub-error.
	 *
	 * @return string The message.
	 */
	private static function errorMessage(object $error): string {
		$message = '';
		if (method_exists($error, 'keyword') === true) {
			$message = (string)$error->keyword();
		}

		// `message()` is a TEMPLATE ("The required properties ({missing}) are
		// missing"); the formatter fills its placeholders from the error's args.
		// Reporting the raw template told a reader which rule failed but never
		// which property, type or keyword it failed on.
		if ($error instanceof ValidationError === true) {
			$message = (new ErrorFormatter())->formatErrorMessage(error: $error);
		}

		if ($message === '') {
			return 'value does not validate';
		}

		return $message;

	}//end errorMessage()

	/**
	 * Bind each `$dynamicRef: "#name"` to the `$dynamicAnchor` it names.
	 *
	 * The opis/json-schema 2.x library resolves `$dynamicRef` through its
	 * `$recursiveRef` machinery, which only looks for the anchor on schema
	 * RESOURCE roots. The OpenAPI 3.1 meta-schema declares
	 * `$dynamicAnchor: meta` inside `$defs/schema`, not on a root, so opis
	 * bound every `{$dynamicRef: "#meta"}` to the document root and demanded
	 * `openapi` and `info` inside each parameter's schema.
	 *
	 * For a schema that is ONE resource (no nested `$id`), the dynamic scope
	 * holds nothing but that resource, so a JSON Schema 2020-12 validator
	 * resolves `#name` to the single place that resource declares
	 * `$dynamicAnchor: name`. Rewriting the reference to a plain `$ref` at
	 * that JSON pointer gives the same answer without depending on opis's
	 * dynamic scope. Anything that is not that unambiguous case (nested
	 * resources, an anchor declared twice or not at all) is left untouched.
	 *
	 * @param array $schema The decoded schema.
	 *
	 * @return array The schema with local dynamic references bound.
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-request-validation-against-oas-schema
	 */
	private function bindLocalDynamicRefs(array $schema): array {
		$scan = new DynamicAnchorScan();
		$scan->collect(node: $schema);
		if ($scan->nestedIds > 0 || $scan->anchors === []) {
			return $schema;
		}

		$targets = [];
		foreach ($scan->anchors as $name => $pointers) {
			if (count($pointers) === 1) {
				$targets['#' . $name] = '#' . $pointers[0];
			}
		}

		return $this->rewriteDynamicRefs(node: $schema, targets: $targets);
	}//end bindLocalDynamicRefs()

	/**
	 * Replace `$dynamicRef` values that have a bound target with a plain `$ref`.
	 *
	 * @param mixed $node    The schema node being rewritten.
	 * @param array $targets `#name` => `#/json/pointer`.
	 *
	 * @return mixed The rewritten node.
	 */
	private function rewriteDynamicRefs(mixed $node, array $targets): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		$ref = $node['$dynamicRef'] ?? null;
		if (is_string($ref) === true && isset($targets[$ref]) === true) {
			unset($node['$dynamicRef']);
			$node['$ref'] = $targets[$ref];
		}

		foreach ($node as $key => $child) {
			$node[$key] = $this->rewriteDynamicRefs(node: $child, targets: $targets);
		}

		return $node;
	}//end rewriteDynamicRefs()
}//end class
