<?php

/**
 * The `email` recipient kind: an address read through a reference.
 *
 * A rule may address a person who has no Nextcloud account and is no party
 * on the object, but whose address sits on an object the triggering object
 * points at: a supplier message names its supplier, and the supplier holds
 * the contact address. `{kind: email, field: supplierRef.contactEmail}`
 * follows `supplierRef` to the supplier and mails its `contactEmail`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutQuestion;
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;

/**
 * Resolves and mails the addresses an `email` recipient entry names.
 *
 * The referenced object is read as the system, not as the person whose save
 * fired the rule: a melder may not be allowed to read the supplier, and the
 * rule still has to reach it. The read is bounded to the triggering object's
 * own organisation instead, so a reference can never pull an address out of
 * another tenant. It must also be an object of the schema the reference
 * property points at (`$ref`): the value is data the person saving the
 * triggering object controls, so without that check it could be aimed at any
 * same-organisation object that happens to carry the named field. A reference
 * property that declares no `$ref` names no schema to check against and is
 * refused.
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */
class ReferencedAddressNotifier implements ReferencedAddressNotifierInterface {

	/**
	 * The path names no value, or an empty one.
	 */
	public const REASON_NO_REFERENCE = ReferencedAddressResolver::REASON_NO_REFERENCE;

	/**
	 * The reference points at an object that does not exist (or cannot be read).
	 */
	public const REASON_REFERENCE_NOT_FOUND = ReferencedAddressResolver::REASON_REFERENCE_NOT_FOUND;

	/**
	 * The referenced object belongs to another organisation.
	 */
	public const REASON_OTHER_TENANT = ReferencedAddressResolver::REASON_OTHER_TENANT;

	/**
	 * The value at the end of the path is not an e-mail address.
	 */
	public const REASON_NOT_AN_ADDRESS = ReferencedAddressResolver::REASON_NOT_AN_ADDRESS;

	/**
	 * integriq says the address opted out.
	 */
	public const OUTCOME_REFUSED_OPTED_OUT = 'refused-opted-out';

	/**
	 * integriq did not answer, which is refused like an opt-out.
	 */
	public const OUTCOME_AUTHORITY_UNAVAILABLE = MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE;

	/**
	 * Constructor.
	 *
	 * @param ReferencedAddressResolver $addresses Follows an entry's path to its address.
	 * @param AddressDeliveryServices   $delivery  The email channel and integriq.
	 */
	public function __construct(
		private readonly ReferencedAddressResolver $addresses,
		private readonly AddressDeliveryServices $delivery,
	) {
	}//end __construct()

	/**
	 * The address an `email` recipient entry names, or the reason it names none.
	 *
	 * @param ReferenceOrigin $origin The triggering object, its data and its schema.
	 * @param string          $path   The dotted path, e.g. `supplierRef.contactEmail`.
	 *
	 * @return array{address: string|null, reason: string|null}
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function resolveAddress(ReferenceOrigin $origin, string $path): array {
		return $this->addresses->resolve(origin: $origin, path: $path);
	}//end resolveAddress()

	/**
	 * Mail every `email` entry of a request that resolves to an address.
	 *
	 * Every resolved address is put to integriq in one question, under the
	 * request's category and the triggering object's correlation id. An entry
	 * that does not resolve, or that integriq refuses, is reported with its
	 * reason, never dropped in silence.
	 *
	 * @param ReferenceOrigin $origin  The triggering object, its data and its schema.
	 * @param MailingRequest  $request The rule's recipients, subject, body and category.
	 *
	 * @return array<int, array{field: string, outcome: string}> One outcome per `email` entry.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	#[\Override]
	public function mail(ReferenceOrigin $origin, MailingRequest $request): array {
		$entries = $this->emailEntries(origin: $origin, recipients: $request->recipients);
		if ($entries === []) {
			return [];
		}

		$decisions = $this->delivery->optOut->askQuestion(
			question: new OptOutQuestion(
				channel: 'email',
				category: $request->category,
				addresses: $this->askable(entries: $entries),
				correlationId: 'openregister-email:' . (string)($origin->object->getUuid() ?? '')
			)
		);

		return $this->sendAll(entries: $entries, mailing: $this->clear(request: $request, decisions: $decisions));
	}//end mail()

	/**
	 * The request's subject and body together with integriq's decisions.
	 *
	 * @param MailingRequest                      $request   The rule's recipients, subject, body and category.
	 * @param array<string, array<string, mixed>> $decisions integriq's answers to the opt-out question.
	 *
	 * @return ClearedMailing The mailing every resolved entry is sent from.
	 */
	private function clear(MailingRequest $request, array $decisions): ClearedMailing {
		return new ClearedMailing(subject: $request->subject, body: $request->body, decisions: $decisions);
	}//end clear()

