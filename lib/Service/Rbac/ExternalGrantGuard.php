<?php

/**
 * ExternalGrantGuard — a grant to a principal outside the organisation carries
 * an end date, or it does not exist.
 *
 * D-6 IS ONE SENTENCE: optional expiry is expiry nobody sets. The grammar
 * already has an ending, {@see GrantConstraints::UNTIL_KEY}, and an entry that
 * declares none simply never ends. That is right for a colleague and wrong for
 * the adviser who came in for six weeks, so the ending stops being optional for
 * the entries that say they are external.
 *
 * WHY DECLARED AND NOT INFERRED. The instance can say who is inside an
 * organisation, but inferring externality from that and then refusing writes
 * would retroactively invalidate every bare-string grant already written across
 * the fleet, which is a migration disguised as a guard. An entry declares
 * `external: true`, the guard refuses it without an end, and
 * {@see lapsingWithin()} names the ones about to run out so the holder is
 * warned before the work stops mid-sentence rather than after.
 *
 * WHAT THE LAPSE DOES NOT TOUCH. Nothing here, and nothing in GrantConstraints,
 * writes to an object. When the end arrives the entry stops answering and the
 * objects the collaborator wrote on are exactly as they were, still carrying
 * their author. The work survives the access because the two were never the
 * same record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Rbac
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeImmutable;

/**
 * Refuses an external grant with no end, and names the ones about to lapse.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
class ExternalGrantGuard implements ExternalGrantGuardInterface {
	/**
	 * The entry key declaring that a principal is outside the organisation.
	 *
	 * @var string
	 */
	public const EXTERNAL_KEY = 'external';

	/**
	 * The rule a refusal names.
	 *
	 * @var string
	 */
	public const RULE = 'external-grant-needs-an-end';

	/**
	 * Block keys that are settings rather than lists of entries.
	 *
	 * The same exclusions GrantConstraints makes, for the same reason: a
	 * setting is not a rule and has no principal to be external.
	 *
	 * @var array<int, string>
	 */
	private const SKIPPED_KEYS = ['public', 'inheritFromPublic'];

	/**
	 * The external entries in a block that carry no usable end date.
	 *
	 * An empty list means the block may be written. A non-empty one names every
	 * offending entry, so a caller fixes all of them in one pass rather than
	 * discovering them one refusal at a time.
	 *
	 * @param array|null $authorization The block as written.
	 *
	 * @return array<int, array<string, mixed>> The entries that must not be written.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function endlessExternalGrants(?array $authorization): array {
		$offending = [];

		foreach ($this->entries(authorization: $authorization) as $found) {
			if ($this->isExternal(entry: $found['entry']) === true && $this->hasUsableEnd(entry: $found['entry']) === false) {
				$offending[] = $this->endlessOffence(found: $found);
			}
		}

		return $offending;
	}//end endlessExternalGrants()

	/**
	 * The finding for an external grant written without a usable end date.
	 *
	 * @param array{action: string, entry: mixed} $found The entry and the action it sits under.
	 *
	 * @return array{action: string, principal: mixed, rule: string, message: string} The finding.
	 */
	private function endlessOffence(array $found): array {
		return [
			'action' => $found['action'],
			'principal' => $this->principalOf(entry: $found['entry']),
			'rule' => self::RULE,
			'message' => 'A grant to a principal outside the organisation carries an end date. '
				. 'Add `' . GrantConstraints::UNTIL_KEY . '` to this entry, or drop `'
				. self::EXTERNAL_KEY . '` if the principal is not external after all.',
		];
	}//end endlessOffence()

	/**
	 * The refusal body for a block that may not be written, or null.
	 *
	 * @param array|null $authorization The block as written.
	 *
	 * @return array<string, mixed>|null The refusal, or null when the block is fine.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	#[\Override]
	public function refusalFor(?array $authorization): ?array {
		$offending = $this->endlessExternalGrants(authorization: $authorization);
		if ($offending === []) {
			return null;
		}

		return [
			'error' => 'EXTERNAL_GRANT_REFUSED',
			'rule' => self::RULE,
			'message' => 'One or more grants to principals outside the organisation carry no end date, '
				. 'so nothing was saved.',
			'grants' => $offending,
		];
	}//end refusalFor()

	/**
	 * The external grants whose end arrives within the warning window.
	 *
	 * The holder is warned before it lapses so the work is not lost
	 * mid-sentence, which is only possible if somebody can ask which grants are
	 * about to run out.
	 *
	 * @param array|null       $authorization The block as written.
	 * @param LapseWindow|null $window        The moment and how far ahead to look; null for now and the default window.
	 *
	 * @return array<int, array<string, mixed>> The grants about to lapse, soonest first.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	#[\Override]
	public function lapsingWithin(?array $authorization, ?LapseWindow $window = null): array {
		$window ??= new LapseWindow(now: new DateTimeImmutable(), days: self::DEFAULT_WARNING_DAYS);
		return $this->lapsingIn(authorization: $authorization, window: $window);
	}//end lapsingWithin()

	/**
	 * The external grants whose end falls inside one window, soonest first.
	 *
	 * @param array|null  $authorization The block as written.
	 * @param LapseWindow $window        The moment and how far ahead to look.
	 *
	 * @return array<int, array<string, mixed>> The grants about to lapse.
	 */
	private function lapsingIn(?array $authorization, LapseWindow $window): array {
		$lapsing = [];
		foreach ($this->entries(authorization: $authorization) as $found) {
			$warning = $this->lapseWarning(found: $found, window: $window);
			if ($warning !== null) {
				$lapsing[] = $warning;
			}
		}

		usort(
			$lapsing,
			static fn (array $left, array $right): int => ($left['daysLeft'] <=> $right['daysLeft'])
		);

		return $lapsing;
	}//end lapsingIn()

	/**
	 * The warning for one entry whose external end falls inside the window, or null.
	 *
	 * @param array{action: string, entry: mixed} $found  The entry and the action it was written under.
	 * @param LapseWindow                         $window The moment and how far ahead to look.
	 *
	 * @return array<string, mixed>|null The warning.
	 */
	private function lapseWarning(array $found, LapseWindow $window): ?array {
		$ends = $this->externalEndOf(entry: $found['entry']);
		// An end already past is not a warning, it is a lapse. Reporting it
		// as "about to lapse" would send somebody to renew access that has
		// already stopped answering.
		if ($ends === null || $ends <= $window->now->getTimestamp() || $ends > $window->horizon()) {
			return null;
		}

		return [
			'action' => $found['action'],
			'principal' => $this->principalOf(entry: $found['entry']),
			'holders' => $this->holdersOf(entry: $found['entry']),
			'endsAt' => date(DATE_ATOM, $ends),
			'daysLeft' => (int)ceil((($ends - $window->now->getTimestamp()) / 86400)),
		];
	}//end lapseWarning()

	/**
	 * The end of an external entry, or null for an internal one or one without an end.
	 *
	 * @param mixed $entry One entry.
	 *
	 * @return int|null The end, as a Unix timestamp.
	 */
	private function externalEndOf(mixed $entry): ?int {
		if ($this->isExternal(entry: $entry) === false) {
			return null;
		}

		return $this->endOf(entry: $entry);
	}//end externalEndOf()

	/**
	 * Every entry in a block, with the action it was written under.
	 *
	 * @param array|null $authorization The block.
	 *
	 * @return array<int, array{action: string, entry: mixed}> The entries.
	 */
	private function entries(?array $authorization): array {
		if (is_array($authorization) === false) {
			return [];
		}

		$found = [];
		foreach ($authorization as $action => $value) {
			if (self::isRuleList(action: $action, value: $value) === false) {
				continue;
			}

			$found = array_merge($found, self::entriesUnder(action: $action, entries: $value));
		}

		return $found;
	}//end entries()

	/**
	 * Whether a block key and its value are a verb's rule list.
	 *
	 * @param mixed $action The key.
	 * @param mixed $value  Its value.
	 *
	 * @return bool True for a verb that is not skipped, holding a list.
	 */
	private static function isRuleList(mixed $action, mixed $value): bool {
		return (is_string($action) === true
			&& in_array($action, self::SKIPPED_KEYS, true) === false
			&& is_array($value) === true);
	}//end isRuleList()

	/**
	 * Every entry of one verb's rule list, with the verb.
	 *
	 * @param string            $action  The verb.
	 * @param array<int, mixed> $entries The entries.
	 *
	 * @return array<int, array{action: string, entry: mixed}> The entries.
	 */
	private static function entriesUnder(string $action, array $entries): array {
		$found = [];
		foreach ($entries as $entry) {
			$found[] = [
				'action' => $action,
				'entry' => $entry,
			];
		}

		return $found;
	}//end entriesUnder()

	/**
	 * Whether an entry declares its principal is outside the organisation.
	 *
	 * @param mixed $entry The entry as written.
	 *
	 * @return bool True when it declares itself external.
	 */
	private function isExternal(mixed $entry): bool {
		if (is_array($entry) === false) {
			return false;
		}

		return (($entry[self::EXTERNAL_KEY] ?? false) === true);
	}//end isExternal()

	/**
	 * Whether an entry carries an end date anybody can read.
	 *
	 * Fail closed on an unreadable one, exactly as GrantConstraints does: an
	 * `until` nobody can parse is not an end, and treating it as one would turn
	 * a typo into the permanent access this rule exists to prevent.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return bool True when the end is present and readable.
	 */
	private function hasUsableEnd(array $entry): bool {
		return ($this->endOf(entry: $entry) !== null);
	}//end hasUsableEnd()

	/**
	 * An entry's end as a timestamp, or null when it has none it can read.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return int|null The timestamp.
	 */
	private function endOf(mixed $entry): ?int {
		if (is_array($entry) === false) {
			return null;
		}

		return $this->timestampOf(until: ($entry[GrantConstraints::UNTIL_KEY] ?? null));
	}//end endOf()

	/**
	 * A written end as a timestamp, or null when it is blank or unreadable.
	 *
	 * @param mixed $until The entry's end as written.
	 *
	 * @return int|null The timestamp.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	private function timestampOf(mixed $until): ?int {
		if (is_string($until) === false || trim($until) === '') {
			return null;
		}

		$ends = strtotime($until);
		if ($ends === false) {
			return null;
		}

		return $ends;
	}//end timestampOf()

	/**
	 * Who holds a grant, read by the entry's own keys and compared as access enforcement compares them.
	 *
	 * An entry naming both a user and a group is held by both. The ids are kept
	 * exactly as written, so a padded id resolves to nobody here as it grants
	 * nobody there.
	 *
	 * @param array<string, mixed> $entry The external entry.
	 *
	 * @return array<int, array{kind: string, id: string}> The holders.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	private function holdersOf(array $entry): array {
		$holders = [];
		foreach (['user', 'group'] as $kind) {
			$id = ($entry[$kind] ?? null);
			if (is_string($id) === true && $id !== '') {
				$holders[] = ['kind' => $kind, 'id' => $id];
			}
		}

		return $holders;
	}//end holdersOf()

	/**
	 * The principal an entry names, for the refusal to be actionable.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return string The principal, or an empty string when it names none.
	 */
	private function principalOf(mixed $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === false) {
			return '';
		}

		return $this->firstNamedPrincipal(entry: $entry);
	}//end principalOf()

	/**
	 * The first non-blank principal key of an entry, in the order a refusal names it.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string The principal, or an empty string when it names none.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	private function firstNamedPrincipal(array $entry): string {
		foreach (['name', 'principal', 'id', 'user', 'group'] as $key) {
			$value = ($entry[$key] ?? null);
			if (is_string($value) === true && trim($value) !== '') {
				return $value;
			}
		}

		return '';
	}//end firstNamedPrincipal()
}//end class
