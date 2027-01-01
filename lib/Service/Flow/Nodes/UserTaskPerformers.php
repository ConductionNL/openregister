<?php

/**
 * Who the step asks, and what asking them costs.
 *
 * Separate from {@see UserTaskNode} because it answers a different question.
 * The node orchestrates a task's lifecycle — create it, arm its clock, suspend,
 * resume, read the answer. This decides who the task is FOR, and it is the only
 * place that knows an agent is asked differently from a person.
 *
 * Both of its questions are asked at task-creation time, and both are asked
 * THERE for the same reason: it is the moment somebody actually has to be
 * found. A step naming a committee that has no members today may well have
 * members next week, so refusing to SAVE the flow over it would make the flow
 * unauthorable for a reason that has nothing to do with the flow.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-typed-principals/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalReference;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistryInterface;
use OCP\IL10N;
use RuntimeException;
use UnexpectedValueException;

/**
 * Resolves and asks a user task's performers.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md
 */
class UserTaskPerformers {

	/**
	 * Resolves a reference to who it currently means.
	 *
	 * @var PrincipalResolverRegistryInterface|null
	 */
	private readonly ?PrincipalResolverRegistryInterface $principals;

	/**
	 * Asks an agent performer for its turn.
	 *
	 * @var UserTaskAgentRequest
	 */
	private readonly UserTaskAgentRequest $agents;

	/**
	 * Constructor.
	 *
	 * @param UserTaskConfig $config Reads the step's performer fields.
	 * @param UserTaskHooks  $hooks  The principal resolvers and the event dispatcher an agent's turn is asked on.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	public function __construct(
		private readonly UserTaskConfig $config,
		UserTaskHooks $hooks=new UserTaskHooks(),
	) {
		$this->principals = $hooks->principals;
		$this->agents     = new UserTaskAgentRequest(events: $hooks->events);
	}//end __construct()

	/**
	 * Refuse to raise a task nobody can perform.
	 *
	 * 🔴 THIS IS THE MEASURED DEFECT, INVERTED. A step naming a group that has
	 * no members — or that does not exist — created a task addressed to
	 * nobody. The run suspended, a heartbeat re-read it every few minutes, and
	 * NOTHING said anything: the task existed, the run was healthy, and the
	 * approval simply never happened. Silence was the defect.
	 *
	 * A loud step failure is strictly better even when the author chooses to
	 * continue past it, because it is subject to the flow's own `onError`
	 * policy — which is a decision the author gets to make, and silence is not.
	 *
	 * Only checked when the instance can resolve at all, and only for steps
	 * that name somebody: an unassigned step is deliberately open, and refusing
	 * one would close a door the spec holds open.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When every named performer resolves to nobody.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	public function refuseIfNobodyHoldsThem(array $config): void {
		$named = $this->namedWithoutHolders(config: $config);
		if ($named === []) {
			return;
		}

		throw new RuntimeException($this->nobodyHoldsThemMessage(named: $named));
	}//end refuseIfNobodyHoldsThem()

	/**
	 * The refusal for a step whose named performers nobody currently holds.
	 *
	 * @param array $named The step's performer references.
	 *
	 * @return string The message.
	 */
	private function nobodyHoldsThemMessage(array $named): string {
		return sprintf(
			'openregister.user-task cannot raise a task: it asks %s, and nobody currently holds any of them. '
				. '%sThe step fails rather than creating a task addressed to nobody.',
			implode(', ', array_map(static fn ($r): string => (string)$r, $named)),
			$this->whyNobody(named: $named)
		);
	}//end nobodyHoldsThemMessage()

	/**
	 * The performers the step names when nobody currently holds any of them, otherwise an empty list.
	 *
	 * @param array<string, mixed> $config The node configuration.
	 *
	 * @return array The named performers that nobody holds.
	 */
	private function namedWithoutHolders(array $config): array {
		if ($this->principals === null) {
			return [];
		}

		$named = $this->config->performers(config: $config);
		if ($named === [] || $this->principals->resolveAll(references: $named) !== []) {
			return [];
		}

		return $named;
	}//end namedWithoutHolders()

	/**
	 * Which named performers do not exist and which exist with nobody in them.
	 *
	 * The two are fixed in different places (create the group, or put people
	 * in it), so the failure says which. A reference whose resolver cannot
	 * tell is left out, and the sentence is empty when none can.
	 *
	 * @param array $named The step's performer references.
	 *
	 * @return string One sentence per kind, each ending in a space, or "".
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-a-reference-that-resolves-to-nobody-refuses-the-task
	 */
	private function whyNobody(array $named): string {
		[$missing, $empty] = $this->sortByExistence(named: $named);

		$why = '';
		if ($missing !== []) {
			$why .= 'No such principal: '.implode(', ', $missing).'. ';
		}

		if ($empty !== []) {
			$why .= 'Exists, but resolved to no users: '.implode(', ', $empty).'. ';
		}

		return $why;

	}//end whyNobody()

	/**
	 * Sort the named principals into those that do not exist and those that do.
	 *
	 * A principal whose existence cannot be told (no principal directory) is in neither list.
	 *
	 * @param array $named The principal references the step names.
	 *
	 * @return array{0: list<string>, 1: list<string>} The missing references, then the existing ones.
	 */
	private function sortByExistence(array $named): array {
		$missing = [];
		$empty   = [];
		foreach ($named as $reference) {
			$exists = $this->principals?->exists(reference: $reference);
			if ($exists === false) {
				$missing[] = (string)$reference;
			} else if ($exists === true) {
				$empty[] = (string)$reference;
			}
		}

		return [$missing, $empty];
	}//end sortByExistence()

