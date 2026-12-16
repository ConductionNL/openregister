<?php

/**
 * An entry point: this flow starts on a schedule.
 *
 * The scheduling half of {@see TriggerObjectNode} — see that class for why a
 * trigger is a node at all, and why a flow may carry several.
 *
 * A schedule trigger has no SUBJECT. There is no object that caused it, so a
 * run started here begins with no item to work on and the flow's first real
 * node has to fetch what it needs. That is the difference an author has to see,
 * and it is why the register/schema pair belongs to the object trigger rather
 * than to the flow: on a schedule those two fields have nothing to describe,
 * and offering them invites an author to fill them in and expect a filter.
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

use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCP\IUserManager;

/**
 * Starts the flow on a cron schedule.
 */
class TriggerScheduleNode extends TriggerNodeBase implements TriggerScheduleNodeInterface, IFlowNodeConfigForm {
	/**
	 * The config key naming the timezone the cron is read in.
	 *
	 * Optional. Without it the cron is read in the server's timezone, as before.
	 * Exposed so an app that writes schedule triggers can tell whether this
	 * engine reads the key (`defined(TriggerScheduleNode::class . '::CONFIG_TIMEZONE')`).
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public const CONFIG_TIMEZONE = 'timezone';

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 * @param IUserManager         $userManager  Resolves the declared `runAs` to prove the
	 *                                           account exists before the flow is stored.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function __construct(
		FlowNodePresentation $presentation,
		private readonly IUserManager $userManager,
	) {
		parent::__construct(l10n: $presentation->l10n, urls: $presentation->urls);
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
		return 'openregister.trigger-schedule';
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
		return $this->l10n->t('On a schedule');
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
		return $this->l10n->t('Start the flow on a cron schedule. The run begins with no object — the first node has to fetch what it works on.');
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
		return $this->urls->imagePath('core', 'actions/history.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a schedule trigger.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function configKeys(): array {
		return ['cron', 'runAs', self::CONFIG_TIMEZONE];
	}//end configKeys()

	/**
	 * The cron expression and the account a scheduled run acts as, both required.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->cronField(), $this->runAsField(), $this->timezoneField()];
	}//end configForm()

	/**
	 * The form field holding the cron expression.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function cronField(): array {
		return [
			'key' => 'cron',
			'label' => $this->l10n->t('Schedule (cron)'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'Five fields: minute, hour, day of month, month, day of week, like "0 7 * * 1-5". '
					. 'Only the shape is checked here; when it actually fires is the scheduler\'s question.'
			),
			'required' => true,
		];
	}//end cronField()

	/**
	 * The form field naming the account the scheduled runs act as.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function runAsField(): array {
		return [
			'key' => 'runAs',
			'label' => $this->l10n->t('Run as user'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'The account the scheduled runs act as. Nobody is present when a '
					. 'schedule fires, and the flow\'s author is never used in its place.'
			),
			'required' => true,
		];
	}//end runAsField()

	/**
	 * The form field naming the timezone the cron is read in.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function timezoneField(): array {
		return [
			'key' => self::CONFIG_TIMEZONE,
			'label' => $this->l10n->t('Timezone'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'The timezone the schedule is read in, like "Europe/Amsterdam". '
					. 'Empty reads it in the server\'s timezone.'
			),
			'required' => false,
		];
	}//end timezoneField()

	/**
	 * The expression is required, and must have five fields.
	 *
	 * The shape is checked, not the semantics: a five-field expression that
	 * never matches a real minute is a scheduling question, and this node is
	 * not the scheduler. What it can catch is the expression that is not a cron
	 * expression at all — which otherwise sits in a saved flow that simply
	 * never runs.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cron expression is missing or malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->validateSchedule(config: $config);
		$this->validateActingIdentity(config: $config);
	}//end validateConfig()

	/**
	 * Refuse the config of a schedule trigger on a DISABLED flow.
	 *
	 * The same checks as {@see validateConfig()}, except that an EMPTY `runAs`
	 * is accepted. A published app ships schedule flows that cannot know a user
	 * of the instance they are installed on, so they are imported switched off
	 * and the administrator names the account when switching them on. Enabling
	 * runs {@see validateConfig()} again, so nothing ever fires without an
	 * identity an administrator chose.
	 *
	 * A `runAs` that IS given is still checked: naming an account that does not
	 * exist is a mistake whether or not the flow is on yet.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cron or timezone is malformed, or `runAs` names nobody.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validateConfigWhileDisabled(array $config): void {
		$this->validateSchedule(config: $config);

		if (trim((string)($config['runAs'] ?? '')) === '') {
			return;
		}

		$this->validateActingIdentity(config: $config);
	}//end validateConfigWhileDisabled()

	/**
	 * Refuse a missing or malformed cron expression or timezone.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cron expression is missing or malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function validateSchedule(array $config): void {
		$cron = trim((string)($config['cron'] ?? ''));
		if ($cron === '') {
			throw new InvalidArgumentException(
				'A schedule trigger must carry a "cron" expression — without one nothing ever starts it, '
				. 'which is indistinguishable from a flow with nothing to do.'
			);
		}

		$this->assertFiveFields(cron: $cron);
		$this->assertKnownTimezone(config: $config);
	}//end validateSchedule()

	/**
	 * Refuse a timezone that is not a timezone identifier PHP knows.
	 *
	 * An empty or absent timezone is accepted: the cron is then read in the
	 * server's timezone. A misspelt one is refused here rather than read as UTC
	 * at fire time, where the flow would run hours off with nothing reported.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the timezone is set and unknown.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function assertKnownTimezone(array $config): void {
		$timezone = trim((string)($config[self::CONFIG_TIMEZONE] ?? ''));
		if ($timezone === '') {
			return;
		}

		if (in_array(needle: $timezone, haystack: DateTimeZone::listIdentifiers(), strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A schedule trigger\'s timezone must be a timezone identifier like "Europe/Amsterdam"; "%s" is not one.', $timezone)
			);
		}
	}//end assertKnownTimezone()

	/**
	 * Refuse a cron expression that is not five space-separated fields.
	 *
	 * @param string $cron The trimmed, non-empty expression.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it has any other number of fields.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function assertFiveFields(string $cron): void {
		$fields = preg_split('/\s+/', $cron);
		if (is_array($fields) === false || count($fields) !== 5) {
			$fieldCount = 0;
			if (is_array($fields) === true) {
				$fieldCount = count($fields);
			}

			throw new InvalidArgumentException(
				sprintf('A cron expression has five space-separated fields (minute hour day month weekday); "%s" has %d.', $cron, $fieldCount)
			);
		}
	}//end assertFiveFields()

	/**
	 * A schedule trigger must name the user its runs execute as.
	 *
	 * Every other entry point is handed an identity by its caller — a manual run
	 * has the session user, an object event has the user whose action raised it,
	 * a sub-flow has its parent's. A schedule has nobody by construction, which
	 * is exactly why it is the one trigger that has to say.
	 *
	 * 🔴 Refusing at SAVE is a convenience, not the control. The identity is
	 * re-resolved at every firing, so a user disabled after this passed still
	 * fails the run closed. What saving-time refusal buys is that the author
	 * learns now, in the editor, instead of at 03:00 in cron — where the failure
	 * is someone else's pager and reads as a permissions problem.
	 *
	 * The previous behaviour was to resolve `flow.owner` implicitly at fire time.
	 * That turned authoring a flow into standing consent to unattended execution
	 * as the author, under whatever triggers anyone later added (ADR-099).
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `runAs` is absent or names nobody.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function validateActingIdentity(array $config): void {
		$runAs = trim((string)($config['runAs'] ?? ''));

		if ($runAs === '') {
			throw new InvalidArgumentException(
				'A schedule trigger must carry a "runAs" naming the user its runs act as. '
				. 'Nobody is present when a schedule fires, so there is no session to take an identity from, '
				. 'and the flow\'s owner is not used as a fallback — authoring a flow is not consent to '
				. 'unattended execution as its author.'
			);
		}

		$this->assertAccountExists(runAs: $runAs);
	}//end validateActingIdentity()

	/**
	 * Refuse a `runAs` that names no existing user account.
	 *
	 * @param string $runAs The trimmed, non-empty acting identity.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When no such account exists.
	 */
	private function assertAccountExists(string $runAs): void {
		if ($this->userManager->get($runAs) !== null) {
			return;
		}

		throw new InvalidArgumentException(
			sprintf(
				'The schedule trigger\'s "runAs" names "%s", which is not an existing user account. '
				. 'A run that cannot resolve its acting identity is refused rather than started.',
				$runAs
			)
		);
	}//end assertAccountExists()
}//end class
