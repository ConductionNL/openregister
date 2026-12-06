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
			$path = self::ajvPath(path: $leaf->data()->fullPath());
			if (str_starts_with($path, self::PAGE_PATH) === false) {
				continue;
			}

			$path = substr($path, strlen(self::PAGE_PATH));
			foreach (self::ajvMessages(error: $leaf) as $message) {
				$key = $path . "\n" . $message;
				$findings[$key] = ['path' => $path, 'keyword' => $leaf->keyword(), 'message' => $path . ': ' . $message];
			}
		}

		return array_values($findings);
	}//end validate()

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
		$manifest = json_decode(
			(string)json_encode(
				[
					'$schema' => $schemaId,
					'version' => '2.0.0',
					'menu' => [],
					'pages' => [['id' => 'form', 'route' => '/form', 'type' => 'form', 'title' => 'Form', 'config' => $config]],
				]
			)
		);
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

		$raw = false;
		if (is_readable(self::SCHEMA_FILE) === true) {
			$raw = file_get_contents(self::SCHEMA_FILE);
		}

		$schema = json_decode((string)$raw);
		if ($raw === false || ($schema instanceof stdClass) === false || is_string($schema->{'$id'} ?? null) === false) {
			throw new RuntimeException('The manifest schema is missing; run scripts/sync-manifest-schema.sh.');
		}

		$validator = new Validator(null, self::MAX_ERRORS, false);
		$validator->setParser(new AllErrorsSchemaParser());
		$validator->resolver()->registerRaw($schema, $schema->{'$id'});
		$this->schemaId  = $schema->{'$id'};
		$this->validator = $validator;

		return $validator;
	}//end validator()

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
		$args = $error->args();
		return match ($error->keyword()) {
			'required' => array_map(static fn ($name): string => "must have required property '" . (string)$name . "'", (array)($args['missing'] ?? [])),
			'additionalProperties' => ['must NOT have additional properties'],
			'type' => ['must be ' . implode(',', (array)($args['expected'] ?? []))],
			'minItems' => ['must NOT have fewer than ' . (string)($args['min'] ?? '') . ' items'],
			'maxItems' => ['must NOT have more than ' . (string)($args['max'] ?? '') . ' items'],
			'minLength' => ['must NOT have fewer than ' . (string)($args['min'] ?? '') . ' characters'],
			'maxLength' => ['must NOT have more than ' . (string)($args['max'] ?? '') . ' characters'],
			'minimum' => ['must be >= ' . (string)($args['min'] ?? '')],
			'maximum' => ['must be <= ' . (string)($args['max'] ?? '')],
			'enum' => ['must be equal to one of the allowed values'],
			'const' => ['must be equal to constant'],
			'pattern' => ['must match pattern "' . (string)($args['pattern'] ?? '') . '"'],
			'format' => ['must match format "' . (string)($args['format'] ?? '') . '"'],
			'not' => ['must NOT be valid'],
			'oneOf' => ['must match exactly one schema in oneOf'],
			'uniqueItems' => ['must NOT have duplicate items'],
			default => ['must pass "' . $error->keyword() . '" keyword validation'],
		};
	}//end ajvMessages()
}//end class
