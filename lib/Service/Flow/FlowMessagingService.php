<?php

/**
 * The bridge from a flow's send nodes onto the notification subsystem.
 *
 * A flow gains "tell a person"; it does not gain a second messaging stack.
 * This service is an orchestration-time INVOKER of the ADR-031 subsystem's
 * call-shared units — the channel senders, the recipient resolver, the
 * dialect's placeholder evaluator, the RateLimiter, the per-channel kill
 * switches. It carries no mailer, no Talk client, no recipient resolver and
 * no template syntax of its own; everything that must not fork lives in
 * `lib/Service/Notification/` and is invoked from here.
 *
 * Guards apply in order, each independently sufficient to stop a send:
 * subsystem kill switches, then the recipient's own channel preference, then
 * the post-expansion recipient bound, then the shared rate-limit budget.
 * There is deliberately NO flow-messaging kill switch: stopping a sending
 * flow is the per-flow `enabled` flag or the instance flow kill switch, both
 * of which halt the run before this service is reached.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\FlowEmailSentEvent;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\InAppNotice;
use OCA\OpenRegister\Notifications\Service\Notification\NoticeContent;
use OCA\OpenRegister\Notifications\Service\Notification\NoticeRule;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;
use OCA\OpenRegister\Notifications\Service\Notification\PushRideAlong;
use OCA\OpenRegister\Notifications\Service\Notification\TalkMessage;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSendException;
use LogicException;
use RuntimeException;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutQuestion;
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;

/**
 * Sends on behalf of a flow run, through the notification subsystem.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The service exists to wire the
 * subsystem's units together for the flow caller; each dependency IS one of the
 * shared units the spec obliges it to reuse rather than duplicate.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One guard chain in the spec's
 * order plus per-channel delivery; PHPMD sums every guard's branches into the
 * class total, and splitting the chain would hide the order it exists to state.
 */
class FlowMessagingService {

	/**
	 * The preference scope flow sends resolve under. Flow sends have no
	 * schema, so their preference overrides live under this pseudo-slug and
	 * the `send` key — one lever per user, honoured through the SAME
	 * override store and resolver the declarative subsystem uses.
	 */
	public const PREFERENCE_SLUG = 'flow';

	public const PREFERENCE_KEY = 'send';

	/**
	 * App-config key for the per-step recipient bound, and its default.
	 * Modest on purpose: a recipient template that expands to the whole
	 * instance is a configuration error to surface, not a broadcast to
	 * perform. Raisable per instance via app config.
	 */
	public const CONFIG_RECIPIENT_BOUND = 'flow_messaging_recipient_bound';

	public const DEFAULT_RECIPIENT_BOUND = 25;

	/**
	 * How many entries each outcome list in the report keeps. The run log's
	 * existing sampling rule, applied to recipients.
	 */
	public const REPORT_SAMPLE = FlowEngine::LOG_ITEM_SAMPLE;

	/**
	 * The send-email step's `externalRecipients` modes. `none` is the default
	 * and refuses every address; `object` sends only to addresses the item
	 * itself holds; `any` sends to every valid address.
	 */
	public const EXTERNAL_NONE = 'none';

	public const EXTERNAL_OBJECT = 'object';

	public const EXTERNAL_ANY = 'any';

	public const EXTERNAL_RECIPIENT_MODES = [self::EXTERNAL_NONE, self::EXTERNAL_OBJECT, self::EXTERNAL_ANY];

	/**
	 * Why an address was refused, as written into `refusedRecipients`.
	 */
	public const REFUSED_EXTERNAL_OFF = 'external-recipients-off';

	public const REFUSED_NOT_ON_ITEM = 'not-on-item';

	public const REFUSED_INVALID_ADDRESS = 'invalid-address';

	/**
	 * Where an address integriq refused lands: no answer (fail closed), else opted out.
	 */
	public const BUCKET_OPTED_OUT = 'optedOut';

	public const BUCKET_AUTHORITY_UNAVAILABLE = 'authorityUnavailable';

	private const REFUSAL_BUCKETS = [MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE => self::BUCKET_AUTHORITY_UNAVAILABLE];

	/**
	 * The address rules: what counts as an address, which may be mailed.
	 *
	 * @var FlowRecipientAddresses
	 */
	private readonly FlowRecipientAddresses $addresses;

