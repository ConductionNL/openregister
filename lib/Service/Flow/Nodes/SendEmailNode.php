<?php

/**
 * Sends an email at this point in the process.
 *
 * A thin invoker of the ADR-031 notification subsystem, through
 * FlowMessagingService: the same mail composition/handoff, recipient
 * resolver, templating, rate limiter and kill switches a schema annotation's
 * email channel uses. No second mailer exists on the flow side.
 *
 * Sending is a side effect, not a transformation: items pass through
 * unchanged. A bounced handoff is a step failure routed through `onError` —
 * a COMPLETED run never hides an undelivered message.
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
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\MessageSend;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodePreview;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use UnexpectedValueException;

/**
 * The "Send an email" step.
 */
class SendEmailNode extends MessagingNodeBase implements
	IFlowNode,
	SendEmailNodeInterface,
	IFlowNodeConfigKeys,
	IFlowNodeConfigForm,
	IFlowNodeTaxonomy,
	IFlowNodePreview,
	IFlowNodeRequiresRight
{

	/**
	 * The right an author needs to use this step.
	 */
	public const RIGHT = 'flow.node.send-email';

	/**
	 * The step type this node answers to.
	 */
	public const TYPE = 'openregister.send-email';

	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Send an email');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Send an email to people, at this point in the flow.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/mail.svg');
	}//end getIcon()

	/**
	 * The channel this step previews on (flow dry-run).
	 *
	 * @return string The channel.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-can-say-what-it-would-do
	 */
	#[\Override]
	protected function channel(): string {
		return 'email';
	}//end channel()

	/**
	 * The config vocabulary of a send-email step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	#[\Override]
	public function configKeys(): array {
		// `messageCategory`, not `category`: getCategory() already names the
		// palette category, and a config key of that name would read as it.
		return ['recipients', 'subject', 'body', 'externalRecipients', 'messageCategory'];
	}//end configKeys()

	/**
	 * Reject a mail with nothing to say or nobody to send it to.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the body or the recipients are empty,
	 *                                   `externalRecipients` is not a known mode, or
	 *                                   `messageCategory` is not a fleet category.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (trim((string)($config['body'] ?? '')) === '') {
			throw new UnexpectedValueException($this->l10n->t('An email needs a body.'));
		}

		$this->assertRecipients(config: $config, refusal: $this->l10n->t('An email needs at least one recipient.'));

		$mode = trim((string)($config['externalRecipients'] ?? ''));
		if ($mode !== '' && in_array(strtolower($mode), FlowMessagingService::EXTERNAL_RECIPIENT_MODES, true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('External recipients must be none, object or any, not "%s".', [$mode])
			);
		}

		$this->assertMessageCategory(category: ($config['messageCategory'] ?? ''));
	}//end validateConfig()

	/**
	 * Refuse a message category outside the fleet list. Empty reads as `service`.
	 *
	 * @param mixed $category The declared value.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is not a fleet category.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	private function assertMessageCategory(mixed $category): void {
		$shown = '';
		if (is_scalar($category) === true) {
			$shown = strtolower(trim((string)$category));
		}

		if (($shown !== '' || is_scalar($category) === false) && in_array($shown, MailOptOutInterface::CATEGORIES, true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t(
					'messageCategory must be one of %1$s, not "%2$s".',
					[implode(', ', MailOptOutInterface::CATEGORIES), $shown]
				)
			);
		}
	}//end assertMessageCategory()

	/**
	 * The fields this node's configuration is edited through.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	#[\Override]
	public function configForm(): array {
		return [...$this->recipientFields(), $this->messageCategoryField(), ...$this->messageFields()];
	}//end configForm()

	/**
	 * The fields that say who gets the mail.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function recipientFields(): array {
		return [
			$this->requiredField(field: new NodeFormField(key: 'recipients', label: $this->l10n->t('Who to mail'), type: 'text', help: $this->l10n->t(
				'User or group ids, email addresses, or a field such as {{ assignee }}. Groups are expanded; addresses need external recipients.'
			))),
			$this->formField(field: new NodeFormField(
				key: 'externalRecipients', label: $this->l10n->t('External recipients'), type: 'text', help: $this->l10n->t(
				'Set to none to refuse email addresses, object to mail only addresses on the item, or any to mail every valid address.'
			))),
		];
	}//end recipientFields()

	/**
	 * The fields that say what the mail says.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function messageFields(): array {
		return [
			$this->formField(field: new NodeFormField(key: 'subject', label: $this->l10n->t('Subject'), type: 'text', help: $this->l10n->t(
				'Placeholders such as {{ name }} read fields from the item, the same syntax a schema notification uses.'
			))),
			$this->requiredField(field: new NodeFormField(key: 'body', label: $this->l10n->t('Body'), type: 'textarea', help: $this->l10n->t(
				'What the email says. Placeholders read fields from the item.'
			))),
		];
	}//end messageFields()

	/**
	 * The message-category field: a select over the fleet categories, listed
	 * in the form itself, because the shared flow form renders `options` as a
	 * picker.
	 *
	 * @return array<string, mixed> The field description.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function messageCategoryField(): array {
		return [
			'key' => 'messageCategory',
			'label' => $this->l10n->t('Message category'),
			'type' => 'select',
			'options' => $this->messageCategoryOptions(),
			'help' => $this->l10n->t(
				'Decisions, statutory notices, account and security mail always arrive. Other mail stops after an opt-out. Empty means service.'
			),
		];
	}//end messageCategoryField()

	/**
	 * The message categories as picker options, the default first.
	 *
	 * The values are MailOptOutInterface::CATEGORIES; a category added there
	 * without a label here still shows, under its own name.
	 *
	 * @return array<int, array{value: string, label: string}> The options.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	private function messageCategoryOptions(): array {
		$labels = $this->messageCategoryLabels();
		$ordered = array_values(
			array_unique(
				array_merge([MailOptOutInterface::DEFAULT_CATEGORY], array_keys($labels), MailOptOutInterface::CATEGORIES)
			)
		);
		$ordered = array_values(array_intersect($ordered, MailOptOutInterface::CATEGORIES));

		return array_map(
			static fn (string $category): array => ['value' => $category, 'label' => ($labels[$category] ?? $category)],
			$ordered
		);
	}//end messageCategoryOptions()

	/**
	 * The translated label of every message category this form knows by name.
	 *
	 * @return array<string, string> Category => label.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	private function messageCategoryLabels(): array {
		return [
			'service'     => $this->l10n->t('Service message (default)'),
			'case-update' => $this->l10n->t('Case update'),
			'reminder'    => $this->l10n->t('Reminder'),
			'marketing'   => $this->l10n->t('Marketing, such as a newsletter'),
			'besluit'     => $this->l10n->t('Decision (besluit), always sent'),
			'statutory'   => $this->l10n->t('Statutory notice, always sent'),
			'account'     => $this->l10n->t('Account message, always sent'),
			'security'    => $this->l10n->t('Security message, always sent'),
		];
	}//end messageCategoryLabels()

	/**
	 * Send on this node's channel; the base passes the items through unchanged.
	 *
	 * Sending is a side effect, not a transformation. Failures throw and are
	 * routed through the step's `onError` policy; every non-delivery lands in
	 * the run log with its reason.
	 *
	 * @param MessageSend $step The step configuration, the items, run-level metadata and this node's type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	protected function send(MessageSend $step): void {
		$this->messaging->email(request: $step);
	}//end send()

	/**
	 * The right an author needs to put this step in a flow.
	 *
	 * @param array<string, mixed> $config The step's configuration.
	 *
	 * @return string|null The right, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IFlowNode::requiredRight() declares the config;
	 *     the right this node needs does not depend on it.
	 */
	#[\Override]
	public function requiredRight(array $config): ?string {
		return self::RIGHT;
	}//end requiredRight()

	/**
	 * Every right this step can require, with its description.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	#[\Override]
	public function declaredRights(): array {
		return [self::RIGHT => 'Put a step that sends e-mail in a flow.'];
	}//end declaredRights()
}//end class
