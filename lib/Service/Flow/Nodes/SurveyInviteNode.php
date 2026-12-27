<?php

/**
 * The "Invite to a survey" flow step: one invitation per item, after an optional delay.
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
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Survey\SurveyInvitations;
use OCP\IL10N;
use OCP\IURLGenerator;
use UnexpectedValueException;

/**
 * Fires a survey invitation from a flow, which is how the rules engine fires one on an event.
 *
 * No scheduler of its own: a delay suspends the run exactly as the Wait step
 * does, and the engine resumes it. On resume (or without a delay) every item
 * gets one invitation, sent or recorded blocked by the fatigue limit, and the
 * outcome is put on the item under `surveyInvitation` (with the answering `url`
 * for a sent one), so a following "Send email" step can mail the link.
 *
 * The invitation link is minted for the run's owner (`context.triggeredBy`); a
 * run without one mints nothing, and the item says why.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */
class SurveyInviteNode extends LogicNodeBase implements SurveyInviteNodeInterface, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy {

	/**
	 * The step's type id.
	 */
	public const TYPE = 'openregister.survey-invite';

	/**
	 * The item key the outcome is put under.
	 */
	public const OUTPUT_KEY = 'surveyInvitation';

	/**
	 * How long an invitation can be answered when the step does not say.
	 */
	public const DEFAULT_EXPIRES_IN = SurveyInviteRequest::DEFAULT_EXPIRES_IN;

	/**
	 * The config keys that are required.
	 */
	private const REQUIRED = ['register', 'survey', 'respondent'];

	/**
	 * Reads the step's config against a record and builds the invitation request.
	 *
	 * @var SurveyInviteRequest
	 */
	private readonly SurveyInviteRequest $requests;

	/**
	 * Constructor.
	 *
	 * @param IL10N             $l10n        Translates the step's labels.
	 * @param IURLGenerator     $urls        Builds the icon and the answering url.
	 * @param SurveyInvitations $invitations Sends one invitation.
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urls,
		private readonly SurveyInvitations $invitations,
	) {
		parent::__construct(l10n: $l10n, urls: $urls);
		$this->requests = new SurveyInviteRequest();
	}//end __construct()

	/**
	 * The step's type id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The step's name in the palette.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Invite to a survey');
	}//end getDisplayName()

	/**
	 * What the step does.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Invite someone to answer a survey about the object, optionally after a delay. '
			.'A person asked too often is recorded as blocked instead.'
		);
	}//end getDescription()

	/**
	 * The step's icon.
	 *
	 * @return string The icon url.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/mail.svg');
	}//end getIcon()

	/**
	 * The config keys the step reads.
	 *
	 * @return array<int, string> The keys.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function configKeys(): array {
		return ['register', 'survey', 'respondent', 'subject', 'expiresIn', 'delay'];
	}//end configKeys()

	/**
	 * The step's settings form.
	 *
	 * @return array<int, array<string, string>> The fields.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function configForm(): array {
		$texts = [
			'register'   => [$this->l10n->t('Survey register'), $this->l10n->t('The register the survey lives in, by id or slug.')],
			'survey'     => [$this->l10n->t('Survey'), $this->l10n->t('The uuid of the survey to invite to.')],
			'respondent' => [$this->l10n->t('Respondent'), $this->l10n->t('The address to invite, like "{{ email }}".')],
			'subject'    => [$this->l10n->t('About'), $this->l10n->t('The object the survey asks about; the item\'s own object when empty.')],
			'expiresIn'  => [$this->l10n->t('Answerable for'), $this->l10n->t('A duration like "30 days"; 30 days when empty.')],
			'delay'      => [$this->l10n->t('Send after'), $this->l10n->t('A duration like "3 days" to wait before inviting; at once when empty.')],
		];

		$fields = [];
		foreach ($texts as $key => [$label, $help]) {
			$fields[] = ['key' => $key, 'label' => $label, 'type' => 'text', 'help' => $help];
		}

		return $fields;
	}//end configForm()

	/**
	 * Refuse a step without a register, survey or respondent, or with a duration that does not read.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the config cannot work.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		foreach (self::REQUIRED as $key) {
			if (trim((string)($config[$key] ?? '')) === '') {
				throw new UnexpectedValueException($this->l10n->t('A survey invitation needs a "%s".', [$key]));
			}
		}

		foreach (['expiresIn', 'delay'] as $key) {
			$this->refuseUnreadableDuration(duration: trim((string)($config[$key] ?? '')));
		}
	}//end validateConfig()

	/**
	 * Refuse a literal duration this flow cannot read; an empty one or a template is left for the run.
	 *
	 * @param string $duration The trimmed duration as configured.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the duration is set, not a template, and unreadable.
	 */
	private function refuseUnreadableDuration(string $duration): void {
		if ($duration !== '' && str_contains($duration, '{{') === false && $this->requests->after(duration: $duration) === null) {
			throw new UnexpectedValueException($this->l10n->t('"%s" is not a duration this flow can read.', [$duration]));
		}
	}//end refuseUnreadableDuration()