	/**
	 * Announces each sent email as a FlowEmailSentEvent.
	 *
	 * @var FlowEmailAnnouncer
	 */
	private readonly FlowEmailAnnouncer $announcer;

	/**
	 * Asks integriq whether an external address may be mailed.
	 *
	 * @var MailOptOutInterface
	 */
	private readonly MailOptOutInterface $optOut;

	/**
	 * Constructor. Every dependency is one of the subsystem's call-shared
	 * units — the same objects the declarative dispatcher invokes.
	 *
	 * @param FlowMessagingChannels $channels The messaging port: kill switches, in-app, email and Talk senders, templating.
	 * @param FlowMessagingRecipients $recipients The audience port (recipients, preferences, rate limit) and user lookup.
	 * @param FlowMessagingPlatform $platform The app config, logger and event dispatcher.
	 * @param FlowMessagingOverrides $overrides The ambient step frame and the opt-out seam; null fields build the defaults.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	public function __construct(
		private readonly FlowMessagingChannels $channels,
		private readonly FlowMessagingRecipients $recipients,
		private readonly FlowMessagingPlatform $platform,
		FlowMessagingOverrides $overrides,
	) {
		$events          = $platform->eventDispatcher;
		$logger          = $platform->logger;
		$this->addresses = new FlowRecipientAddresses(recipientResolver: $recipients->audience);
		$this->announcer = new FlowEmailAnnouncer(eventDispatcher: $events, logger: $logger, runContext: $overrides->runContext);
		// The container always resolves the bound MailOptOutInterface; a hand-built
		// service without one could not ask integriq, so it is refused rather than guessed.
		$this->optOut    = ($overrides->optOut ?? throw new LogicException('FlowMessagingService needs an opt-out authority.'));

	}//end __construct()

	/**
	 * Send an in-app Nextcloud notification (web-push riding along) per item.
	 *
	 * @param MessageSend $request The step configuration, items, run context and step id.
	 *
	 * @return array The outcome report also written to the run log.
	 *
	 * @throws RuntimeException When there is no resolvable acting user, the
	 *                          recipient bound is exceeded, or a send failed.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function notify(MessageSend $request): array {
		$send = new FlowSend(channel: 'nc-notification', config: $request->config, items: $request->items, context: $request->context);
		$send->stepName = $request->stepName;
		return $this->sendPerRecipient(send: $send);
	}//end notify()

	/**
	 * The messages a step would send, composed and not sent (flow dry-run).
	 *
	 * Per item: the recipients the step resolves, and the subject and body its
	 * templates give. For `talk` the recipient is the conversation and there is
	 * no subject. Reads only: no rate budget is spent, nothing is delivered and
	 * no report is written. Only the scalar entries of the run context reach the templates.
	 *
	 * @param string      $channel `email`, `notification` or `talk`.
	 * @param MessageSend $step    The step configuration, items and run context (no step name).
	 *
	 * @return array<int, array{channel: string, to: array<int, string>, subject: string, body: string}>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-can-say-what-it-would-do
	 */
	public function preview(string $channel, MessageSend $step): array {
		$preview = new FlowMessagePreview(addresses: $this->addresses, templating: $this->channels->messages);
		$scalar  = new MessageSend(config: $step->config, items: $step->items, context: $this->scalarContext(context: $step->context));

		return $preview->messages(channel: $channel, step: $scalar);
	}//end preview()

