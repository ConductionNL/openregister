<?php

/**
 * Tool Grant Codec
 *
 * RELOCATED FROM HERMIQ (ADR-099 §5), as a relocation with its tests and NOT a
 * rewrite. The capability axis — may agent X use tool T — is not agent-specific
 * and resolves against `ToolRegistryFacade`, which already lives here. Its codec
 * carries a measured scar (35 of 87 tools parsed wrong) and ADR-095's
 * persistence constraint, and a rewrite-while-moving would reopen both, so
 * nothing below this line changed except the namespace.
 *
 * 🔴 NAMED `Capability`, NEVER `Grant`. `Service\Delegation` answers a different
 * question — may principal P act as user B — and once both live in one codebase
 * the conflation risk rises rather than falls. A user approving a tool must not
 * be able to widen whose identity the agent wears.
 *
 * Reads and writes the LEGACY grant-string grammar — the one thing
 * {@see ToolGrantSet} needs in order to stop needing it.
 *
 * A grant used to be a string, and three spellings of that string are in
 * circulation: `pipelinq.lead.search` (app.subject.action),
 * `hermiq.listFiles` (app plus a camelCase name) and, from hand-written
 * providers, ids with no app prefix at all. On top of that, an argument-scoped
 * grant carries its constraints inside the same string as
 * `?key=value&other=in:a,b`, because the frozen `string[]` shape left nowhere
 * else to put them.
 *
 * 🔑 This class is where that grammar is understood, and it is the ONLY place.
 * Every consumer used to carry its own version of these rules, and they
 * disagreed — measurably, on 35 of 87 tools. Converting once, at the boundary,
 * and storing the result is what makes the disagreement impossible rather than
 * merely unlikely.
 *
 * ⚠️ Kept ONE-WAY on purpose. `coordinatesFor()` reads the grammar and
 * `grantStringFor()` writes it, but nothing here rebuilds a tool id from
 * coordinates: `hermiq.listFiles` sits at (hermiq, file, list) and rebuilding
 * from those gives `hermiq.file.list`, which is not a tool. The id is carried
 * through verbatim, always.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/structured-tool-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Capability;

/**
 * The legacy grant-string grammar, read and written in one place.
 *
 * @spec openspec/specs/structured-tool-grants/spec.md
 */
final class ToolGrantCodec {

	/**
	 * Opens the argument constraints of a grant: `{toolId}?arg=value`.
	 *
	 * @var string
	 */
	public const CONSTRAINT_OPENER = '?';

	/**
	 * Trailing fragment marking a grant as approval-waived:
	 * `{toolId}[?{constraints}][#noapproval]`. Matched as an exact suffix only.
	 *
	 * @var string
	 */
	public const WAIVER_FRAGMENT = '#noapproval';

	/**
	 * Separates one argument constraint from the next.
	 *
	 * @var string
	 */
	public const CONSTRAINT_SEPARATOR = '&';

	/**
	 * Marks a constraint value as a closed set rather than a pinned literal: `label=in:a,b,c`.
	 *
	 * @var string
	 */
	public const CONSTRAINT_SET_PREFIX = 'in:';

	/**
	 * Constraint mode: the argument must equal one literal value exactly.
	 *
	 * @var string
	 */
	public const CONSTRAINT_MODE_PIN = 'pin';

	/**
	 * Constraint mode: the argument must be a member of a closed value set.
	 *
	 * @var string
	 */
	public const CONSTRAINT_MODE_SET = 'set';

	/**
	 * One stored entry: the bare id, or `{id, args}` when it is constrained.
	 *
	 * The bare-id form is not an optimisation, it is what makes the stored JSON
	 * readable — the overwhelming majority of grants carry no constraints, and
	 * spelling every one of them `{"id": "..."}` would bury the few that do.
	 *
	 * @param string $id   The tool id.
	 * @param array<string, mixed> $args The argument constraints, if any.
	 *
	 * @return string|array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#scenario-two-constrained-grants-for-one-tool-both-survive
	 */
	public static function entryFor(string $id, array $args): string|array {
		if ($args === []) {
			return $id;
		}

		return ['id' => $id, 'args' => $args];
	}//end entryFor()

