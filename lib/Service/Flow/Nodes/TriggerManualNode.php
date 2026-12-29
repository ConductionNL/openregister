<?php

/**
 * An entry point: this flow is started by a person, on demand.
 *
 * The on-demand half of {@see TriggerObjectNode} — see that class for why a
 * trigger is a node at all, and why a flow may carry several.
 *
 * It carries no configuration. That is the whole point of it: a flow with no
 * trigger node at all and a flow with a manual trigger are DIFFERENT claims,
 * and only one of them is legible. The first says nothing about intent — it
 * reads as unfinished, and an author cannot tell whether the trigger is missing
 * or deliberate. The second says "a person starts this", on the canvas, where
 * the rest of the flow is.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNextHint;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use UnexpectedValueException;

/**
 * Starts the flow when someone runs it.
 */
class TriggerManualNode extends TriggerNodeBase implements IFlowNode, TriggerManualNodeInterface, IFlowNodeConfigForm {
	use FormFieldsTrait;

	/**
	 * Constructor.
	 *
	 * @param IL10N             $l10n        Translations.
	 * @param IURLGenerator     $urls        Icon paths.
	 * @param IUserManager|null $userManager Checks a `runAs` names an account; absent, only its shape is checked.
	 *
	 * @return void
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urls,
		private readonly ?IUserManager $userManager = null,
	) {
		parent::__construct(l10n: $l10n, urls: $urls);
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.trigger-manual';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('When someone runs it');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Start the flow on demand. Says "a person starts this" out loud, which a flow with no trigger at all cannot.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/play.svg');
	}//end getIcon()

	/**
	 * A manual trigger takes one key: where the person goes afterwards.
	 *
	 * Naming the vocabulary is not the same as saying nothing: the list lets
	 * the preflight report a key written here in another node's dialect, which
	 * would otherwise be stored, ignored, and reported as a healthy step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/archive/2026-12-06-macro-flows-with-next-item/specs/flow-engine/spec.md#requirement-a-manual-trigger-declares-where-the-person-goes-next
	 */
	#[\Override]
	public function configKeys(): array {
		return ['next', 'runAs'];
	}//end configKeys()

	/**
	 * Where the person who ran the flow goes afterwards.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		// A manual trigger takes no subject; its one key says where the person
		// who ran it goes afterwards. Inline options are not part of the field
		// vocabulary, so the three words are named in the help text.
		return [
			$this->field(field: new NodeFormField(key: 'next', label: $this->l10n->t('Afterwards, go to'), type: 'text', help: $this->l10n->t(
				'"stay" keeps the person on the record, "next" opens the next '
					. 'record in their list, "list" returns to the list. Empty means "stay".'
			))),
			$this->field(field: new NodeFormField(key: 'runAs', label: $this->l10n->t('Run as user'), type: 'text', help: $this->l10n->t(
				'Only for a flow a case starts without a person, like a stage task. '
					. 'The account those runs act as. A person who runs the flow always acts as themselves.'
			))) + ['required' => false],
		];
	}//end configForm()

	/**
	 * Refuse a `next` outside the vocabulary.
	 *
	 * Nothing is REQUIRED — a manual trigger with no `next` means `stay`, which
	 * is what running a flow from a record did before this key existed. But a
	 * word outside the vocabulary is refused rather than defaulted: silently
	 * read as `stay`, a typed `nextItem` would author, save and behave like a
	 * setting nobody made, and the author would have no way to see it.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When `next` is not one of the three words.
	 *
	 * @spec openspec/changes/archive/2026-12-06-macro-flows-with-next-item/specs/flow-engine/spec.md#requirement-a-manual-trigger-declares-where-the-person-goes-next
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->validateRunAs(config: $config);

		if (array_key_exists('next', $config) === false || $config['next'] === null || $config['next'] === '') {
			return;
		}

		if (FlowNextHint::read(raw: $config['next']) === null) {
			throw new UnexpectedValueException(
				$this->l10n->t(
					'"next" must be one of "stay", "next" or "list".'
				)
			);
		}
	}//end validateConfig()

	/**
	 * Refuse a `runAs` that names no existing account; an absent one is fine.
	 *
	 * Saving also runs the delegation check every trigger node's `runAs` gets
	 * (FlowTriggerValidator), and the identity is resolved again at every run.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When `runAs` is not a string or names nobody.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	private function validateRunAs(array $config): void {
		$runAs = ($config['runAs'] ?? null);
		if ($runAs === null || $runAs === '') {
			return;
		}

		if (is_string($runAs) === false || trim($runAs) === '') {
			throw new UnexpectedValueException($this->l10n->t('"runAs" must name a user account.'));
		}

		$this->refuseUnknownUser(uid: trim($runAs));
	}//end validateRunAs()

	/**
	 * Refuse a `runAs` that names no existing account, when the user manager is there to ask.
	 *
	 * @param string $uid The trimmed account name.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the account does not exist.
	 */
	private function refuseUnknownUser(string $uid): void {
		if ($this->userManager !== null && $this->userManager->get($uid) === null) {
			throw new UnexpectedValueException(
				$this->l10n->t('"runAs" names "%s", which is not an existing user account.', [$uid])
			);
		}
	}//end refuseUnknownUser()
}//end class
