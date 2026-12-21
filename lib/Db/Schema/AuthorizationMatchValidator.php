<?php

/**
 * AuthorizationMatchValidator: the save-time check of the `$` operators in a conditional authorization rule's match.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\InvalidAuthorizationRuleException;

/**
 * Refuses a match that uses an operator outside Schema::MATCH_OPERATORS, a `$in`/`$nin`
 * operand that is no list, or a `$memberOf` operand that names no schema and property.
 *
 * Split out of {@see AuthorizationRulesValidator}, which checks the actions and
 * rule shapes and hands every conditional rule's match here.
 *
 * No strict_types: moved out of AuthorizationRulesValidator, which declares none,
 * so every value keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class AuthorizationMatchValidator {

	/**
	 * Validate the `$` operators of a match, property by property.
	 *
	 * @param array  $match The match block.
	 * @param string $where The action and context, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If an operator is unsupported or its operand malformed
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function validate(array $match, string $where): void {
		foreach ($match as $property => $value) {
			if (is_array($value) === true) {
				$this->validatePropertyOperators(operators: $value, where: "{$where}, property '{$property}'");
			}
		}
	}//end validate()

	/**
	 * Validate the `$` operators matched on one property.
	 *
	 * @param array  $operators The operator map of one property.
	 * @param string $where     The action, context and property, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If an operator is unsupported or its operand malformed
	 *
	 * @return void
	 */
	private function validatePropertyOperators(array $operators, string $where): void {
		foreach ($operators as $operator => $operand) {
			if (is_string($operator) === true && str_starts_with($operator, '$') === true) {
				$this->validateMatchOperator(operator: new AuthorizationEntry(key: $operator, value: $operand, context: $where));
			}
		}
	}//end validatePropertyOperators()

	/**
	 * Refuse an operator outside Schema::MATCH_OPERATORS, and a `$in`/`$nin` operand that is no list.
	 *
	 * @param AuthorizationEntry $operator The operator, its operand and where it sits, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If the operator is unsupported or its operand malformed
	 *
	 * @return void
	 */
	private function validateMatchOperator(AuthorizationEntry $operator): void {
		$name    = (string)$operator->key;
		$operand = $operator->value;
		$this->assertSupportedOperator(operator: $name, where: $operator->context);
		if ($name === '$memberOf') {
			$this->validateMemberOfOperand(operand: $operand, where: $operator->context);
			return;
		}

		$this->assertListOperand(operator: $operator);
	}//end validateMatchOperator()

	/**
	 * Refuse a `$in`/`$nin` operand that is no list and no dynamic token.
	 *
	 * @param AuthorizationEntry $operator The operator, its operand and where it sits, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If the operand must be a list and is none
	 *
	 * @return void
	 */
	private function assertListOperand(AuthorizationEntry $operator): void {
		$name    = (string)$operator->key;
		$operand = $operator->value;
		if ($this->needsListOperand(operator: $name, operand: $operand) === false) {
			return;
		}

		if (is_array($operand) === false || array_is_list($operand) === false) {
			throw new InvalidAuthorizationRuleException(
				message: "Authorization match for {$operator->context} needs a list as the '{$name}' operand"
			);
		}
	}//end assertListOperand()

	/**
	 * Refuse a `$memberOf` operand without the membership schema and the property whose values form the set.
	 *
	 * The other keys (`register`, `match`, `where`, `current`) are optional and read by MemberOfResolver,
	 * which denies on anything malformed at evaluation time.
	 *
	 * @param mixed  $operand The operand.
	 * @param string $where   Where it sits, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If the operand is no object naming a schema and a property
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function validateMemberOfOperand(mixed $operand, string $where): void {
		if ($this->namesSchemaAndProperty(operand: $operand) === false) {
			throw new InvalidAuthorizationRuleException(
				message: "Authorization match for {$where} needs an object naming 'schema' and 'property' as the '\$memberOf' operand"
			);
		}
	}//end validateMemberOfOperand()

	/**
	 * Whether a `$memberOf` operand is an object with a non-empty string `schema` and `property`.
	 *
	 * @param mixed $operand The operand.
	 *
	 * @return bool
	 */
	private function namesSchemaAndProperty(mixed $operand): bool {
		if (is_array($operand) === false || array_is_list($operand) === true) {
			return false;
		}

		return $this->isNonEmptyString(value: $operand['schema'] ?? null) === true
			&& $this->isNonEmptyString(value: $operand['property'] ?? null) === true;
	}//end namesSchemaAndProperty()

	/**
	 * Whether a value is a string with more than whitespace in it.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isNonEmptyString()

	/**
	 * Refuse an operator outside Schema::MATCH_OPERATORS.
	 *
	 * @param string $operator The operator.
	 * @param string $where    Where it sits, for the refusal message.
	 *
	 * @throws InvalidAuthorizationRuleException If the operator is unsupported
	 *
	 * @return void
	 */
	private function assertSupportedOperator(string $operator, string $where): void {
		if (in_array($operator, Schema::MATCH_OPERATORS, true) === false) {
			throw new InvalidAuthorizationRuleException(
				message: "Authorization match for {$where} uses the unsupported operator '{$operator}'; supported are "
				.implode(', ', Schema::MATCH_OPERATORS)
			);
		}
	}//end assertSupportedOperator()

	/**
	 * Whether the operand must be a list: a `$in` or `$nin` that is no dynamic token.
	 *
	 * A dynamic token such as `$user.groups` resolves to a list at runtime.
	 *
	 * @param string $operator The operator.
	 * @param mixed  $operand  Its operand.
	 *
	 * @return bool
	 */
	private function needsListOperand(string $operator, mixed $operand): bool {
		if ($operator !== '$in' && $operator !== '$nin') {
			return false;
		}

		return (is_string($operand) === true && str_starts_with($operand, '$') === true) === false;
	}//end needsListOperand()
}//end class