	/**
	 * Send an email per recipient per item.
	 *
	 * @param MessageSend $request The step configuration, items, run context and step id.
	 *
	 * @return array The outcome report also written to the run log.
	 *
	 * @throws RuntimeException When there is no resolvable acting user, the
	 *                          recipient bound is exceeded, or a send failed.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function email(MessageSend $request): array {
		$send = new FlowSend(channel: 'email', config: $request->config, items: $request->items, context: $request->context);
		$send->stepName = $request->stepName;
		$send->titleKey = 'subject';
		$send->bodyKey = 'body';
		return $this->sendPerRecipient(send: $send);
	}//end email()

	/**
	 * Post a Talk chat message as the run's acting user, per item.
	 *
	 * The conversation is a token or an item-field template. The acting user
	 * MUST be a participant; "not a participant" is a step failure with that
	 * reason, never an auto-join.
	 *
	 * @param MessageSend $request The step configuration, items, run context and step id.
	 *
	 * @return array The outcome report also written to the run log.
	 *
	 * @throws RuntimeException When there is no resolvable acting user or a post failed.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function talk(MessageSend $request): array {
		$send = new FlowSend(channel: 'talk', config: $request->config, items: $request->items, context: $request->context);
		$send->stepName = $request->stepName;
		$send->actor = $this->resolveActingUser(context: $request->context);
		foreach ($request->items as $item) {
			$this->postTalkItem(send: $send, json: (array)($item[FlowItems::JSON] ?? []));
		}

		$report = $this->reportSend(send: $send);
		if ($send->failures !== []) {
			throw new RuntimeException(
				sprintf('%d of %d Talk posts failed: %s', count($send->failures), count($request->items), implode(' | ', array_slice($send->failures, 0, 3)))
			);
		}

		return $report;
	}//end talk()

	/**
	 * Post one item's Talk message, recording its outcome.
	 *
	 * The conversation is not a person: its rate bucket uses the broadcast
	 * pseudo-recipient convention, outside the shared per-recipient budget.
	 *
	 * @param FlowSend $send The Talk send.
	 * @param array    $json The item's json.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function postTalkItem(FlowSend $send, array $json): void {
		$talkMessage = $this->talkMessageFor(send: $send, json: $json);
		$token = $talkMessage->token;
		if ($token === '') {
			$send->failures[] = 'No Talk conversation resolved for an item; nothing was posted for it.';
			$send->add(bucket: 'failed', recipient: $token);
			return;
		}

		if ($this->recipients->audience->tryConsume(ruleId: $send->stepName, recipient: '__talk__:' . $token) === false) {
			$send->add(bucket: 'rateLimited', recipient: $token);
			return;
		}

		$send->add(bucket: $this->postTalk(send: $send, talkMessage: $talkMessage), recipient: $token);
	}//end postTalkItem()

	/**
	 * An item's Talk message: its conversation and the step's rendered message.
	 *
	 * @param FlowSend $send The Talk send.
	 * @param array    $json The item's json.
	 *
	 * @return TalkMessage The message; its token is empty when no conversation resolved.
	 */
	private function talkMessageFor(FlowSend $send, array $json): TalkMessage {
		return new TalkMessage(
			token: $this->conversationToken(send: $send, json: $json),
			message: $this->channels->messages->render(
				template: (string)($send->config['message'] ?? ''),
				values: $this->itemValues(send: $send, json: $json)
			)
		);
	}//end talkMessageFor()

	/**
	 * Post one Talk message as the acting user; a refused post is recorded as a failure.
	 *
	 * @param FlowSend    $send        The Talk send.
	 * @param TalkMessage $talkMessage The conversation and the rendered message.
	 *
	 * @return string The outcome bucket: delivered, skippedByKillSwitch or failed.
	 */
	private function postTalk(FlowSend $send, TalkMessage $talkMessage): string {
		try {
			$outcome = $this->channels->messages->postAsUser(talkMessage: $talkMessage, actorUid: $send->actor);
		} catch (TalkSendException $e) {
			$send->failures[] = $e->getMessage();
			return 'failed';
		}

		if ($outcome === MessageChannelsInterface::OUTCOME_KILL_SWITCH) {
			return 'skippedByKillSwitch';
		}

		return 'delivered';
	}//end postTalk()

	/**
	 * The shared per-recipient pipeline for nc-notification and email.
	 *
	 * Order of guards, each sufficient alone: channel kill switch, the
	 * recipient's preference, the post-expansion recipient bound, the
	 * external-address opt-out, the shared rate-limit budget — then the send,
	 * through the subsystem's own sender. Nothing is sent until every
	 * step-wide guard has passed.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return array The outcome report.
	 *
	 * @throws RuntimeException Missing actor, exceeded bound, or failed sends.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function sendPerRecipient(FlowSend $send): array {
		$send->actor = $this->resolveActingUser(context: $send->context);
		$this->resolveSendRecipients(send: $send);

		// KILL SWITCH, first and channel-wide: a silenced channel is a skip
		// recorded per recipient, never a failure and never a silent no-op.
		if ($this->channels->messages->isChannelEnabled(channel: $send->channel) === false) {
			$send->addAll(bucket: 'skippedByKillSwitch');
			return $this->reportSend(send: $send);
		}

		$this->filterByPreference(send: $send);
		$this->assertWithinBound(send: $send);
		$this->askOptOut(send: $send);

		// RATE LIMIT then SEND, per recipient per item. The limiter's buckets
		// are the subsystem's own — a shared budget with declarative sends.
		foreach ($send->perItem as $item) {
			$this->sendItem(send: $send, item: $item);
		}

		return $this->reportOrFail(send: $send);
	}//end sendPerRecipient()

	/**
	 * Write the send's report, then fail the step when any send failed.
	 *
	 * @param FlowSend $send The send, every item sent.
	 *
	 * @return array The outcome report.
	 *
	 * @throws RuntimeException Naming the first failures.
	 */
	private function reportOrFail(FlowSend $send): array {
		$report = $this->reportSend(send: $send);
		if ($send->failures !== []) {
			throw new RuntimeException(
				sprintf('%d %s send(s) failed: %s', count($send->failures), $send->channel, implode(' | ', array_slice($send->failures, 0, 3)))
			);
		}

		return $report;
	}//end reportOrFail()