	/**
	 * Who the step's performers resolved to when the task was raised, as evidence.
	 *
	 * 🔴 EVIDENCE ONLY. It goes into the task's `metadata`, which no lifecycle,
	 * authorization or inbox rule may read. Who may answer is decided by
	 * resolving the reference again at answer time, so a person who has left
	 * the group since is refused while still appearing here as one of those
	 * asked. Reading this list to authorise would freeze a membership the
	 * organisation has already changed.
	 *
	 * @param array<string, mixed> $config The node configuration.
	 *
	 * @return array{resolvedAt: string, principals: list<string>, users: list<string>}|null
	 *   Null when nothing can resolve or the step names no performer.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-authorisation-to-answer-is-resolver-backed
	 */
	public function resolutionEvidence(array $config): ?array {
		if ($this->principals === null) {
			return null;
		}

		$named = $this->config->performers(config: $config);
		if ($named === []) {
			return null;
		}

		return $this->evidenceFor(named: $named, principals: $this->principals);
	}//end resolutionEvidence()

	/**
	 * The evidence record for the performers a step names, resolved now.
	 *
	 * @param list<PrincipalReference>           $named      The step's performer references; not empty.
	 * @param PrincipalResolverRegistryInterface $principals The registry that resolves them.
	 *
	 * @return array{resolvedAt: string, principals: list<string>, users: list<string>}
	 */
	private function evidenceFor(array $named, PrincipalResolverRegistryInterface $principals): array {
		return [
			'resolvedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'principals' => array_values(array_map(static fn ($reference): string => (string)$reference, $named)),
			'users' => array_values(array_unique($principals->resolveAll(references: $named))),
		];
	}//end evidenceFor()

	/**
	 * Ask an agent performer to take its turn.
	 *
	 * Delegates to {@see UserTaskAgentRequest}, which holds why and how.
	 *
	 * @param UserTaskStep $step The step configuration and run context.
	 * @param Task         $task The task just created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	public function askAnyAgent(UserTaskStep $step, Task $task): void {
		$this->agents->ask(step: $step, task: $task);

	}//end askAnyAgent()

	/**
	 * What KIND of performer the task records.
	 *
	 * 🔑 DERIVED FROM THE REFERENCE, NOT AUTHORED. With every reference
	 * carrying its own type, an authored `performerType` is a second, weaker
	 * copy of the same fact, and two sources of one truth is how they drift —
	 * a step assigned to a group and typed `user`, and nothing to say which was
	 * meant.
	 *
	 * The COLUMN stays, because it is on the task row and other things read it.
	 * An explicitly authored value still wins, so no stored flow changes
	 * meaning; it is simply no longer something the form asks for.
	 *
	 * A type the task row has no word for — a position, a function — records as
	 * `user`, because that is what the row's vocabulary can say, and the
	 * reference itself carries the precise answer anyway.
	 *
	 * @param array<string, mixed>           $config     The step configuration.
	 * @param array<int, PrincipalReference> $performers Who the step names.
	 *
	 * @return string One of Task::PERFORMER_TYPES.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	public static function kindFor(array $config, array $performers): string {
		$authored = trim((string)($config['performerType'] ?? ''));
		if ($authored !== '') {
			return $authored;
		}

		foreach ($performers as $reference) {
			if (in_array($reference->type, Task::PERFORMER_TYPES, true) === true) {
				return $reference->type;
			}
		}

		return Task::PERFORMER_USER;

	}//end kindFor()

	/**
	 * Refuse a performer whose TYPE nothing on this instance understands.
	 *
	 * 🔴 REFUSED AT SAVE, AND NOT RESOLVED HERE. These are two different kinds
	 * of wrongness found by two different people. An unknown TYPE is a defect
	 * in the document: the author is at the keyboard, the field is on screen,
	 * and the fix is to pick a different type. An EMPTY RESOLUTION is a fact
	 * about the instance and it changes — a committee with no members today has
	 * members next week — so refusing to SAVE over it would make the flow
	 * unauthorable for a reason that has nothing to do with the flow.
	 *
	 * Without a registry nothing is refused. An instance that cannot say which
	 * types exist must not decide that none of them do.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param IL10N                $l10n   For the refusal's wording.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a performer names an unknown type.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	public function refuseUnknownTypes(array $config, IL10N $l10n): void {
		if ($this->principals === null) {
			return;
		}

		foreach ($this->config->performers(config: $config) as $reference) {
			if ($this->principals->has(type: $reference->type) === true) {
				continue;
			}

			throw $this->unknownType(reference: $reference, l10n: $l10n);
		}
	}//end refuseUnknownTypes()

	/**
	 * The refusal for a performer whose type no resolver on this server knows.
	 *
	 * @param PrincipalReference $reference The performer.
	 * @param IL10N              $l10n      For the refusal's wording.
	 *
	 * @return UnexpectedValueException The refusal.
	 */
	private function unknownType(PrincipalReference $reference, IL10N $l10n): UnexpectedValueException {
		return new UnexpectedValueException(
			$l10n->t(
				'This step asks a "%1$s" called "%2$s", and nothing on this server knows what a "%1$s" is. Is the app that provides it installed?',
				[$reference->type, $reference->id]
			)
		);
	}//end unknownType()
}//end class
