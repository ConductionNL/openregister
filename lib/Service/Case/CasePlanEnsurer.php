<?php

/**
 * Convergent bring-over of plan items from another engine.
 *
 * Keyed on (object uuid, item key): creates only the items the object does
 * not hold yet, each with the state it carries, and leaves existing rows
 * untouched. Audit entries are appended only for rows created in this call,
 * and supplied history for those rows is imported flagged `imported` with
 * its original moment, so a re-run appends nothing and a crash mid-case
 * resumes by creating what is missing. Everything is validated before the
 * first write. No realisation is created (the history it came from had
 * none) and no cascade runs (evaluating a half-written plan would act on
 * it); the next event or an explicit evaluate resumes the plan.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * Ensures plan items with recorded states, idempotently.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One verb whose steps are each a small check (states, history, anchor,
 * insert, post-commit arming); the total sums them, no single method is complex.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */
class CasePlanEnsurer {

	/**
	 * The refusals of a call.
	 *
	 * @var CasePlanEnsureChecks
	 */
	private readonly CasePlanEnsureChecks $checks;

	/**
	 * The transactional write.
	 *
	 * @var CasePlanEnsureWriter
	 */
	private readonly CasePlanEnsureWriter $writer;

	/**
	 * The post-commit arming and report.
	 *
	 * @var CasePlanEnsureArming
	 */
	private readonly CasePlanEnsureArming $arming;

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the append-only audit and the transaction.
	 * @param CasePlanDefinition $definitions The one definition validator.
	 * @param CasePlanTransitions $transitions The one lifecycle table.
	 * @param CasePlanItemTimers|null $timers Arms the due and expiry timers of an item ensured as active: no transition
	 *                                        event is dispatched for it, so the listener that arms them never hears of it.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanDefinition $definitions,
		CasePlanTransitions $transitions,
		?CasePlanItemTimers $timers = null,
	) {
		$this->checks = new CasePlanEnsureChecks(transitions: $transitions);
		$this->writer = new CasePlanEnsureWriter(store: $store, definitions: $definitions);
		$this->arming = new CasePlanEnsureArming(timers: $timers);

	}//end __construct()

	/**
	 * Ensure the definition's items exist on the object with their states.
	 *
	 * @param CaseItemsEnsureRequest $request The anchor, the definition (a node MAY carry `state`), the history and the importing identity.
	 *
	 * @return array{created: array<int, string>, existing: array<int, string>, items: array<int, array<string, mixed>>}
	 *
	 * @throws CaseValidationException On the first refused value, before anything is written.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function ensure(CaseItemsEnsureRequest $request): array {
		$normalised = $this->definitions->validate(definition: $request->definition);
		$types      = [];
		$this->checks->states(nodes: $normalised['items'], types: $types);
		$insertion = new CasePlanInsertion(anchor: $request->anchor, settings: $normalised['settings'], actor: $request->actor);
		$history = new CaseEnsuredHistory(history: $request->history, types: $types);
		$held = $this->store->items->findByObject(objectUuid: $request->anchor->objectUuid);
		$existing = $this->checks->existing(rows: $held, anchor: $request->anchor);
		$this->checks->types(types: $types, existing: $existing);
		$run = new CaseEnsureRun(insertion: $insertion, history: $history, existing: $existing);

		$this->writer->write(nodes: $normalised['items'], run: $run);

		return $this->arming->settle(run: $run, rows: $this->store->items->findByObject(objectUuid: $request->anchor->objectUuid));
	}//end ensure()

}//end class
