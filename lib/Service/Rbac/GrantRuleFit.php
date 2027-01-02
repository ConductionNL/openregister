<?php

/**
 * How one authorization entry fits one record, and whom it names.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;

/**
 * Evaluates a rule entry's `match` clause against a record for the grants list.
 *
 * The static part of a clause goes through {@see ConditionMatcher}, the
 * matcher the single-object decision uses, so the list and the decision agree
 * by construction. The part that reads who is asking cannot be answered for
 * everybody and is reported as relative instead.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class GrantRuleFit {

	/**
	 * Pseudo principals a rule can name, which are not Nextcloud users or groups.
	 *
	 * @var string[]
	 */
	private const PSEUDO_PRINCIPALS = ['public', 'authenticated'];

	/**
	 * Tokens in a match value that read who is asking.
	 *
	 * @var string[]
	 */
	private const CALLER_TOKENS = ['$userId', '$user', '$organisation', '$activeOrganisation'];

	/**
	 * Constructor.
	 *
	 * @param ConditionMatcherInterface $matcher The matcher the single-object decision uses.
	 */
	public function __construct(
		private readonly ConditionMatcherInterface $matcher,
	) {
	}//end __construct()

	/**
	 * How one rule entry fits this record, or null when its condition does not.
	 *
	 * The static part of a `match` clause is evaluated against the record. The
	 * part that reads who is asking cannot be answered for everybody, so the
	 * entry is kept and reported as relative.
	 *
	 * @param HeldRule             $rule     The entry as written and the role it came through.
	 * @param array<string, mixed> $envelope The record as the matcher reads it.
	 *
	 * @return array{matchedOn: string[], relative: bool}|null The fit.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fitOf(HeldRule $rule, array $envelope): ?array {
		return $this->fitOfMatch(match: $rule->matchClause(), envelope: $envelope);
	}//end fitOf()

	/**
	 * How one `match` clause fits this record, or null when its static part does not.
	 *
	 * @param mixed                $match    The clause as written.
	 * @param array<string, mixed> $envelope The record as the matcher reads it.
	 *
	 * @return array{matchedOn: string[], relative: bool}|null The fit.
	 */
	private function fitOfMatch(mixed $match, array $envelope): array|null {
		if (self::isEmptyMatch(match: $match) === true) {
			return ['matchedOn' => [], 'relative' => false];
		}

		$static = $this->staticPart(match: $match);
		if ($this->staticFits(static: $static, envelope: $envelope) === false) {
			return null;
		}

		return ['matchedOn' => array_map('strval', array_keys($match)), 'relative' => count($static) !== count($match)];
	}//end fitOfMatch()

	/**
	 * Whether a `match` clause is absent or empty, and so constrains nothing.
	 *
	 * @param mixed $match The clause as written.
	 *
	 * @return bool
	 */
	private static function isEmptyMatch(mixed $match): bool {
		return is_array($match) === false || $match === [];
	}//end isEmptyMatch()

	/**
	 * Whether the record meets a clause's static conditions; no static condition is always met.
	 *
	 * @param array<string, mixed> $static   The clause's static conditions.
	 * @param array<string, mixed> $envelope The record as the matcher reads it.
	 *
	 * @return bool
	 */
	private function staticFits(array $static, array $envelope): bool {
		return $static === [] || $this->matcher->objectMatchesConditions(object: $envelope, match: $static) === true;
	}//end staticFits()

	/**
	 * The part of a `match` clause that does not read who is asking.
	 *
	 * @param array<string, mixed> $match The clause.
	 *
	 * @return array<string, mixed> The static conditions.
	 */
	private function staticPart(array $match): array {
		$static = [];
		foreach ($match as $property => $value) {
			if ($this->readsTheCaller(value: $value) === false) {
				$static[$property] = $value;
			}
		}

		return $static;
	}//end staticPart()

	/**
	 * Whether a match value reads who is asking.
	 *
	 * @param mixed $value The value as written, a token, a literal or an operator object.
	 *
	 * @return bool True when it names the caller, the caller's groups or organisation, or `$memberOf`.
	 */
	private function readsTheCaller(mixed $value): bool {
		if (is_string($value) === true) {
			return self::isCallerToken(value: $value);
		}

		if (is_array($value) === false) {
			return false;
		}

		if (array_key_exists(MemberOfResolver::OPERATOR, $value) === true) {
			return true;
		}

		return $this->anyOperandReadsTheCaller(operands: $value);
	}//end readsTheCaller()

	/**
	 * Whether a string is a caller token, or a path into one (`$organisation.uuid`).
	 *
	 * @param string $value The value as written.
	 *
	 * @return bool True when it names the caller, the caller's groups or organisation.
	 */
	private static function isCallerToken(string $value): bool {
		if (in_array($value, self::CALLER_TOKENS, true) === true) {
			return true;
		}

		foreach (self::CALLER_TOKENS as $token) {
			if (str_starts_with($value, $token . '.') === true) {
				return true;
			}
		}

		return false;
	}//end isCallerToken()

	/**
	 * Whether any operand of an operator object reads who is asking.
	 *
	 * @param array<mixed> $operands The operator object's values.
	 *
	 * @return bool True when one of them does.
	 */
	private function anyOperandReadsTheCaller(array $operands): bool {
		foreach ($operands as $operand) {
			if ($this->readsTheCaller(value: $operand) === true) {
				return true;
			}
		}

		return false;
	}//end anyOperandReadsTheCaller()

	/**
	 * The type and id of the principal a rule names: `user`, `app`, a pseudo principal, else `group`.
	 *
	 * @param string $principal The principal as the rule reader reports it.
	 * @param mixed  $entry     The entry as written, or a role's holder list.
	 *
	 * @return array{0: string, 1: string} The type and id.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function principalOf(string $principal, mixed $entry): array {
		$named = self::namedPrincipal(principal: $principal, entry: $entry);
		if ($named !== null) {
			return $named;
		}

		if (in_array($principal, self::PSEUDO_PRINCIPALS, true) === true) {
			return [$principal, $principal];
		}

		return ['group', $principal];
	}//end principalOf()

	/**
	 * The user or app a principal names, or null when it is a pseudo principal or a group.
	 *
	 * @param string $principal The principal as the rule reader reports it.
	 * @param mixed  $entry     The entry as written, or a role's holder list.
	 *
	 * @return array{0: string, 1: string}|null The type and id.
	 */
	private static function namedPrincipal(string $principal, mixed $entry): ?array {
		if (str_starts_with($principal, 'user:') === true) {
			return ['user', substr($principal, strlen('user:'))];
		}

		// An app identity (`app:<appId>`, the actor ObjectService::runForOrganisationAsApp()
		// acts as) is not a Nextcloud group: reported as one, an access card listed
		// it as a group without a name.
		$appId = self::appIdOf(principal: $principal);
		if ($appId !== null) {
			return ['app', $appId];
		}

		if (self::entryNamesUser(principal: $principal, entry: $entry) === true) {
			return ['user', $principal];
		}

		return null;
	}//end namedPrincipal()

	/**
	 * The app id of an app principal (`app:<appId>`), or null for any other principal.
	 *
	 * @param string $principal The principal.
	 *
	 * @return string|null
	 */
	private static function appIdOf(string $principal): ?string {
		if (str_starts_with($principal, 'app:') === true && strlen($principal) > strlen('app:')) {
			return substr($principal, strlen('app:'));
		}

		return null;
	}//end appIdOf()

	/**
	 * Whether the entry, or one of a role's holders, names the principal as a user (`{user: <id>}`).
	 *
	 * @param string $principal The principal.
	 * @param mixed  $entry     The entry as written, or a role's holder list.
	 *
	 * @return bool
	 */
	private static function entryNamesUser(string $principal, mixed $entry): bool {
		foreach (self::candidatesOf(entry: $entry) as $candidate) {
			if (is_array($candidate) === true && ($candidate['user'] ?? null) === $principal) {
				return true;
			}
		}

		return false;
	}//end entryNamesUser()

	/**
	 * The entries to read: a role's holder list as is, any other entry on its own.
	 *
	 * @param mixed $entry The entry as written, or a role's holder list.
	 *
	 * @return array<int, mixed>
	 */
	private static function candidatesOf(mixed $entry): array {
		if (is_array($entry) === true && array_is_list($entry) === true) {
			return $entry;
		}

		return [$entry];
	}//end candidatesOf()
}//end class
