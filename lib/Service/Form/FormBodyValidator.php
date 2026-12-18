<?php

/**
 * FormBodyValidator: judge a form's config against the vendored manifest-v2 schema, as a manifest form page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use RuntimeException;
use stdClass;

/**
 * A form body is a manifest-v2 `type: form` page config. It is judged by the
 * schema nextcloud-vue's validateManifestV2() compiles, vendored as
 * `lib/Settings/schemas/app-manifest-v2.schema.json` by
 * `scripts/sync-manifest-schema.sh`, so a form body and a manifest form page
 * cannot drift. The config is placed as the one page of a minimal manifest,
 * which is what makes the schema's form-page rules apply to it, and validated
 * with Opis, the validator ValidateObject uses, set to report every error.
 *
 * Each finding is a failing leaf rule in the words Ajv uses, written as
 * validateManifestV2() writes its errors (`<path>: <message>`), its path
 * starting at `config`. Ajv also reports a summary line per failing
 * `if`/`anyOf`/`oneOf`; those carry no rule of their own and are not
 * repeated here (SUMMARY_MESSAGES).
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class FormBodyValidator {

	/**
	 * The vendored schema, relative to this file.
	 *
	 * @var string
	 */
	public const SCHEMA_FILE = __DIR__ . '/../../Settings/schemas/app-manifest-v2.schema.json';

	/**
	 * The page the config is validated as; findings are reported from its `config`.
	 *
	 * @var string
	 */
	public const PAGE_PATH = 'pages[0]/';

	/**
	 * Ajv's summary lines for a failing combinator, which name no rule of their own.
	 *
	 * @var list<string>
	 */
	public const SUMMARY_MESSAGES = [
		'must match "then" schema',
		'must match "else" schema',
		'must match a schema in anyOf',
	];

	/**
	 * The most errors one validation reports.
	 *
	 * @var integer
	 */
	private const MAX_ERRORS = 1000;

	/**
	 * The manifest around the one form page, without its `$schema` and pages.
	 *
	 * @var array<string, mixed>
	 */
	private const MANIFEST_SHELL = ['version' => '2.0.0', 'menu' => []];

	/**
	 * The form page, without its config.
	 *
	 * @var array<string, string>
	 */
	private const FORM_PAGE = ['id' => 'form', 'route' => '/form', 'type' => 'form', 'title' => 'Form'];

	/**
	 * Ajv's message per keyword: a sprintf template and the error argument it takes (null: none).
	 *
	 * @var array<string, array{0: string, 1: ?string}>
	 */
	private const AJV_MESSAGES = [
		'additionalProperties' => ['must NOT have additional properties', null],
		'minItems'             => ['must NOT have fewer than %s items', 'min'],
		'maxItems'             => ['must NOT have more than %s items', 'max'],
		'minLength'            => ['must NOT have fewer than %s characters', 'min'],
		'maxLength'            => ['must NOT have more than %s characters', 'max'],
		'minimum'              => ['must be >= %s', 'min'],
		'maximum'              => ['must be <= %s', 'max'],
		'enum'                 => ['must be equal to one of the allowed values', null],
		'const'                => ['must be equal to constant', null],
		'pattern'              => ['must match pattern "%s"', 'pattern'],
		'format'               => ['must match format "%s"', 'format'],
		'not'                  => ['must NOT be valid', null],
		'oneOf'                => ['must match exactly one schema in oneOf', null],
		'uniqueItems'          => ['must NOT have duplicate items', null],
	];

	/**
	 * The validator, built on first use.
	 *
	 * @var Validator|null
	 */
	private ?Validator $validator = null;

	/**
	 * The schema's `$id`, read on first use.
	 *
	 * @var string|null
	 */
	private ?string $schemaId = null;

	/**
	 * Every problem with a form config.
	 *
	 * @param array<string, mixed>|stdClass $config The form's `config`; a decoded object keeps an empty `{}` an object.
	 *
	 * @return list<array{path: string, keyword: string, message: string}> The findings; empty when valid.
	 *
	 * @throws RuntimeException When the vendored schema is missing or unreadable.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public function validate(array|stdClass $config): array {
		$validator = $this->validator();
		$result    = $validator->validate(self::manifestFor(config: $config, schemaId: (string)$this->schemaId), (string)$this->schemaId);
		$error     = $result->error();
		if ($error === null) {
			return [];
		}

		$findings = [];
		foreach (self::leavesOf(error: $error) as $leaf) {
			$findings = array_merge($findings, self::leafFindings(leaf: $leaf));
		}

		return array_values($findings);
	}//end validate()

	/**
	 * The findings of one failing leaf rule under the form page, keyed by path and message.
	 *
	 * @param ValidationError $leaf The leaf.
	 *
	 * @return array<string, array{path: string, keyword: string, message: string}> The findings; empty outside the page.
	 */
	private static function leafFindings(ValidationError $leaf): array {
		$path = self::ajvPath(path: $leaf->data()->fullPath());
		if (str_starts_with($path, self::PAGE_PATH) === false) {
			return [];
		}

		$path     = substr($path, strlen(self::PAGE_PATH));
		$findings = [];
		foreach (self::ajvMessages(error: $leaf) as $message) {
			$findings[$path . "\n" . $message] = ['path' => $path, 'keyword' => $leaf->keyword(), 'message' => $path . ': ' . $message];
		}

		return $findings;
	}//end leafFindings()

	/**
	 * The minimal manifest whose one form page carries the config.
	 *
	 * @param array<string, mixed>|stdClass $config   The form's config.
	 * @param string                        $schemaId The schema's `$id`, as the manifest's `$schema`.
	 *
	 * @return stdClass The manifest, as decoded JSON.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public static function manifestFor(array|stdClass $config, string $schemaId): stdClass {
		$shell    = ['$schema' => $schemaId] + self::MANIFEST_SHELL + ['pages' => [self::FORM_PAGE + ['config' => $config]]];
		$manifest = json_decode((string)json_encode($shell));
		if (is_array($config) === true && $config === []) {
			$manifest->pages[0]->config = new stdClass();
		}

		return $manifest;
	}//end manifestFor()

	/**
	 * The validator over the vendored schema, reporting every error.
	 *
	 * @return Validator The validator.
	 *
	 * @throws RuntimeException When the vendored schema is missing or unreadable.
	 */
	private function validator(): Validator {
		if ($this->validator !== null) {
			return $this->validator;
		}

		$schema    = self::vendoredSchema();
		$validator = new Validator(null, self::MAX_ERRORS, false);
		$validator->setParser(new AllErrorsSchemaParser());
		$validator->resolver()->registerRaw($schema, $schema->{'$id'});
		$this->schemaId  = $schema->{'$id'};
		$this->validator = $validator;

		return $validator;
	}//end validator()

	/**
	 * The vendored manifest schema, decoded.
	 *
	 * @return stdClass The schema, with a string `$id`.
	 *
	 * @throws RuntimeException When the vendored schema is missing or unreadable.
	 */
	private static function vendoredSchema(): stdClass {
		$raw = false;
		if (is_readable(self::SCHEMA_FILE) === true) {
			$raw = file_get_contents(self::SCHEMA_FILE);
		}

		$schema = json_decode((string)$raw);
		if ($raw === false || ($schema instanceof stdClass) === false || is_string($schema->{'$id'} ?? null) === false) {
			throw new RuntimeException('The manifest schema is missing; run scripts/sync-manifest-schema.sh.');
		}

		return $schema;
	}//end vendoredSchema()

	/**
	 * The failing leaf rules under an error: the errors without sub-errors.
	 *
	 * @param ValidationError $error The error tree.
	 *
	 * @return list<ValidationError> The leaves, in order.
	 */
	private static function leavesOf(ValidationError $error): array {
		$subErrors = $error->subErrors();
		if ($subErrors === []) {
			return [$error];
		}

		$leaves = [];
		foreach ($subErrors as $subError) {
			array_push($leaves, ...self::leavesOf(error: $subError));
		}

		return $leaves;
	}//end leavesOf()

	/**
	 * A data path as Ajv's error string writes it: `a/b[0]/c`.
	 *
	 * @param list<string|int> $path The path segments.
	 *
	 * @return string The path.
	 */
	private static function ajvPath(array $path): string {
		$out = '';
		foreach ($path as $segment) {
			$segment = (string)$segment;
			if (preg_match('/^\d+$/', $segment) === 1) {
				$out .= '[' . $segment . ']';
				continue;
			}

			if ($out !== '') {
				$out .= '/';
			}

			$out .= $segment;
		}

		return $out;
	}//end ajvPath()

	/**
	 * The messages Ajv gives for this failing rule; one per missing or extra property.
	 *
	 * @param ValidationError $error The leaf.
	 *
	 * @return list<string> The messages.
	 */
	private static function ajvMessages(ValidationError $error): array {
		$keyword = $error->keyword();
		if (isset(self::AJV_MESSAGES[$keyword]) === false) {
			return self::listedOrDefaultMessages(keyword: $keyword, args: $error->args());
		}

		[$template, $arg] = self::AJV_MESSAGES[$keyword];
		if ($arg === null) {
			return [$template];
		}

		return [sprintf($template, (string)($error->args()[$arg] ?? ''))];
	}//end ajvMessages()

	/**
	 * The messages of a keyword without a fixed template: one per missing property, the expected
	 * types joined, or Ajv's generic message.
	 *
	 * @param string               $keyword The failing keyword.
	 * @param array<string, mixed> $args    The error's arguments.
	 *
	 * @return list<string> The messages.
	 */
	private static function listedOrDefaultMessages(string $keyword, array $args): array {
		if ($keyword === 'required') {
			return array_map(static fn ($name): string => "must have required property '" . (string)$name . "'", (array)($args['missing'] ?? []));
		}

		if ($keyword === 'type') {
			return ['must be ' . implode(',', (array)($args['expected'] ?? []))];
		}

		return ['must pass "' . $keyword . '" keyword validation'];
	}//end listedOrDefaultMessages()
}//end class
