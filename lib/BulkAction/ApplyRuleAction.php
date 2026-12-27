<?php

/**
 * OpenRegister ApplyRuleAction
 *
 * The bulk action a rule replay runs: evaluate one declared rule against one
 * existing object, and write what it derives.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BulkAction
 * @package  OCA\OpenRegister\BulkAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use Throwable;
use OCA\OpenRegister\Service\Rules\ApplyRuleServices;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Applying a rule to objects that already exist.
 *
 * D-5: the dry run and the replay are the same evaluation with one flag. This
 * action is the replay's per-object half, and `$commit` is that flag: the
 * preview and the commit call the same method, so a rehearsal cannot report
 * one thing and the run do another.
 *
 * ONLY A CALCULATION IS REPLAYABLE. A state field block decides what a render
 * shows, a lifecycle condition guards a move nobody is making, and a flow is a
 * run with a log of its own. Applying any of the three to a stored object
 * would be inventing an event. They are skipped with the reason said out loud
 * rather than reported as applied, which is the same line
 * {@see \OCA\OpenRegister\Service\Rules\RuleTrialService} draws for the dry run.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The action composes the inventory,
 *   the evaluator and the write path, which are the three halves of applying a rule.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class ApplyRuleAction implements ApplyRuleActionInterface {

	/**
	 * Constructor.
	 *
	 * @param ApplyRuleServices $rules  Rule inventory and calculation evaluator.
	 * @param BulkObjectAccess  $access The member's schema, the object write path and the log.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ApplyRuleServices $rules,
		private readonly BulkObjectAccess $access,
	) {
	}//end __construct()

	/**
	 * The action's stable id.
	 *
	 * @return string The action id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * The label an operator reads.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getLabel(): string {
		return 'Apply a rule';
	}//end getLabel()

	/**
	 * One sentence saying what the action does.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return 'Runs one declared rule over objects that already exist and writes what it derives. '
			. 'Objects the rule already agrees with are skipped.';
	}//end getDescription()

	/**
	 * A replay is a deliberate act, and it says why it was made.
	 *
	 * The replay writes a derived value over data a caseworker may have typed.
	 * That is the class of change D-7 of `bulk-action-jobs` requires a written
	 * reason for.
	 *
	 * @return bool True.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function requiresJustification(): bool {
		return true;
	}//end requiresJustification()

	/**
	 * The guards the engine enforces for this action.
	 *
	 * A rule is declared on one schema, so a selection spanning more than one
	 * is a selection the rule cannot mean.
	 *
	 * @return array<int, string> The homogeneity guard.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getGuards(): array {
		return [self::GUARD_HOMOGENEITY];
	}//end getGuards()

	/**
	 * Check the parameters before a job is created.
	 *
	 * @param array<string, mixed> $parameters The parameters the caller sent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the rule is not named.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validateParameters(array $parameters): void {
		if (self::isFilled(value: ($parameters['schema'] ?? null)) === false || self::isFilled(value: ($parameters['ruleId'] ?? null)) === false) {
			throw new InvalidArgumentException(
				'The action ' . self::ID . ' needs a "schema" and the "ruleId" of a rule that schema declares.'
			);
		}

		if ($this->ruleFor(parameters: $parameters) === null) {
			throw new InvalidArgumentException(
				sprintf('Schema "%s" declares no rule "%s".', $parameters['schema'], $parameters['ruleId'])
			);
		}
	}//end validateParameters()

	/**
	 * Whether a parameter is a non-empty string.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return bool True for a non-empty string.
	 */
	private static function isFilled(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isFilled()

	/**
	 * Rehearse or make the write for one object.
	 *
	 * @param BulkStep $step The member, the job's parameters, rehearsal or commit, and the actor.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named constructors are
	 *   its only constructor: the class is immutable and its private __construct exists
	 *   so an outcome cannot be built without saying which of the four it is.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function apply(BulkStep $step): BulkActionResult {
		$rule = $this->ruleFor(parameters: $step->parameters);
		if ($rule === null) {
			return BulkActionResult::failed(
				message: sprintf('The rule "%s" is no longer declared.', (string)($step->parameters['ruleId'] ?? ''))
			);
		}

		$notReplayable = $this->notReplayable(rule: $rule);
		if ($notReplayable !== null) {
			return BulkActionResult::skipped(reason: $notReplayable);
		}

		return $this->replay(step: $step, rule: $rule);
	}//end apply()

	/**
	 * Why a declared rule derives nothing to replay, or null when it does.
	 *
	 * @param RuleDescriptor $rule The rule.
	 *
	 * @return string|null The reason to skip, or null.
	 */
	private function notReplayable(RuleDescriptor $rule): ?string {
		if ($rule->getKind() !== RuleVocabulary::KIND_CALCULATION) {
			return sprintf(
				'A rule of kind "%s" derives no value for a stored object, so there is nothing to replay.',
				$rule->getKind()
			);
		}

		if ($rule->isEnabled() === false) {
			return 'The rule is switched off.';
		}

		return null;
	}//end notReplayable()

	/**
	 * Evaluate a replayable rule against the object and write what it derives.
	 *
	 * @param BulkStep       $step The member, rehearsal or commit, and the actor.
	 * @param RuleDescriptor $rule The calculation rule, switched on.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 */
	private function replay(BulkStep $step, RuleDescriptor $rule): BulkActionResult {
		$current = $step->object->getObject();

		try {
			// No SequenceContext: a replay must never reserve a running number.
			$value = $this->rules->evaluator->evaluate($current, $rule->getCondition());
		} catch (Throwable $failure) {
			return BulkActionResult::failed(message: $failure->getMessage());
		}

		$key = $rule->getKey();
		if (array_key_exists($key, $current) === true && $current[$key] === $value) {
			return BulkActionResult::skipped(reason: 'The object already carries the value this rule derives.');
		}

		return $this->rehearseOrWrite(step: $step, patch: [$key => $value]);
	}//end replay()

	/**
	 * On a rehearsal, report that the rule would write; on a commit, write what it derives.
	 *
	 * @param BulkStep             $step  The member, rehearsal or commit, and the actor.
	 * @param array<string, mixed> $patch The derived value under the rule's key.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 */
	private function rehearseOrWrite(BulkStep $step, array $patch): BulkActionResult {
		if ($step->commit === false) {
			return BulkActionResult::applied();
		}

		return $this->write(step: $step, patch: $patch);
	}//end rehearseOrWrite()

	/**
	 * Write the derived value onto one object.
	 *
	 * @param BulkStep             $step  The member and the user the job runs as.
	 * @param array<string, mixed> $patch The merge patch.
	 *
	 * @return BulkActionResult The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) See apply().
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function write(BulkStep $step, array $patch): BulkActionResult {
		try {
			$this->access->objects->patchObject(patch: self::objectPatch(step: $step, patch: $patch));
		} catch (Throwable $failure) {
			$this->access->logger->warning(
				message: '[ApplyRuleAction] Write failed for object',
				context: ['action' => self::ID, 'object' => $step->object->getUuid(), 'error' => $failure->getMessage()]
			);

			return BulkActionResult::failed(message: $failure->getMessage());
		}

		return BulkActionResult::applied();
	}//end write()

	/**
	 * The patch that writes the derived value onto the member, as the job's user.
	 *
	 * @param BulkStep             $step  The member and the user the job runs as.
	 * @param array<string, mixed> $patch The merge patch.
	 *
	 * @return ObjectPatch The patch.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private static function objectPatch(BulkStep $step, array $patch): ObjectPatch {
		$object = $step->object;

		return new ObjectPatch(
			objectId: (string)$object->getUuid(),
			data: $patch,
			target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
			currentUser: $step->actor
		);
	}//end objectPatch()

	/**
	 * The rule the job's parameters name, or null when they name none.
	 *
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return RuleDescriptor|null The rule, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function ruleFor(array $parameters): ?RuleDescriptor {
		try {
			$schema = $this->access->schemas->find((string)($parameters['schema'] ?? ''));

			return $this->rules->inventory->find(schema: $schema, ruleId: (string)($parameters['ruleId'] ?? ''));
		} catch (Throwable $failure) {
			return null;
		}
	}//end ruleFor()
}//end class