	/**
	 * The id and entry of a waived grant.
	 *
	 * An unconstrained waived grant keeps the fragment on its id, as it was always
	 * stored; a constrained one carries it as `waived: true` beside its arguments.
	 *
	 * @param string                      $id    The tool id, waiver removed.
	 * @param string|array<string, mixed> $entry The entry `entryFor()` built.
	 *
	 * @return array{0: string, 1: string|array<string, mixed>} The id and the entry, waiver kept.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	private static function withWaiver(string $id, string|array $entry): array {
		if (is_string($entry) === true) {
			$id .= self::WAIVER_FRAGMENT;
			return [$id, $id];
		}

		$entry['waived'] = true;

		return [$id, $entry];
	}//end withWaiver()

	/**
	 * The grant string for one stored entry.
	 *
	 * @param string|array<string, mixed> $entry The stored entry.
	 *
	 * @return string The grant string.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function grantStringFor(string|array $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		$id   = (string)($entry['id'] ?? '');
		$args = ($entry['args'] ?? []);
		if (is_array($args) === false || $args === []) {
			return $id;
		}

		$pairs = array_map(static fn (string|int $key, mixed $value): string => self::constraintPair(key: $key, value: $value), array_keys($args), $args);

		// The waiver fragment once for a waived entry, not at all otherwise.
		return $id . '?' . implode('&', $pairs) . str_repeat(self::WAIVER_FRAGMENT, count(self::waivedFlagOf(entry: $entry)));
	}//end grantStringFor()

	/**
	 * The `waived` flag of a constrained entry, as the part of the entry that carries it.
	 *
	 * @param array<string, mixed> $entry A structured entry.
	 *
	 * @return array{waived?: true} `['waived' => true]` for a waived entry, else empty.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	private static function waivedFlagOf(array $entry): array {
		if (($entry['waived'] ?? false) === true) {
			return ['waived' => true];
		}

		return [];
	}//end waivedFlagOf()

	/**
	 * One constraint of a grant string: `key=value`, or `key=in:a,b` for a closed value set.
	 *
	 * @param string|int $key   The argument name.
	 * @param mixed      $value The pinned value, or the list of allowed values.
	 *
	 * @return string The pair.
	 */
	private static function constraintPair(string|int $key, mixed $value): string {
		// The array case is handled FIRST. The unconditional `(string)$value`
		// that used to open this loop ran for arrays too, raising an
		// "Array to string conversion" warning on a value the next line then
		// overwrote — the output was right, the warning was noise.
		$encodedKey = self::encodeConstraintKey(part: (string) $key);
		if (is_array($value) === true) {
			// A closed value set, spelled the way the resolver's constraint
			// grammar reads it back.
			$members = [];
			foreach ($value as $member) {
				$members[] = self::encodeConstraintValue(part: (string) $member);
			}

			return $encodedKey . '=' . self::CONSTRAINT_SET_PREFIX . implode(',', $members);
		}

		$encoded = self::encodeConstraintValue(part: (string) $value);
		if (str_starts_with($encoded, self::CONSTRAINT_SET_PREFIX) === true) {
			// A pinned literal that happens to start with `in:` must not read back as a set.
			$encoded = 'in%3A' . substr($encoded, strlen(self::CONSTRAINT_SET_PREFIX));
		}

		return $encodedKey . '=' . $encoded;
	}//end constraintPair()

	/**
	 * Percent-encode the characters the grant grammar reads as structure in a value.
	 *
	 * `parseConstraintSet()` URL-decodes keys and values, so a stored `a&b` must be
	 * written back as `a%26b`: otherwise the next read splits it into two pairs and
	 * the grant silently changes. Only the grammar's own characters are encoded, so
	 * a plain value renders exactly as it was written.
	 *
	 * @param string $part The decoded value.
	 *
	 * @return string The encoded value.
	 */
	private static function encodeConstraintValue(string $part): string {
		return strtr($part, ['%' => '%25', '&' => '%26', ',' => '%2C', '#' => '%23']);
	}//end encodeConstraintValue()

	/**
	 * Percent-encode a constraint key: as a value, and `=` too, which ends a key.
	 *
	 * @param string $part The decoded key.
	 *
	 * @return string The encoded key.
	 */
	private static function encodeConstraintKey(string $part): string {
		return str_replace('=', '%3D', self::encodeConstraintValue(part: $part));
	}//end encodeConstraintKey()

