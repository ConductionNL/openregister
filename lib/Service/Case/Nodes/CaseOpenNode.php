<?php

/**
 * A flow step that opens a case: a BPMN process creating a CMMN case plan.
 *
 * Creates a case plan on the object the step receives, from the definition
 * the step carries, through {@see CasePlanService::createPlan()} as the
 * run's acting identity. An object that already has a plan is reported on
 * the item (`case.opened: false`, `case.reason: exists`), not raised, so a
 * re-run or a second trigger is safe. Any other refusal fails the step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case\Nodes;

use OCA\OpenRegister\Exception\CasePlanExistsException;
use OCA\OpenRegister\Service\Case\CasePlanCreation;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use UnexpectedValueException;

/**
 * The `openregister.case-open` step.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
 */
class CaseOpenNode extends CaseNodeBase implements CaseOpenNodeInterface {

	/**
	 * The step type this node answers to.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.case-open';

	/**
	 * The step type.
	 *
	 * @return string The node id.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette label.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Open a case');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Start a case plan on the object this step receives. If the object already has one, the step says so and carries on.'
		);
	}//end getDescription()

	/**
	 * Top-level configuration keys.
	 *
	 * @return array<int, string> The keys.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function configKeys(): array {
		return ['definition', 'uuid'];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function configForm(): array {
		return [
			[
				'key' => 'definition',
				'label' => $this->l10n->t('Case plan'),
				'type' => 'json',
				'required' => true,
				'help' => $this->l10n->t('The plan to start: settings and items, the same shape the case plan API takes.'),
			],
			$this->objectField(),
		];
	}//end configForm()

	/**
	 * A case-open step needs a plan with items.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it has none.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$definition = ($config['definition'] ?? null);
		if (is_array($definition) === false || is_array(($definition['items'] ?? null)) === false || $definition['items'] === []) {
			throw new UnexpectedValueException($this->l10n->t('An open-a-case step needs a case plan with at least one item.'));
		}
	}//end validateConfig()

	/**
	 * Open the case on each distinct object.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each carrying `case` = {opened, reason}.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		$context = $call->context;
		$definition = ($config['definition'] ?? null);
		$work = fn (CaseStepCall $call): array => $this->open(call: $call, definition: $definition);

		return $this->perTarget(run: new CaseStepRun(items: $items, config: $config, context: $context), work: $work);
	}//end execute()

	/**
	 * Create the plan, or report that one exists.
	 *
	 * @param CaseStepCall $call       The object and the acting identity.
	 * @param array        $definition The plan.
	 *
	 * @return array{opened: bool, reason: string} What happened.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private function open(CaseStepCall $call, array $definition): array {
		$target = $call->target;
		try {
			$this->steps->plans->createPlan(creation: new CasePlanCreation(anchor: $target, definition: $definition, actor: $call->uid));
		} catch (CasePlanExistsException) {
			return ['opened' => false, 'reason' => 'exists'];
		}

		return ['opened' => true, 'reason' => 'opened'];
	}//end open()
}//end class
