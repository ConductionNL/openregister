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

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Survey\SurveyInvitationRequest;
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
	public const DEFAULT_EXPIRES_IN = '30 days';

	/**
	 * The config keys that are required.
	 */
	private const REQUIRED = ['register', 'survey', 'respondent'];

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
			$duration = trim((string)($config[$key] ?? ''));
			if ($duration !== '' && str_contains($duration, '{{') === false && self::after(duration: $duration) === null) {
				throw new UnexpectedValueException($this->l10n->t('"%s" is not a duration this flow can read.', [$duration]));
			}
		}
	}//end validateConfig()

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
		$this->waitOutTheDelay(config: $call->config, context: $call->context, first: $first);

		$out = [];
		foreach ($call->items as $item) {
			$out[] = $this->withOutcome(item: (array)$item, config: $call->config, owner: (string)($call->context['triggeredBy'] ?? ''));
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
	 * @param array<string, mixed> $config  The step config.
	 * @param array<string, mixed> $context The run context.
	 * @param array<string, mixed> $first   The first item's record.
	 *
	 * @return void
	 *
	 * @throws FlowSuspension While the delay runs.
	 */
	private function waitOutTheDelay(array $config, array $context, array $first): void {
		$delay = self::rendered(key: 'delay', config: $config, json: $first);
		if ($delay === '' || self::isResuming(context: $context) === true) {
			return;
		}

		$resumeAt = self::after(duration: $delay);
		if ($resumeAt === null) {
			// A delay that does not read is not a reason to never ask: the
			// config gate refused it already, so this is a template gone wrong.
			return;
		}

		$resume = ($context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if ($resume instanceof FlowNodeResumeState === true) {
			$resume->set(key: 'waitingUntil', value: $resumeAt->format('c'));
		}

		throw new FlowSuspension(resumeAt: $resumeAt, reason: sprintf('inviting to the survey at %s', $resumeAt->format('c')));
	}//end waitOutTheDelay()

	/**
	 * One item with its invitation outcome.
	 *
	 * @param array<string, mixed> $item   The item.
	 * @param array<string, mixed> $config The step config.
	 * @param string               $owner  The run's owner.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function withOutcome(array $item, array $config, string $owner): array {
		$wrapped = is_array($item[FlowItems::JSON] ?? null);
		$json = self::record(item: $item);

		$json[self::OUTPUT_KEY] = $this->invite(json: $json, config: $config, owner: $owner);
		if ($wrapped === true) {
			$item[FlowItems::JSON] = $json;
			return $item;
		}

		return $json;
	}//end withOutcome()

	/**
	 * Send one invitation for an item's record.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step config.
	 * @param string               $owner  The run's owner.
	 *
	 * @return array<string, mixed> The outcome: id, state, blocked, reason and url, or error.
	 */
	private function invite(array $json, array $config, string $owner): array {
		$request = self::invitationRequest(json: $json, config: $config, owner: $owner);
		try {
			$sent = $this->invitations->invite(request: $request);
		} catch (InvalidArgumentException $refused) {
			return ['error' => $refused->getMessage()];
		}

		return $this->outcome(sent: $sent);
	}//end invite()

	/**
	 * The invitation request for one item's record, its config values rendered against it.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step config.
	 * @param string               $owner  The run's owner, who mints the link.
	 *
	 * @return SurveyInvitationRequest The request.
	 */
	private static function invitationRequest(array $json, array $config, string $owner): SurveyInvitationRequest {
		$value = static fn (string $key): string => self::rendered(key: $key, config: $config, json: $json);
		return new SurveyInvitationRequest(
			register: $value('register'),
			survey: $value('survey'),
			subjectObject: self::subjectOf(rendered: $value('subject'), json: $json),
			respondent: $value('respondent'),
			expiresAt: self::expiresAt(rendered: $value('expiresIn')),
			minter: $owner
		);
	}//end invitationRequest()

	/**
	 * The object the survey asks about: the configured one, else the record's own id.
	 *
	 * @param string               $rendered The rendered `subject` config value.
	 * @param array<string, mixed> $json     The item's record.
	 *
	 * @return string The object id, or empty.
	 */
	private static function subjectOf(string $rendered, array $json): string {
		if ($rendered !== '') {
			return $rendered;
		}

		return (string)($json['id'] ?? $json['uuid'] ?? ($json['@self']['id'] ?? ''));
	}//end subjectOf()

	/**
	 * When the invitation stops being answerable, as ISO 8601; empty when the duration does not read.
	 *
	 * @param string $rendered The rendered `expiresIn` config value; the default when empty.
	 *
	 * @return string The moment, or empty.
	 */
	private static function expiresAt(string $rendered): string {
		if ($rendered === '') {
			$rendered = self::DEFAULT_EXPIRES_IN;
		}

		return (self::after(duration: $rendered)?->format('c') ?? '');
	}//end expiresAt()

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
	 * One config value rendered against a record, trimmed.
	 *
	 * @param string               $key    The config key.
	 * @param array<string, mixed> $config The step config.
	 * @param array<string, mixed> $json   The record.
	 *
	 * @return string The value.
	 */
	private static function rendered(string $key, array $config, array $json): string {
		return trim((string)FlowValueTemplate::render(value: (string)($config[$key] ?? ''), json: $json));
	}//end rendered()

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

	/**
	 * The moment a duration after now, or null when it does not read.
	 *
	 * @param string $duration A duration like "3 days"; a bare number is seconds.
	 *
	 * @return DateTime|null The moment.
	 */
	private static function after(string $duration): ?DateTime {
		$duration = trim($duration);
		if (ctype_digit($duration) === true) {
			return (new DateTime())->setTimestamp(time() + (int)$duration);
		}

		$timestamp = strtotime('+'.ltrim($duration, '+'));
		if ($timestamp === false || $timestamp <= time()) {
			return null;
		}

		return (new DateTime())->setTimestamp($timestamp);
	}//end after()
}//end class
