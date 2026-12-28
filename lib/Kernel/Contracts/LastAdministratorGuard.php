<?php

/**
 * Refuses removing the last administrator of a register or schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The administrators of a register or schema are the groups its `manage` rule
 * names. An edit that takes that rule from naming at least one group to naming
 * none is refused, naming the definition. An edit that does not touch the
 * authorization block, or a definition that never named one, passes.
 *
 * An organisation's administrator is its owner, and no update path clears the
 * owner, so an organisation needs no guard here.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class LastAdministratorGuard {

	/**
	 * The rule whose holders administer a definition.
	 */
	public const RULE = 'manage';

	/**
	 * The refusal for an edit that would leave a definition without an administrator.
	 *
	 * @param array{kind: string, name: string, stored: array|null} $definition The definition: `register` or `schema`,
	 *                                                                         its title or slug (named in the refusal)
	 *                                                                         and its stored authorization block.
	 * @param array<string, mixed>                                  $document   The incoming document.
	 *
	 * @return array<string, string>|null The refusal body, or null when the edit may go on.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public static function refusal(array $definition, array $document): ?array {
		if (array_key_exists('authorization', $document) === false) {
			return null;
		}

		if (self::removesLastHolder(stored: $definition['stored'], incoming: $document['authorization']) === false) {
			return null;
		}

		['kind' => $kind, 'name' => $name] = $definition;

		return [
			'error'  => sprintf("Removing the last administrator of %s '%s' is refused: it would be left without one.", $kind, $name),
			'reason' => 'last_administrator',
			'kind'   => $kind,
			'name'   => $name,
		];
	}//end refusal()

	/**
	 * Whether an incoming authorization leaves a stored administrator rule without holders.
	 *
	 * @param array<string, mixed>|null $stored   The stored authorization, or null.
	 * @param mixed                     $incoming The incoming authorization; anything but an array holds nobody.
	 *
	 * @return bool True when the stored rule had holders and the incoming one has none.
	 */
	private static function removesLastHolder(?array $stored, mixed $incoming): bool {
		if (is_array($incoming) === false) {
			$incoming = [];
		}

		return self::holders(rule: ($stored[self::RULE] ?? null)) !== []
			&& self::holders(rule: ($incoming[self::RULE] ?? null)) === [];
	}//end removesLastHolder()

	/**
	 * The groups a `manage` rule names: a string entry, or the `group` of an array entry.
	 *
	 * @param mixed $rule The rule as stored or sent.
	 *
	 * @return array<int, string> The named groups, without empty ones.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public static function holders(mixed $rule): array {
		if (is_array($rule) === false) {
			return [];
		}

		$holders = [];
		foreach ($rule as $entry) {
			$holder = self::holderOf(entry: $entry);
			if ($holder !== null) {
				$holders[] = $holder;
			}
		}

		return $holders;
	}//end holders()

	/**
	 * The holder one rule entry names: a group name, plain or as `{group: ...}`.
	 *
	 * @param mixed $entry The rule entry.
	 *
	 * @return string|null The holder, or null when the entry names nobody.
	 */
	private static function holderOf(mixed $entry): ?string {
		if (is_array($entry) === true) {
			$entry = ($entry['group'] ?? null);
		}

		if (is_string($entry) === true && trim($entry) !== '') {
			return $entry;
		}

		return null;
	}//end holderOf()
}//end class
