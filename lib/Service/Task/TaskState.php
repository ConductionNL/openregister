<?php

/**
 * The one task lifecycle, and the one mapping every legacy value goes through.
 *
 * The fleet spells task state in SIX incompatible vocabularies (`done` vs
 * `completed`, `cancelled` vs `terminated`, one in-progress state spelled
 * four ways). This class publishes the single mapping onto the six CMMN
 * plan-item states (ADR-098 D4), and every writer — migration or API —
 * resolves through it.
 *
 * Two rules make the mapping safe (design D-7):
 * - Values that COLLAPSE onto one state keep their distinction on `outcome`:
 *   `done` and `approved` both become `completed`, but their outcomes differ.
 * - An unrecognised value is REFUSED, naming itself. A coercing default
 *   would have absorbed procest writing `status:'open'` into an enum without
 *   `open` — a live defect that must surface during migration, loudly, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;

/**
 * Resolves any fleet status vocabulary onto the six CMMN states.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */
final class TaskState {

	/**
	 * Outcomes that reject or return the work, making a comment MANDATORY.
	 *
	 * @var array<int, string>
	 */
	public const REJECTING_OUTCOMES = TaskInterface::REJECTING_OUTCOMES;

	/**
	 * Outcomes that approve a sequence position when its template declares none.
	 *
	 * `done` is what the generic task screens send; `approved` is what
	 * migrated chains and explicit approve actions send.
	 *
	 * @var array<int, string>
	 */
	public const APPROVING_OUTCOMES = ['approved', 'done'];

	/**
	 * Resolve a status value — canonical or legacy — onto a CMMN state.
	 *
	 * A migration that knows its SOURCE vocabulary passes it: a value the
	 * source's own enum does not define is then refused even when the fleet
	 * mapping happens to know the word. That is the procest defect made
	 * loud — `CreateTaskHandler.php:76` writes `status:'open'` into a schema
	 * whose enum has no `open`; imported against that declared vocabulary,
	 * the write fails naming the value instead of laundering it.
	 *
	 * @param string $value The incoming status value.
	 * @param array<int, string>|null $sourceVocabulary The source's own
	 *                                declared enum, when the caller has one;
	 *                                null accepts the full fleet mapping.
	 *
	 * @return array{state: string, outcome: string|null} The state, and the
	 *         outcome distinction the collapse preserved (null when none).
	 *
	 * @throws TaskValidationException When the value is in no known
	 *         vocabulary, or not in the declared source vocabulary. Never
	 *         coerced to a default.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public static function normalise(string $value, ?array $sourceVocabulary = null): array {
		$trimmed = trim($value);
		self::assertMapped(value: $trimmed, sourceVocabulary: $sourceVocabulary);

		[$state, $outcome] = self::legacy()[$trimmed];

		return [
			'state' => $state,
			'outcome' => $outcome,
		];
	}//end normalise()

	/**
	 * Refuse a status the source vocabulary or the fleet mapping does not define.
	 *
	 * @param string $value The trimmed incoming status value.
	 * @param array<int, string>|null $sourceVocabulary The source's declared enum, or null.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException When the value is unmapped. Never coerced to a default.
	 */
	private static function assertMapped(string $value, ?array $sourceVocabulary): void {
		if ($sourceVocabulary !== null && in_array($value, $sourceVocabulary, true) === false) {
			throw new TaskValidationException(
				message: sprintf("Unmapped task status '%s': the declared source vocabulary does not define it, so it is refused, not defaulted.", $value)
			);
		}

		if (array_key_exists($value, self::legacy()) === false) {
			throw new TaskValidationException(
				message: sprintf("Unmapped task status '%s': it is in no known fleet vocabulary and is refused, not defaulted.", $value)
			);
		}
	}//end assertMapped()

	/**
	 * Whether a state is terminal.
	 *
	 * @param string $state One of the six CMMN states.
	 *
	 * @return boolean True for completed, terminated and disabled.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public static function isTerminal(string $state): bool {
		return in_array($state, Task::TERMINAL_STATES, true);
	}//end isTerminal()

	/**
	 * Whether an outcome rejects or returns the work.
	 *
	 * @param string|null $outcome The outcome, when any.
	 *
	 * @return boolean True when a non-empty comment is mandatory.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public static function isRejectingOutcome(?string $outcome): bool {
		if ($outcome === null) {
			return false;
		}

		return in_array(strtolower(trim($outcome)), self::REJECTING_OUTCOMES, true);
	}//end isRejectingOutcome()

	/**
	 * Whether an outcome approves, against a lowercased approving set.
	 *
	 * A rejecting outcome never approves, also when the set names it.
	 *
	 * @param string|null $outcome The outcome, when any.
	 * @param array<int, string> $approving The approving set, lowercased and trimmed.
	 *
	 * @return boolean True when the outcome is in the set and does not reject.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public static function isApprovingOutcome(?string $outcome, array $approving = self::APPROVING_OUTCOMES): bool {
		if ($outcome === null || self::isRejectingOutcome(outcome: $outcome) === true) {
			return false;
		}

		return in_array(strtolower(trim($outcome)), $approving, true);
	}//end isApprovingOutcome()

	/**
	 * Normalise a declared approving set: trimmed, lowercased, no empty entries.
	 *
	 * @param mixed $declared The declared `approvingOutcomes` value.
	 *
	 * @return array<int, string> The usable entries; empty when there are none.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
	 */
	public static function approvingSet(mixed $declared): array {
		return (new ApprovingOutcomeSet(declared: $declared))->entries();
	}//end approvingSet()

	/**
	 * The approving set a declaration resolves to: its usable entries, or the
	 * default set when it has none.
	 *
	 * @param mixed $declared The declared `approvingOutcomes` value.
	 *
	 * @return array<int, string> The approving set, never empty.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 */
	public static function approvingSetOrDefault(mixed $declared): array {
		$declaredSet = self::approvingSet(declared: $declared);
		if ($declaredSet === []) {
			return self::APPROVING_OUTCOMES;
		}

		return $declaredSet;
	}//end approvingSetOrDefault()

	/**
	 * The published mapping, for documentation surfaces and tests.
	 *
	 * @return array<string, array{0: string, 1: string|null}> value => [state, outcome].
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public static function mapping(): array {
		return self::legacy();
	}//end mapping()

	/**
	 * The published legacy mapping, value => [state, outcome], read once per
	 * process from task-state-legacy.json beside this class.
	 *
	 * An outcome of null means the legacy value carried no distinction worth
	 * preserving beyond the state itself. The six canonical CMMN states map to
	 * themselves with no outcome, so canonical input passes through unchanged.
	 * Then, in the file's order: the not-yet-started spellings (`reopen` keeps
	 * the outcome `reopened`); the spellings of in-progress; `blocked`, active
	 * work that cannot proceed, whose WHY belongs on `blocked_reason`, not in
	 * the state vocabulary; the completions, one state with distinct outcomes;
	 * deliberate non-performance as CMMN `disabled`; and the external
	 * terminations, one state with distinct outcomes.
	 *
	 * @return array<string, array{0: string, 1: string|null}> value => [state, outcome].
	 */
	private static function legacy(): array {
		static $legacy = null;
		$legacy ??= json_decode((string) file_get_contents(__DIR__ . '/task-state-legacy.json'), true, 3, JSON_THROW_ON_ERROR);

		return $legacy;
	}//end legacy()
}//end class
