<?php

/**
 * DeclarationAccessShape — the checks on what a declared provider entry may reach and how.
 *
 * A declared entry names one auth scheme (a header carrying a `{secret}` template) and a
 * non-empty list of allow-rules (an upper-case method and a `/`-rooted path pattern). These
 * checks say what is wrong with either, in a secret-free sentence.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The auth-scheme and allow-rule checks of a declared provider entry.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-must-be-a-host-locked-proxy-entry
 */
final class DeclarationAccessShape {

	/**
	 * The fields one allow-rule may carry.
	 *
	 * @var array<int, string>
	 */
	private const RULE_FIELDS = ['method', 'pathPattern', '$why'];

	/**
	 * The fields an auth scheme may carry: one header carrying one secret.
	 *
	 * @var array<int, string>
	 */
	private const AUTH_FIELDS = ['header', 'template'];

	/**
	 * The problem with an auth scheme, or null: one header, a template carrying `{secret}`.
	 *
	 * @param mixed $scheme The auth scheme.
	 *
	 * @return string|null The problem.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-must-be-a-host-locked-proxy-entry
	 */
	public function authSchemeError(mixed $scheme): ?string {
		if (self::carriesOnly(value: $scheme, fields: self::AUTH_FIELDS) === false) {
			return 'the authScheme must carry only a header and a template';
		}

		if (self::isHeaderName(value: ($scheme['header'] ?? null)) === false
			|| self::isSecretTemplate(value: ($scheme['template'] ?? null)) === false
		) {
			return 'the authScheme must name a header and a template carrying {secret}';
		}

		return null;
	}//end authSchemeError()

	/**
	 * Whether a value is an object carrying no field outside the given ones.
	 *
	 * @param mixed              $value  The value.
	 * @param array<int, string> $fields The fields it may carry.
	 *
	 * @return bool True when it is an array of only those fields.
	 */
	private static function carriesOnly(mixed $value, array $fields): bool {
		return is_array($value) === true && array_diff(array_keys($value), $fields) === [];
	}//end carriesOnly()

	/**
	 * Whether a value is an HTTP header name: letters, digits and dashes.
	 *
	 * @param mixed $value The header.
	 *
	 * @return bool True when usable as a header name.
	 */
	private static function isHeaderName(mixed $value): bool {
		return is_string($value) === true && preg_match('/^[A-Za-z0-9-]+$/D', $value) === 1;
	}//end isHeaderName()

	/**
	 * Whether a value is a template carrying the `{secret}` placeholder.
	 *
	 * @param mixed $value The template.
	 *
	 * @return bool True when it carries the placeholder.
	 */
	private static function isSecretTemplate(mixed $value): bool {
		return is_string($value) === true && str_contains($value, '{secret}') === true;
	}//end isSecretTemplate()

	/**
	 * The problem with an allow-rule list, or null when every rule is sound.
	 *
	 * @param mixed $rules The allow-rules.
	 *
	 * @return string|null The problem.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-must-be-a-host-locked-proxy-entry
	 */
	public function rulesError(mixed $rules): ?string {
		if (self::isNonEmptyList(value: $rules) === false) {
			return 'the entry has no allowRules';
		}

		foreach ($rules as $rule) {
			$ruleError = $this->ruleError(rule: $rule);
			if ($ruleError !== null) {
				return $ruleError;
			}
		}

		return null;
	}//end rulesError()

	/**
	 * Whether a value is a non-empty list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty list.
	 */
	private static function isNonEmptyList(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === true;
	}//end isNonEmptyList()

	/**
	 * The problem with one allow-rule, or null when it is sound.
	 *
	 * @param mixed $rule The allow-rule.
	 *
	 * @return string|null The problem.
	 */
	private function ruleError(mixed $rule): ?string {
		if (self::carriesOnly(value: $rule, fields: self::RULE_FIELDS) === false) {
			return 'an allow-rule may carry only a method and a pathPattern';
		}

		if (self::isUpperCaseMethod(value: ($rule['method'] ?? null)) === false) {
			return 'an allow-rule must name an upper-case method';
		}

		if (self::isRootedPattern(value: ($rule['pathPattern'] ?? null)) === false) {
			return 'an allow-rule must carry a /-rooted pathPattern';
		}

		return null;
	}//end ruleError()

	/**
	 * Whether a value is an upper-case HTTP method.
	 *
	 * @param mixed $value The method.
	 *
	 * @return bool True for an upper-case word.
	 */
	private static function isUpperCaseMethod(mixed $value): bool {
		return is_string($value) === true && preg_match('/^[A-Z]+$/D', $value) === 1;
	}//end isUpperCaseMethod()

	/**
	 * Whether a value is a path pattern rooted at `/`.
	 *
	 * @param mixed $value The pattern.
	 *
	 * @return bool True for a non-empty string starting with `/`.
	 */
	private static function isRootedPattern(mixed $value): bool {
		return is_string($value) === true && $value !== '' && $value[0] === '/';
	}//end isRootedPattern()
}//end class
