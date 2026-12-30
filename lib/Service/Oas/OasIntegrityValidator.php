<?php

/**
 * OpenAPI document integrity validation
 *
 * Repairs and checks a generated OpenAPI document: dangling references, server
 * URLs, operationId uniqueness, tag consistency, the NLGov API design rules and
 * the OAS 3.1 meta-schema. Moved out of OasService so the generator keeps fewer
 * couplings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * Repairs and validates a generated OpenAPI document into a validation report.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class OasIntegrityValidator
{

	/**
	 * Path item keys that are not operations (OpenAPI 3.x Path Item Object).
	 *
	 * @var list<string>
	 */
	private const PATH_ITEM_FIELDS = ['parameters', 'summary', 'description', 'servers', '$ref'];

	/**
	 * The document being validated, by reference: repairs land in the caller's document.
	 *
	 * @var array<string, mixed>
	 */
	private array $oas = [];

	/**
	 * The report the issues are written to.
	 *
	 * @var OasValidationReport
	 */
	private OasValidationReport $report;

	/**
	 * Why the meta-schema pass errored in the current validation, or null.
	 *
	 * @var string|null
	 */
	private ?string $metaSchemaError = null;

	/**
	 * Makes operationIds unique and declares the tags operations use.
	 *
	 * @var OasNamingRepair
	 */
	private readonly OasNamingRepair $namingRepair;

	/**
	 * Constructor.
	 *
	 * @param OasRequestValidator|null $metaValidator   Validator for the vendored OAS 3.1 meta-schema check; null skips it.
	 * @param OasMetaSchemaCheck|null  $metaSchemaCheck Remembers the meta-schema verdict per document; null judges every time.
	 */
	public function __construct(
		private readonly ?OasRequestValidator $metaValidator = null,
		private readonly ?OasMetaSchemaCheck $metaSchemaCheck = null,
	) {
		$this->report = new OasValidationReport();
		$this->namingRepair = new OasNamingRepair();
	}//end __construct()

	/**
	 * The `x-nl-api-design-rules` marker: which NL API Design Rules the document meets, from the report of its validation.
	 *
	 * @param OasValidationReport $report The report of the document's validation.
	 *
	 * @return array<string, mixed> The marker.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function conformanceMarker(OasValidationReport $report): array {
		return (new NlGovConformance())->marker(report: $report);
	}//end conformanceMarker()

	/**
	 * Validate a generated document's integrity: define the extended-type components it uses, repair dangling references,
	 * check server URLs, make operationIds unique, reconcile tags, check the
	 * NLGov rules and, when a validator is wired, the OAS 3.1 meta-schema.
	 *
	 * @param array<string, mixed> $oas    The document, repaired in place.
	 * @param OasValidationReport  $report The report the issues go to.
	 *
	 * @return string|null Why the meta-schema pass errored, for the caller to log; null when it did not.
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function validate(array &$oas, OasValidationReport $report): ?string {
		$this->oas = &$oas;
		$this->report = $report;
		$this->metaSchemaError = null;
		// The shared components an extended-type property refers to are defined before references are repaired.
		$this->oas = OasExtendedTypes::withUsedComponents(oas: $this->oas);
		$this->report->referenceRepair(
			componentNames: array_map('strval', array_keys($this->oas['components']['schemas'] ?? []))
		)->repairDocument(oas: $this->oas);
		$this->validateServerUrls();
		$this->namingRepair->repair(oas: $this->oas, report: $this->report);
		$this->validateNlGovRules();

		// Best-effort: skipped when no validator is wired or the meta file is not vendored.
		$this->validateAgainstMetaSchema();

		return $this->metaSchemaError;
	}//end validate()

	/**
	 * Validate the generated OAS document against the vendored OpenAPI 3.1
	 * meta-schema. Closes oas-validation issue #1378.
	 *
	 * @return void
	 */
	private function validateAgainstMetaSchema(): void {
		if ($this->metaValidator === null) {
			return;
		}

		$meta = $this->openApiMetaSchema();
		if ($meta === null) {
			return;
		}

		$this->runMetaSchemaValidation(validator: $this->metaValidator, meta: $meta);
	}//end validateAgainstMetaSchema()

	/**
	 * Validate the document against the meta-schema and report its violations; a validator error is logged.
	 *
	 * @param OasRequestValidator  $validator The validator.
	 * @param array<string, mixed> $meta      The meta-schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-performance-impact-of-validation
	 */
	private function runMetaSchemaValidation(OasRequestValidator $validator, array $meta): void {
		try {
			$errors = $this->metaSchemaCheck?->errors(validator: $validator, oas: $this->oas, meta: $meta);
			$this->reportMetaSchemaErrors(errors: ($errors ?? $validator->validate(body: $this->oas, schema: $meta)));
		} catch (\Throwable $e) {
			// Validator errors MUST NOT block OAS generation — log and move on.
			$this->metaSchemaError = $e->getMessage();
		}
	}//end runMetaSchemaValidation()

	/**
	 * The vendored OpenAPI 3.1 meta-schema; null when it is missing or unreadable.
	 *
	 * @return array<string,mixed>|null The meta-schema.
	 */
	private function openApiMetaSchema(): ?array {
		$metaPath = dirname(__DIR__) . '/Resources/meta/openapi-3.1.0.json';
		if (file_exists($metaPath) === false) {
			return null;
		}

		$meta = json_decode((string)file_get_contents($metaPath), true);
		if (is_array($meta) === false) {
			return null;
		}

		return $meta;
	}//end openApiMetaSchema()

	/**
	 * Add each meta-schema violation to the report as an error.
	 *
	 * @param array<int,array{path:string,message:string}> $errors The violations.
	 *
	 * @return void
	 */
	private function reportMetaSchemaErrors(array $errors): void {
		foreach ($errors as $err) {
			$this->report->addError(
				issue: new OasIssue(
					path: $err['path'],
					message: 'OpenAPI 3.1 meta-schema violation: ' . $err['message'],
					code: 'meta-schema-violation'
				)
			);
		}
	}//end reportMetaSchemaErrors()

	/**
	 * Verify every entry in `servers` uses an absolute URL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private function validateServerUrls(): void {
		$servers = ($this->oas['servers'] ?? []);
		if (is_array($servers) === false) {
			return;
		}

		foreach ($servers as $idx => $server) {
			$this->validateServerUrl(idx: $idx, url: (string)($server['url'] ?? ''));
		}
	}//end validateServerUrls()

	/**
	 * Report one server URL that is not absolute.
	 *
	 * @param int|string $idx The server's index.
	 * @param string     $url The server URL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private function validateServerUrl(int|string $idx, string $url): void {
		if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
			$this->report->addError(
				issue: new OasIssue(
					path: 'servers.' . $idx . '.url',
					message: 'Server URL must be absolute (http:// or https://). Got: ' . $url,
					code: OasValidationReport::CODE_RELATIVE_SERVER_URL
				)
			);
		}
	}//end validateServerUrl()

	/**
	 * NLGov API Design Rules — narrow checks that are verifiable from the
	 * OAS document alone:
	 *
	 * - /core/http-methods (API-03 in the 1.0 numbering): only standard HTTP
	 *   methods on documented operations: GET, POST, PUT, PATCH, DELETE, and
	 *   the RFC 9110 methods HEAD and OPTIONS.
	 * - /core/http-response-code: only standard HTTP status codes on responses.
	 * - /core/no-trailing-slash, /core/path-segments-kebab-case,
	 *   /core/query-keys-camel-case and /core/uri-version, through
	 *   {@see \OCA\OpenRegister\Service\Oas\NlGovDocumentRules}.
	 * - the date and time, error handling and document rules; all of them run
	 *   through {@see NlGovConformance}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	private function validateNlGovRules(): void {
		(new NlGovConformance())->check(report: $this->report, oas: $this->oas);

		$paths = ($this->oas['paths'] ?? null);
		if (is_array($paths) === false) {
			return;
		}

		foreach ($paths as $pathName => $pathItem) {
			if (is_array($pathItem) === true) {
				$this->validateNlGovPath(pathName: $pathName, pathItem: $pathItem);
			}
		}
	}//end validateNlGovRules()

	/**
	 * Check every operation of a path against the NLGov rules.
	 *
	 * @param int|string $pathName The path.
	 * @param array      $pathItem The path's operations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	private function validateNlGovPath(int|string $pathName, array $pathItem): void {
		foreach (array_keys($pathItem) as $method) {
			$this->checkNlGovOperation(pathName: $pathName, method: $method);
		}
	}//end validateNlGovPath()

	/**
	 * Check one path item entry against the NLGov method and status code rules.
	 *
	 * @param int|string $pathName The path.
	 * @param int|string $method   The key under the path.
	 *
	 * @return void
	 */
	private function checkNlGovOperation(int|string $pathName, int|string $method): void {
		$methodKey = strtolower((string)$method);
		if (isset(array_flip(self::PATH_ITEM_FIELDS)[$methodKey]) === true) {
			return;
		}

		$path = 'paths.' . $pathName . '.' . $method;
		if (isset(array_flip(NlGovRuleCatalogue::ALLOWED_HTTP_METHODS)[$methodKey]) === false) {
			$reason = 'violates NLGov /core/http-methods (only GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS allowed).';
			$message = sprintf('Non-standard HTTP method "%s" %s', (string)$method, $reason);
			$this->report->addError(issue: new OasIssue(path: $path, message: $message, code: OasValidationReport::CODE_INVALID_HTTP_METHOD));
			return;
		}

		$this->checkNlGovStatusCodes(path: $path, operation: $this->oas['paths'][$pathName][$method]);
	}//end checkNlGovOperation()

	/**
	 * Warn about every non-standard response status code of an operation.
	 *
	 * @param string $path      The operation's path in the document.
	 * @param mixed  $operation The operation.
	 *
	 * @return void
	 */
	private function checkNlGovStatusCodes(string $path, $operation): void {
		if (is_array($operation) === false) {
			return;
		}

		$allowedCodes = array_flip(NlGovRuleCatalogue::ALLOWED_STATUS_CODES);
		foreach (array_keys(($operation['responses'] ?? [])) as $statusCode) {
			if (isset($allowedCodes[(string)$statusCode]) === false) {
				$this->report->addWarning(issue: new OasIssue(
					path: $path . '.responses.' . $statusCode,
					message: 'Non-standard HTTP status code "' . $statusCode . '" violates NLGov /core/http-response-code conventions.',
					code: OasValidationReport::CODE_INVALID_STATUS_CODE
				));
			}
		}
	}//end checkNlGovStatusCodes()

}//end class
