<?php

/**
 * The rules of the NLGov REST API Design Rules, pinned to one ruleset version.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * One place that owns every NLGov rule: its id, title, how it can be checked,
 * and the reason when Open Register breaks it on purpose.
 *
 * A deviation is declared here and nowhere else, so no setting can turn a
 * failing rule into a passing one. Moving to a later ruleset is a code change
 * with a test.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class NlGovRuleCatalogue {

	/**
	 * The ruleset version the catalogue is pinned to.
	 *
	 * @var string
	 */
	public const RULESET_VERSION = '2.2.1';

	/**
	 * Checkable from the OpenAPI document.
	 *
	 * @var string
	 */
	public const KIND_DOCUMENT = 'document';

	/**
	 * Checkable only from a live response.
	 *
	 * @var string
	 */
	public const KIND_RESPONSE = 'response';

	/**
	 * A design guideline no machine can decide.
	 *
	 * @var string
	 */
	public const KIND_FUNCTIONAL = 'functional';

	/**
	 * A module of the ruleset: geospatial, signing or encryption.
	 *
	 * @var string
	 */
	public const KIND_MODULE = 'module';

	/**
	 * Standard HTTP methods an operation may use (/core/http-methods).
	 *
	 * The rule names GET, POST, PUT, PATCH and DELETE; HEAD and OPTIONS are
	 * standard RFC 9110 methods the rule's note allows, so documenting them is
	 * not a violation.
	 *
	 * @var list<string>
	 */
	public const ALLOWED_HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete', 'head', 'options'];

	/**
	 * Response status codes the generator treats as standard (/core/http-response-code).
	 *
	 * The rule is functional: a whitelist cannot decide whether a code is
	 * semantically right, so a code outside it is a warning, not a failure.
	 *
	 * @var list<string>
	 */
	public const ALLOWED_STATUS_CODES = ['200', '201', '204', '400', '401', '403', '404', '422', '500', 'default'];

	/**
	 * Every rule of the ruleset, in catalogue order, read once per process from nlgov-rules.json
	 * beside this class. A deviation is the reason Open Register breaks the rule on purpose.
	 *
	 * @return list<array{id: string, title: string, kind: string, deviation: string|null}> The rules.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public static function rules(): array {
		static $rules = null;
		if ($rules === null) {
			$rules = json_decode((string) file_get_contents(__DIR__ . '/nlgov-rules.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $rules;
	}//end rules()

	/**
	 * One rule by its id.
	 *
	 * @param string $ruleId The rule id, for example `/core/no-trailing-slash`.
	 *
	 * @return array{id: string, title: string, kind: string, deviation: string|null}|null The rule, or null when the ruleset has no such rule.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public static function rule(string $ruleId): ?array {
		return (array_column(self::rules(), null, 'id')[$ruleId] ?? null);
	}//end rule()

	/**
	 * The reason Open Register breaks a rule on purpose, or null when it does not.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return string|null The reason.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public static function deviation(string $ruleId): ?string {
		return (self::rule(ruleId: $ruleId)['deviation'] ?? null);
	}//end deviation()

	/**
	 * Every rule, for a caller that holds the catalogue as an object.
	 *
	 * The same answer as {@see rules()}; the classes that read the catalogue
	 * build it rather than reach it by name, so no static call sits in them.
	 *
	 * @return list<array{id: string, title: string, kind: string, deviation: string|null}> The rules.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function all(): array {
		return self::rules();
	}//end all()

	/**
	 * The declared deviation of one rule, for a caller that holds the catalogue as an object.
	 *
	 * The same answer as {@see deviation()}.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return string|null The reason, or null when the rule declares none or is unknown.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function deviationOf(string $ruleId): ?string {
		return self::deviation(ruleId: $ruleId);
	}//end deviationOf()
}//end class