	/**
	 * Resolve every item's recipients, post-expansion, before anything sends.
	 *
	 * An email step also accepts addresses, screened by the step's external
	 * recipient mode; every other channel reads an address as an unknown
	 * recipient, as it always did. The outcome buckets of an email step also
	 * hold the opt-out refusals.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function resolveSendRecipients(FlowSend $send): void {
		$this->resolveItems(send: $send);
		$this->logUnknownRecipients(send: $send);
		if ($send->acceptsAddresses() === true) {
			$send->outcomes[self::BUCKET_OPTED_OUT] = [];
			$send->outcomes[self::BUCKET_AUTHORITY_UNAVAILABLE] = [];
		}
	}//end resolveSendRecipients()

	/**
	 * Resolve and screen each item's recipients into the send's per-item list.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function resolveItems(FlowSend $send): void {
		$mode = $this->addresses->externalRecipientMode(config: $send->config);
		foreach ($send->items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$resolved = $this->addresses->resolveAll(
				recipients: ($send->config['recipients'] ?? []),
				lookup: new RecipientLookup(json: $json, acceptAddresses: $send->acceptsAddresses())
			);
			$screened = $this->addresses->screenAddresses(
				addresses: $resolved['addresses'],
				policy: $this->addresses->policyFor(json: $json, mode: $mode)
			);
			$send->perItem[$index] = new FlowSendItem(json: $json, uids: $resolved['uids'], addresses: $screened['allowed']);
			$send->note(resolved: $resolved, screened: $screened);
		}
	}//end resolveItems()

	/**
	 * Log the recipient entries that resolved to no user or group.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function logUnknownRecipients(FlowSend $send): void {
		if ($send->unknown === []) {
			return;
		}

		$this->platform->logger->info(
			sprintf(
				'[FlowMessagingService] %d recipient entries did not resolve to a user or group: %s',
				count($send->unknown),
				implode(', ', array_slice(array_keys($send->unknown), 0, self::REPORT_SAMPLE))
			)
		);
	}//end logUnknownRecipients()

	/**
	 * Keep the users whose own preference allows the channel; record the rest as skipped.
	 *
	 * A user who turned the channel off stays not-messaged on it, flow or no
	 * flow. Applied before the bound, so a preference-skipped user still
	 * counts toward the total the bound judges. An external address has no
	 * preferences: the step's `externalRecipients` allowlist is its gate.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function filterByPreference(FlowSend $send): void {
		foreach (array_keys($send->distinct) as $uid) {
			if ($this->preferenceAllows(uid: (string)$uid, channel: $send->channel) === false) {
				$send->add(bucket: 'skippedByPreference', recipient: (string)$uid);
				continue;
			}

			$send->sendable[(string)$uid] = true;
		}
	}//end filterByPreference()

	/**
	 * Refuse the step when its resolved recipients exceed the bound; nothing has been sent yet.
	 *
	 * The bound judges the resolved people, not the config entries. The
	 * refusal is a step failure naming the count and the bound, routed
	 * through the step's `onError` policy, with the report written first.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the recipients exceed the bound.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function assertWithinBound(FlowSend $send): void {
		$bound = $this->recipientBound();
		if ($send->recipientCount() <= $bound) {
			return;
		}

		$this->reportSend(send: $send);
		throw new RuntimeException(
			sprintf(
				'The recipient list resolved to %d recipients, above the bound of %d; nothing was sent. Narrow the recipients, or raise "%s" in app config.',
				$send->recipientCount(),
				$bound,
				self::CONFIG_RECIPIENT_BOUND
			)
		);
	}//end assertWithinBound()

	/**
	 * Ask the opt-out authority about every external address, once for the whole step.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	private function askOptOut(FlowSend $send): void {
		$runId = (string)($this->scalarContext(context: $send->context)[FlowRunContextInterface::CONTEXT_RUN] ?? '');
		$send->decisions = $this->optOut->askQuestion(
			question: new OptOutQuestion(
				channel: 'email',
				category: (string)($this->scalarContext(context: $send->config)['messageCategory'] ?? ''),
				addresses: array_map('strval', array_keys($send->distinctAddresses)),
				correlationId: 'openregister-flow:' . $runId . ':' . $send->stepName
			)
		);
	}//end askOptOut()

	/**
	 * Send one item to its users and its allowed addresses, then enqueue its web push.
	 *
	 * Web push rides along with the nc-notification send under the
	 * dispatcher's existing rules: the job re-resolves each recipient to their
	 * stored subscriptions, so a user without one simply gets nothing.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function sendItem(FlowSend $send, FlowSendItem $item): void {
		$values = new PlaceholderValues(data: $item->json, context: $this->scalarContext(context: $send->context));
		$templating = $this->channels->messages;
		$item->title = $templating->render(template: (string)($send->config[$send->titleKey] ?? ''), values: $values);
		$item->body = $templating->render(template: (string)($send->config[$send->bodyKey] ?? ''), values: $values);
		$item->kind = FlowEmailSentEvent::KIND_USER;
		foreach ($item->uids as $uid) {
			$item->recipient = $uid;
			$this->sendToUser(send: $send, item: $item);
		}

		$this->sendToAddresses(send: $send, item: $item);
		$this->enqueuePush(send: $send, item: $item);
	}//end sendItem()

	/**
	 * Enqueue the web push that rides along with an item's delivered nc-notifications.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item, sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function enqueuePush(FlowSend $send, FlowSendItem $item): void {
		if ($send->channel !== 'nc-notification' || $item->delivered === []) {
			return;
		}

		$this->channels->messages->enqueuePush(
			push: new PushRideAlong(
				recipients: $item->delivered,
				object: $item->objectReference(),
				rule: new NoticeRule(name: $send->stepName),
				content: new NoticeContent(subjectKey: '', subject: $item->title, message: $item->body)
			)
		);
	}//end enqueuePush()

	/**
	 * Send an item to one of its users, when their preference allows it and the rate budget has room.
	 *
	 * A dispatched email is announced with a {@see FlowEmailSentEvent}.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item, its recipient the user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function sendToUser(FlowSend $send, FlowSendItem $item): void {
		$uid = $item->recipient;
		if (isset($send->sendable[$uid]) === false || $this->withinBudget(send: $send, recipient: $uid) === false) {
			return;
		}

		$outcome = $this->deliver(send: $send, item: $item);
		if ($outcome === 'dispatched') {
			$send->add(bucket: 'delivered', recipient: $uid);
			$item->delivered[] = $uid;
			$this->announceEmail(send: $send, item: $item);
			return;
		}

		$send->undelivered(recipient: $item->recipient, outcome: $outcome);
	}//end sendToUser()

	/**
	 * Send one item's email to its allowed external addresses.
	 *
	 * The same rate limiter and the same channel sender as a user send; the
	 * address simply skips the user lookup. A refused address is skipped
	 * before the rate limiter: no budget, no event.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	private function sendToAddresses(FlowSend $send, FlowSendItem $item): void {
		$item->kind = FlowEmailSentEvent::KIND_EXTERNAL;
		foreach ($item->addresses as $address => $name) {
			$item->recipient = (string)$address;
			$item->name = $name;
			if ($this->refused(send: $send, address: $item->recipient) === true
				|| $this->withinBudget(send: $send, recipient: $item->recipient) === false
			) {
				continue;
			}

			$this->mailAddress(send: $send, item: $item);
		}
	}//end sendToAddresses()

	/**
	 * Whether the opt-out authority refused an address; a refusal is recorded in its bucket.
	 *
	 * @param FlowSend $send    The send, its decisions asked.
	 * @param string   $address The address.
	 *
	 * @return bool True when the address must not be mailed.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	private function refused(FlowSend $send, string $address): bool {
		$decision = $this->optOut->decisionFor(decisions: $send->decisions, address: $address);
		if ($decision['send'] === true) {
			return false;
		}

		$send->add(bucket: (self::REFUSAL_BUCKETS[$decision['code']] ?? self::BUCKET_OPTED_OUT), recipient: $address);
		return true;
	}//end refused()

	/**
	 * Take one send from the shared rate budget; a recipient over budget is recorded as rate-limited.
	 *
	 * @param FlowSend $send      The send.
	 * @param string   $recipient The user or address.
	 *
	 * @return bool True when the budget had room.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function withinBudget(FlowSend $send, string $recipient): bool {
		if ($this->recipients->audience->tryConsume(ruleId: $send->stepName, recipient: $recipient) === true) {
			return true;
		}

		$send->add(bucket: 'rateLimited', recipient: $recipient);
		return false;
	}//end withinBudget()

	/**
	 * Mail one external address and record the outcome; a dispatched email is announced.
	 *
	 * The announced body leaves out the link line, a personal token.
	 *
	 * The unsubscribe link is the one the opt-out authority gave for the
	 * address in this send's decisions, if any.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item, its recipient the address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 * @spec openspec/specs/integration-email/spec.md
	 */
	private function mailAddress(FlowSend $send, FlowSendItem $item): void {
		$outcome = $this->channels->messages->sendMailTo(
			addressee: new MailAddressee(address: $item->recipient, displayName: $item->name),
			content: $this->mailContent(send: $send, item: $item)
		);
		if ($outcome === MessageChannelsInterface::OUTCOME_DISPATCHED) {
			$send->add(bucket: 'delivered', recipient: $item->recipient);
			$this->announceEmail(send: $send, item: $item);
			return;
		}

		$send->undelivered(recipient: $item->recipient, outcome: $outcome);
	}//end mailAddress()