	/**
	 * Resolve each `email` entry of a recipients declaration; other entries are skipped.
	 *
	 * @param ReferenceOrigin   $origin     The triggering object, its data and its schema.
	 * @param array<int, mixed> $recipients The rule's `recipients` declaration.
	 *
	 * @return array<int, array{field: string, address: string|null, reason: string|null}> One entry per `email` entry.
	 */
	private function emailEntries(ReferenceOrigin $origin, array $recipients): array {
		$entries = [];
		foreach ($recipients as $recipient) {
			if (is_array($recipient) === false || (string)($recipient['kind'] ?? '') !== self::KIND) {
				continue;
			}

			$path = trim((string)($recipient['field'] ?? ''));
			$entries[] = ['field' => $path] + $this->resolveAddress(origin: $origin, path: $path);
		}

		return $entries;
	}//end emailEntries()

	/**
	 * The resolved addresses of a set of entries, the ones integriq is asked about.
	 *
	 * @param array<int, array{field: string, address: string|null, reason: string|null}> $entries The entries.
	 *
	 * @return array<int, string>
	 */
	private function askable(array $entries): array {
		return array_values(array_filter(array_column($entries, 'address'), static fn (?string $address): bool => $address !== null));
	}//end askable()

	/**
	 * Send every entry, or name why it was not sent.
	 *
	 * @param array<int, array{field: string, address: string|null, reason: string|null}> $entries The entries.
	 * @param ClearedMailing                                                               $mailing The mail and integriq's answers.
	 *
	 * @return array<int, array{field: string, outcome: string}> One outcome per entry.
	 */
	private function sendAll(array $entries, ClearedMailing $mailing): array {
		$outcomes = [];
		foreach ($entries as $entry) {
			$outcomes[] = [
				'field' => $entry['field'],
				'outcome' => $this->sendOne(entry: $entry, mailing: $mailing),
			];
		}

		return $outcomes;
	}//end sendAll()

	/**
	 * Send one resolved entry, or name why it was not sent.
	 *
	 * @param array{field: string, address: string|null, reason: string|null} $entry   The entry.
	 * @param ClearedMailing                                                   $mailing The mail and integriq's answers.
	 *
	 * @return string The outcome.
	 */
	private function sendOne(array $entry, ClearedMailing $mailing): string {
		if ($entry['address'] === null) {
			return (string)$entry['reason'];
		}

		$decision = $this->delivery->optOut->decisionFor(decisions: $mailing->decisions, address: $entry['address']);
		$refusal = $this->refusalOf(decision: $decision);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->delivery->email->sendMailTo(
			addressee: new MailAddressee(address: $entry['address'], displayName: ''),
			content: $this->contentFor(mailing: $mailing, unsubscribe: $this->unsubscribeOf(decision: $decision))
		);
	}//end sendOne()

	/**
	 * The outcome when the opt-out decision says not to send, or null when it may go.
	 *
	 * @param array<string, mixed> $decision The opt-out decision for the address.
	 *
	 * @return string|null The refusal outcome, or null.
	 */
	private function refusalOf(array $decision): ?string {
		if (($decision['send'] ?? false) === true) {
			return null;
		}

		if (($decision['code'] ?? '') === MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE) {
			return self::OUTCOME_AUTHORITY_UNAVAILABLE;
		}

		return self::OUTCOME_REFUSED_OPTED_OUT;
	}//end refusalOf()

	/**
	 * The unsubscribe details the decision carries, or null.
	 *
	 * @param array<string, mixed> $decision The opt-out decision for the address.
	 *
	 * @return array<string, mixed>|null The unsubscribe details.
	 */
	private function unsubscribeOf(array $decision): ?array {
		if (is_array($decision['unsubscribe'] ?? null) === true) {
			return $decision['unsubscribe'];
		}

		return null;
	}//end unsubscribeOf()

	/**
	 * The mail content: the mailing's subject, and its body with the unsubscribe link.
	 *
	 * @param ClearedMailing            $mailing     The cleared mailing.
	 * @param array<string, mixed>|null $unsubscribe The unsubscribe details, or null.
	 *
	 * @return \OCA\OpenRegister\Notifications\Service\Notification\MailContent The content.
	 */
	private function contentFor(ClearedMailing $mailing, ?array $unsubscribe): \OCA\OpenRegister\Notifications\Service\Notification\MailContent {
		return new MailContent(
			subject: $mailing->subject,
			body: $this->delivery->optOut->withLink(body: $mailing->body, unsubscribe: $unsubscribe),
			unsubscribe: $unsubscribe
		);
	}//end contentFor()

}//end class