	/**
	 * Where one legacy grant string belongs in the structure.
	 *
	 * ⚠️ This is the ONLY place the old string grammar is taken apart, and it
	 * runs once per agent per migration rather than on every read by every
	 * consumer. That is the point of the change: the guessing is not made
	 * cleverer, it is made to happen once and then be written down.
	 *
	 * The id is carried through verbatim, so a tool whose coordinates do not
	 * rebuild its id — `hermiq.listFiles` at (hermiq, file, list) — still
	 * dispatches to the right thing.
	 *
	 * @param string $grant The legacy grant string.
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string|array<string, mixed>}
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function coordinatesFor(string $grant): array {
		[$bare, $waived] = self::splitWaiver(grant: $grant);
		[$id, $args]     = self::splitGrant(grant: $bare);
		$entry           = self::entryFor(id: $id, args: $args);
		if ($waived === true) {
			[$id, $entry] = self::withWaiver(id: $id, entry: $entry);
		}

		$parts = self::splitId(id: $id);
		$app   = ($parts[0] ?? '');

		// `{app}.{subject}.{action}` — the derived shape, already structured.
		if (count($parts) >= 3) {
			return self::derivedCoordinates(parts: $parts, entry: $entry);
		}

		// `{app}.{name}` — hand-written. The name is BOTH the subject and the
		// action: it is a capability, not a verb applied to a noun, and pretending
		// otherwise is what produced subjects like "fetch" out of `webFetch`.
		$name = ($parts[1] ?? $app);

		return [$app, $name, $name, $entry];
	}//end coordinatesFor()

	/**
	 * The dot-separated segments of a tool id, in order: app, subject and action for a derived id.
	 *
	 * The one place a tool id is split; consumers read their coordinates here.
	 *
	 * @param string $id The tool id, without constraints.
	 *
	 * @return list<string> The segments.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function segmentsOf(string $id): array {
		return self::splitId(id: $id);
	}//end segmentsOf()

	/**
	 * The action of a derived `{app}.{subject}.{action}` id, or null for any other shape.
	 *
	 * @param string $id The tool id, without constraints.
	 *
	 * @return string|null The action, or null when the id is not three segments.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function derivedActionOf(string $id): ?string {
		$parts = self::splitId(id: $id);
		if (count($parts) !== 3) {
			return null;
		}

		return $parts[2];
	}//end derivedActionOf()

	/**
	 * Split a tool id on its dots; the one place a tool id is split.
	 *
	 * @param string $id The tool id, without constraints.
	 *
	 * @return list<string> The segments.
	 */
	private static function splitId(string $id): array {
		return explode('.', $id);
	}//end splitId()

	/**
	 * A grant string split into its id and its parsed constraints.
	 *
	 * @param string $grant The grant string.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The id and the constraints.
	 */
	private static function splitGrant(string $grant): array {
		[$id, $query] = self::splitGrantQuery(grant: $grant);
		if ($query === null) {
			return [$id, []];
		}

		return [$id, self::parseConstraints(query: $query)];
	}//end splitGrant()

	/**
	 * Split a grant into its tool id and its constraint query, dropping a trailing waiver.
	 *
	 * `id?` with nothing after the opener declares no constraint, the same as the bare id.
	 *
	 * @param string $grant The grant string.
	 *
	 * @return array{0: string, 1: string|null} The id and the query, null when there is none.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function splitGrantQuery(string $grant): array {
		[$grant] = self::splitWaiver(grant: $grant);

		$position = strpos($grant, self::CONSTRAINT_OPENER);
		if ($position === false) {
			return [$grant, null];
		}

		$query = substr($grant, ($position + 1));
		if ($query === '') {
			return [substr($grant, 0, $position), null];
		}

		return [substr($grant, 0, $position), $query];
	}//end splitGrantQuery()

	/**
	 * Split the approval waiver off a grant.
	 *
	 * @param string $grant The grant string.
	 *
	 * @return array{0: string, 1: bool} The grant without the waiver, and whether it had one.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function splitWaiver(string $grant): array {
		if (str_ends_with($grant, self::WAIVER_FRAGMENT) === false) {
			return [$grant, false];
		}

		return [substr($grant, 0, (0 - strlen(self::WAIVER_FRAGMENT))), true];
	}//end splitWaiver()

	/**
	 * The coordinates of a derived `{app}.{subject}.{action}` id.
	 *
	 * @param array<int, string> $parts The id's dot-separated parts (three or more).
	 * @param string|array       $entry The grant entry.
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string|array} App, subject, action and entry.
	 */
	private static function derivedCoordinates(array $parts, string|array $entry): array {
		$app     = $parts[0];
		$action  = (string)array_pop($parts);
		$subject = implode('.', array_slice($parts, 1));

		return [$app, $subject, $action, $entry];
	}//end derivedCoordinates()