	/**
	 * The mail to an external address, with the unsubscribe link the opt-out authority gave for it.
	 *
	 * @param FlowSend     $send The send, its decisions asked.
	 * @param FlowSendItem $item The item, its recipient the address.
	 *
	 * @return MailContent The subject, the body with its link line, and the object binding.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	private function mailContent(FlowSend $send, FlowSendItem $item): MailContent {
		$unsubscribe = $this->optOut->decisionFor(decisions: $send->decisions, address: $item->recipient)['unsubscribe'];
		return new MailContent(
			subject: $item->title,
			body: $this->optOut->withLink(body: $item->body, unsubscribe: $unsubscribe),
			unsubscribe: $unsubscribe,
			object: \OCA\OpenRegister\Kernel\Contracts\MailObjectBinding::fromObjectJson(json: $item->json, linkedBy: $send->actor)
		);
	}//end mailContent()

	/**
	 * Announce a dispatched email with a {@see FlowEmailSentEvent}; other channels announce nothing.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item, its recipient the one mailed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function announceEmail(FlowSend $send, FlowSendItem $item): void {
		if ($send->channel !== 'email') {
			return;
		}

		$this->announcer->announce(send: $send, item: $item);
	}//end announceEmail()

	/**
	 * Deliver an item to its current user over the send's channel, via the subsystem's own sender.
	 *
	 * @param FlowSend     $send The send.
	 * @param FlowSendItem $item The item, its recipient the user.
	 *
	 * @return string The sender's outcome.
	 */
	private function deliver(FlowSend $send, FlowSendItem $item): string {
		if ($send->channel === 'email') {
			return $this->channels->messages->send(uid: $item->recipient, subject: $item->title, body: $item->body);
		}

		// Web-push rides along (enqueued after this item's sends), so the
		// foreground popup is suppressed for the tag exactly as the
		// declarative dispatcher suppresses it.
		return $this->channels->messages->notify(
			notice: new InAppNotice(
				uid: $item->recipient,
				object: $item->objectReference(),
				rule: new NoticeRule(name: $send->stepName, webPushActive: true),
				content: new NoticeContent(subjectKey: 'flow_message', subject: $item->title, message: $item->body)
			)
		);
	}//end deliver()

