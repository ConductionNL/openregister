<?php

/**
 * Composes the FlowEmailSentEvent for one email a flow sent.
 *
 * The event is the contract a consuming app files a sent email by (dossiq
 * files it as a case document and a timeline entry). This class builds it
 * from the item, the run context and the sender; FlowEmailAnnouncer
 * dispatches it.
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
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Event\FlowEmailContent;
use OCA\OpenRegister\Event\FlowEmailItem;
use OCA\OpenRegister\Event\FlowEmailMessage;
use OCA\OpenRegister\Event\FlowEmailOrigin;
use OCA\OpenRegister\Event\FlowEmailRecipient;
use OCA\OpenRegister\Event\FlowEmailRunRef;
use OCA\OpenRegister\Event\FlowEmailSender;
use OCA\OpenRegister\Event\FlowEmailSentEvent;

/**
 * Builds FlowEmailSentEvent from a sent item, its run context and its sender.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */
final class FlowEmailSentEventComposer {

	/**
	 * The event for one sent email.
	 *
	 * @param FlowSendItem    $item   The item: its json, recipient, channel kind, subject and body.
	 * @param FlowEmailOrigin $origin The flow, the run, the step and the acting user, as origin() builds it.
	 *
	 * @return FlowEmailSentEvent The event.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
	 */
	public function compose(FlowSendItem $item, FlowEmailOrigin $origin): FlowEmailSentEvent {
		return new FlowEmailSentEvent(
			item: $this->emailItem(item: $item),
			message: new FlowEmailMessage(
				to: new FlowEmailRecipient(recipient: $item->recipient, channelKind: $item->kind),
				content: new FlowEmailContent(subject: $item->title, body: $item->body)
			),
			origin: $origin
		);
	}//end compose()

	/**
	 * The object an email was sent about, from the item's `@self`.
	 *
	 * @param FlowSendItem $item The item.
	 *
	 * @return FlowEmailItem The register, schema and object uuid.
	 */
	private function emailItem(FlowSendItem $item): FlowEmailItem {
		$self = (array)($item->json['@self'] ?? []);

		return new FlowEmailItem(
			register: FlowScalarText::orNull(value: ($self['register'] ?? null)),
			schema: FlowScalarText::orNull(value: ($self['schema'] ?? null)),
			objectUuid: FlowScalarText::orNull(value: ($self['id'] ?? ($item->json['uuid'] ?? null)))
		);
	}//end emailItem()

	/**
	 * Where an email came from: the flow, the run, the step and the acting user.
	 *
	 * @param array<string, mixed> $context The run context.
	 * @param FlowEmailSender      $sender  The sending step and the acting user.
	 *
	 * @return FlowEmailOrigin The origin.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
	 */
	public function origin(array $context, FlowEmailSender $sender): FlowEmailOrigin {

		$run = new FlowEmailRunRef(
			flowId: FlowScalarText::orNull(value: ($context[FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY] ?? null)),
			runId: FlowScalarText::orNull(value: ($context[FlowRunContextInterface::CONTEXT_RUN] ?? ($context['runUuid'] ?? null)))
		);
		return new FlowEmailOrigin(run: $run, sender: $sender);
	}//end origin()
}//end class