	/**
	 * Wait out the delay, then send one invitation per item and put the outcome on the item.
	 *
	 * @param FlowNodeCall $call The items, config and run context.
	 *
	 * @return array<int, array<string, mixed>> The items, each with its outcome.
	 *
	 * @throws FlowSuspension While the delay runs.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function execute(FlowNodeCall $call): array {
		if ($call->items === []) {
			return [];
		}

		$first = self::record(item: (array)$call->items[array_key_first($call->items)]);
		$this->waitOutTheDelay(call: $call, first: $first);

		$out = [];
		foreach ($call->items as $item) {
			$out[] = $this->withOutcome(item: (array)$item, call: $call);
		}

		return $out;
	}//end execute()

	/**
	 * The step's BPMN kind.
	 *
	 * @return string A send task.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SEND_TASK;
	}//end getKind()

	/**
	 * The palette category.
	 *
	 * @return string Messaging.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_MESSAGING;
	}//end getCategory()

	/**
	 * Suspend the run until the delay is over, unless this call is the resume.
	 *
	 * A templated delay (`{{closureSurvey.delay}}`) is read from the first
	 * item's record: the run waits once, for all its items.
	 *
	 * @param FlowNodeCall         $call  The step config and the run context.
	 * @param array<string, mixed> $first The first item's record.
	 *
	 * @return void
	 *
	 * @throws FlowSuspension While the delay runs.
	 */
	private function waitOutTheDelay(FlowNodeCall $call, array $first): void {
		$delay = $this->requests->rendered(template: ($call->config['delay'] ?? ''), json: $first);
		if ($delay === '' || self::isResuming(context: $call->context) === true) {
			return;
		}

		$resumeAt = $this->requests->after(duration: $delay);
		if ($resumeAt === null) {
			// A delay that does not read is not a reason to never ask: the
			// config gate refused it already, so this is a template gone wrong.
			return;
		}

		$resume = ($call->context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if ($resume instanceof FlowNodeResumeState === true) {
			$resume->set(key: 'waitingUntil', value: $resumeAt->format('c'));
		}

		throw new FlowSuspension(resumeAt: $resumeAt, reason: sprintf('inviting to the survey at %s', $resumeAt->format('c')));
	}//end waitOutTheDelay()

	/**
	 * One item with its invitation outcome.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param FlowNodeCall         $call The step config and the run context, whose `triggeredBy` owns the run.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function withOutcome(array $item, FlowNodeCall $call): array {
		$wrapped = is_array($item[FlowItems::JSON] ?? null);
		$json = self::record(item: $item);

		$json[self::OUTPUT_KEY] = $this->invite(json: $json, call: $call);
		if ($wrapped === true) {
			$item[FlowItems::JSON] = $json;
			return $item;
		}

		return $json;
	}//end withOutcome()

	/**
	 * Send one invitation for an item's record.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param FlowNodeCall         $call The step config and the run context.
	 *
	 * @return array<string, mixed> The outcome: id, state, blocked, reason and url, or error.
	 */
	private function invite(array $json, FlowNodeCall $call): array {
		$request = $this->requests->forRecord(json: $json, call: $call);
		try {
			$sent = $this->invitations->invite(request: $request);
		} catch (InvalidArgumentException $refused) {
			return ['error' => $refused->getMessage()];
		}

		return $this->outcome(sent: $sent);
	}//end invite()

	/**
	 * The outcome put on the item for one sent or blocked invitation.
	 *
	 * @param array<string, mixed> $sent What SurveyInvitations::invite answered.
	 *
	 * @return array<string, mixed> The outcome: id, state, blocked, reason and, when answerable, url.
	 */
	private function outcome(array $sent): array {
		$outcome = [
			'id' => (string)($sent['invitation']['id'] ?? ''),
			'state' => (string)($sent['invitation']['state'] ?? ''),
			'blocked' => $sent['blocked'],
			'reason' => $sent['reason'],
		];
		if ($sent['anchor'] !== null && $sent['anchor'] !== '') {
			$outcome['url'] = $this->urls->linkToRouteAbsolute('openregister.surveyAnswer.show', ['anchor' => $sent['anchor']]);
		}

		return $outcome;
	}//end outcome()

	/**
	 * An item's record, whether the item is wrapped or bare.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return array<string, mixed> The record.
	 */
	private static function record(array $item): array {
		if (is_array($item[FlowItems::JSON] ?? null) === true) {
			return $item[FlowItems::JSON];
		}

		return $item;
	}//end record()

	/**
	 * Whether this call resumes a suspended run.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return bool True on the resume.
	 */
	private static function isResuming(array $context): bool {
		$resume = ($context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if ($resume instanceof FlowNodeResumeState === true) {
			return $resume->isResuming();
		}

		return (($context['resuming'] ?? false) === true);
	}//end isResuming()
}//end class