	/**
	 * The acting user the run executes as — never a system identity.
	 *
	 * A run without a resolvable acting user FAILS the step rather than
	 * sending anonymously: the fallback would be an anonymous messenger
	 * created by an edge case. The failure names the missing actor.
	 *
	 * @param array $context The run context.
	 *
	 * @return string The acting user's uid.
	 *
	 * @throws RuntimeException When no enabled acting user resolves.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function resolveActingUser(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				'This flow run has no acting identity (runAs); a message must have a sender, so nothing was sent.'
			);
		}

		$uid = trim($uid);
		$this->assertEnabledAccount(uid: $uid);
		return $uid;
	}//end resolveActingUser()

	/**
	 * Refuse an acting identity that is no user account, or a disabled one.
	 *
	 * @param string $uid The acting identity, trimmed.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the identity.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function assertEnabledAccount(string $uid): void {
		$user = $this->recipients->userManager->get($uid);
		if ($user === null) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is not a user account; nothing was sent.', $uid)
			);
		}

		if ($user->isEnabled() === false) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is a disabled account; nothing was sent on their behalf.', $uid)
			);
		}
	}//end assertEnabledAccount()

	/**
	 * Whether the recipient's own preference allows this channel.
	 *
	 * Resolved through the subsystem's preference service under the flow
	 * scope, so an override stored there restricts flow sends the same way a
	 * schema-scoped override restricts declarative ones.
	 *
	 * @param string $uid The recipient.
	 * @param string $channel The channel.
	 *
	 * @return bool True when the send may proceed.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function preferenceAllows(string $uid, string $channel): bool {
		$effective = $this->recipients->audience->preferencesFor(
			resolution: new PreferenceResolution(
				schemaDefault: [
					'enabled' => true,
					'channels' => [$channel],
				],
				userId: $uid,
				topic: new PreferenceTopic(schemaSlug: self::PREFERENCE_SLUG, notificationKey: self::PREFERENCE_KEY)
			)
		);

		return $effective['enabled'] !== false
			&& ($effective['channels'] === null || in_array($channel, $effective['channels'], true) === true);
	}//end preferenceAllows()

	/**
	 * The per-step recipient bound: app-config raisable, never below one.
	 *
	 * @return int The bound.
	 */
	private function recipientBound(): int {
		try {
			$configured = (int)$this->platform->appConfig->getValueInt(
				MessageChannelsInterface::APP_ID,
				self::CONFIG_RECIPIENT_BOUND,
				self::DEFAULT_RECIPIENT_BOUND
			);
		} catch (\Throwable $e) {
			return self::DEFAULT_RECIPIENT_BOUND;
		}

		return max(1, $configured);
	}//end recipientBound()