	/**
	 * Parse the legacy `?key=value&other=in:a,b` constraint syntax.
	 *
	 * @param string $query The part after the `?`.
	 *
	 * @return array<string, mixed> The constraints.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function parseConstraints(string $query): array {
		$args = [];
		foreach (self::parseConstraintSet(query: $query) as $key => $constraint) {
			if ($constraint['mode'] === self::CONSTRAINT_MODE_SET) {
				$args[$key] = $constraint['values'];
				continue;
			}

			$args[$key] = $constraint['values'][0];
		}

		return $args;
	}//end parseConstraints()

	/**
	 * Parse a constraint query into one `{mode, values}` constraint per argument.
	 *
	 * Keys and values are URL-decoded; a key that is empty after trimming is
	 * skipped; a closed set drops empty and repeated members.
	 *
	 * @param string $query The part after the opener, waiver already removed.
	 *
	 * @return array<string, array{mode: string, values: list<string>}>
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function parseConstraintSet(string $query): array {
		$constraints = [];
		foreach (explode(self::CONSTRAINT_SEPARATOR, $query) as $pair) {
			if (str_contains($pair, '=') === false) {
				continue;
			}

			[$rawKey, $rawValue] = explode('=', $pair, 2);

			$key = rawurldecode(trim($rawKey));
			if ($key === '') {
				continue;
			}

			$constraints[$key] = self::parseConstraintValue(rawValue: $rawValue);
		}

		return $constraints;
	}//end parseConstraintSet()

	/**
	 * Parse one constraint value: a pinned literal, or a closed set after `in:`.
	 *
	 * @param string $rawValue The raw value.
	 *
	 * @return array{mode: string, values: list<string>}
	 */
	private static function parseConstraintValue(string $rawValue): array {
		if (str_starts_with($rawValue, self::CONSTRAINT_SET_PREFIX) === false) {
			return [
				'mode' => self::CONSTRAINT_MODE_PIN,
				'values' => [rawurldecode($rawValue)],
			];
		}

		// Decoded, without empty members and without repeats, in first-seen order.
		$members = array_map(rawurldecode(...), explode(',', substr($rawValue, strlen(self::CONSTRAINT_SET_PREFIX))));
		$values  = array_values(array_unique(array_filter($members, static fn (string $member): bool => $member !== '')));

		return ['mode' => self::CONSTRAINT_MODE_SET, 'values' => $values];
	}//end parseConstraintValue()

	/**
	 * One entry, or null when it is not usable.
	 *
	 * ⚠️ An entry with no `id` is DROPPED rather than defaulted to its
	 * coordinates. A grant that cannot name the tool it grants is not a narrower
	 * grant, it is an unusable one — and inventing `{app}.{subject}.{action}` for
	 * it would resolve to a tool id that may not exist, or worse, to one that
	 * does and was never granted.
	 *
	 * @param mixed $entry The stored entry.
	 *
	 * @return string|array<string, mixed>|null The clean entry, or null.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-tool-grants-are-a-structure-in-the-domain-and-a-list-in-storage
	 */
	public static function sanitiseEntry(mixed $entry): string|array|null {
		if (is_string($entry) === true && $entry !== '') {
			return $entry;
		}

		if (is_array($entry) === false) {
			return null;
		}

		return self::sanitisedObjectEntry(entry: $entry);
	}//end sanitiseEntry()

	/**
	 * An object entry kept as `{id, args}`, its bare id when it pins nothing, or null without an id.
	 *
	 * @param array<string, mixed> $entry The object entry.
	 *
	 * @return string|array|null The sanitised entry.
	 */
	private static function sanitisedObjectEntry(array $entry): string|array|null {
		$id = ($entry['id'] ?? '');
		if (is_string($id) === false || $id === '') {
			return null;
		}

		$args = ($entry['args'] ?? []);
		if (is_array($args) === false || $args === []) {
			return $id;
		}

		return ['id' => $id, 'args' => $args] + self::waivedFlagOf(entry: $entry);
	}//end sanitisedObjectEntry()
}//end class