	/**
	 * The context's scalar values, for template interpolation. The node
	 * context carries handles (the guard, the report); the dialect evaluator
	 * only ever renders scalars, and handing it the full context would put
	 * objects where it expects values.
	 *
	 * @param array $context The run context.
	 *
	 * @return array<string, mixed> The scalar entries only.
	 */
	private function scalarContext(array $context): array {
		return array_filter($context, static fn (mixed $value): bool => is_scalar($value) === true);
	}//end scalarContext()

	/**
	 * The send's bounded report, written onto the run log via the context's report handle.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return array The report.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function reportSend(FlowSend $send): array {
		$report = $send->report(sample: self::REPORT_SAMPLE);
		$handle = ($send->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($handle instanceof FlowStepReport) {
			$handle->put(key: 'messaging', value: $report);
		}

		return $report;
	}//end reportSend()

	/**
	 * The Talk conversation an item posts to: the step's `conversation`, a
	 * literal token or a single-field template.
	 *
	 * @param FlowSend $send The Talk send.
	 * @param array    $json The item's json.
	 *
	 * @return string The resolved token.
	 */
	private function conversationToken(FlowSend $send, array $json): string {
		$value = trim((string)($send->config['conversation'] ?? ''));
		if (str_contains($value, '{{') === false) {
			return $value;
		}

		return trim($this->channels->messages->render(template: $value, values: $this->itemValues(send: $send, json: $json)));
	}//end conversationToken()

	/**
	 * The values a template renders against: an item's json and the run context's scalars.
	 *
	 * @param FlowSend $send The send.
	 * @param array    $json The item's json.
	 *
	 * @return PlaceholderValues The values.
	 */
	private function itemValues(FlowSend $send, array $json): PlaceholderValues {
		return new PlaceholderValues(data: $json, context: $this->scalarContext(context: $send->context));
	}//end itemValues()
}//end class
