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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use Psr\Log\LoggerInterface;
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
	public const REASON_NO_REFERENCE = 'no-reference';

	/**
	 * The reference points at an object that does not exist (or cannot be read).
	 */
	public const REASON_REFERENCE_NOT_FOUND = 'reference-not-found';

	/**
	 * The referenced object belongs to another organisation.
	 */
	public const REASON_OTHER_TENANT = 'refused-other-tenant';

	/**
	 * The value at the end of the path is not an e-mail address.
	 */
	public const REASON_NOT_AN_ADDRESS = 'not-an-address';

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
	 * @param ReferenceLookupServices $lookups  The object layer, schemas and `$ref` resolver references are followed with.
	 * @param AddressDeliveryServices $delivery The email channel and integriq.
	 * @param LoggerInterface         $logger   Logger.
	 */
	public function __construct(
		private readonly ReferenceLookupServices $lookups,
		private readonly AddressDeliveryServices $delivery,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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

		return $this->sendAll(
			entries: $entries,
			mailing: new ClearedMailing(subject: $request->subject, body: $request->body, decisions: $decisions)
		);
	}//end mail()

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
	 * The address a path names, or the reason it names none.
	 *
	 * Each segment but the last is read from the current data; when its value
	 * is a reference (a uuid string, or an object carrying `id` or `uuid`) the
	 * referenced object's data becomes the current data. The last segment is
	 * the address. A referenced object must be of the schema the reference
	 * property's `$ref` names; without a schema to read that from, no
	 * reference is followed.
	 *
	 * @param ReferenceOrigin $origin The triggering object, its data and its schema.
	 * @param string          $path   The dotted path, e.g. `supplierRef.contactEmail`.
	 *
	 * @return array{address: string|null, reason: string|null}
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function resolveAddress(ReferenceOrigin $origin, string $path): array {
		$segments = array_values(array_filter(explode('.', $path), static fn (string $segment): bool => $segment !== ''));
		if ($segments === [] || count($segments) > (self::MAX_HOPS + 1)) {
			return ['address' => null, 'reason' => self::REASON_NO_REFERENCE];
		}

		$last = array_pop($segments);
		$followed = $this->follow(origin: $origin, segments: $segments);
		if ($followed['reason'] !== null) {
			return ['address' => null, 'reason' => $followed['reason']];
		}

		return self::addressIn(value: ($followed['data'][$last] ?? null));
	}//end resolveAddress()

	/**
	 * The email address a path's last value holds, or why it holds none.
	 *
	 * @param mixed $value The value the path's last segment reads.
	 *
	 * @return array{address: string|null, reason: string|null}
	 */
	private static function addressIn(mixed $value): array {
		if (is_string($value) === false || trim($value) === '') {
			return ['address' => null, 'reason' => self::REASON_NO_REFERENCE];
		}

		$address = trim($value);
		if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
			return ['address' => null, 'reason' => self::REASON_NOT_AN_ADDRESS];
		}

		return ['address' => $address, 'reason' => null];
	}//end addressIn()

	/**
	 * Follow each reference segment to the object it names.
	 *
	 * @param ReferenceOrigin    $origin   The triggering object, its data and its schema.
	 * @param array<int, string> $segments The reference segments, in order.
	 *
	 * @return array{data: array<string, mixed>, reason: string|null} The data reached, or why it was not.
	 */
	private function follow(ReferenceOrigin $origin, array $segments): array {
		$at = $origin;
		foreach ($segments as $segment) {
			$next = $this->hop(at: $at, segment: $segment);
			if (is_string($next) === true) {
				return ['data' => [], 'reason' => $next];
			}

			$at = $next;
		}

		return ['data' => $at->data, 'reason' => null];
	}//end follow()

	/**
	 * Follow one reference segment from where the walk stands.
	 *
	 * The position keeps the triggering object, so every hop is held to the
	 * triggering object's tenant; its data and schema move to the referenced object.
	 *
	 * @param ReferenceOrigin $at      The triggering object, with the data and schema reached so far.
	 * @param string          $segment The reference property to follow.
	 *
	 * @return ReferenceOrigin|string The position after the hop, or the reason it could not be made.
	 */
	private function hop(ReferenceOrigin $at, string $segment): ReferenceOrigin|string {
		$related = $this->referencedBy(at: $at, segment: $segment);
		if (is_string($related) === true) {
			return $related;
		}

		if ($this->sameTenant(origin: $at->object, related: $related) === false) {
			return self::REASON_OTHER_TENANT;
		}

		$declared = $this->declaredReference(schema: $at->schema, property: $segment);
		if ($declared === null || $this->isOfDeclaredSchema(property: $declared, related: $related) === false) {
			return self::REASON_REFERENCE_NOT_FOUND;
		}

		return new ReferenceOrigin(object: $at->object, data: $related->getObject(), schema: $this->schemaOf(object: $related));
	}//end hop()

	/**
	 * The object a segment's value references, or the reason there is none.
	 *
	 * @param ReferenceOrigin $at      The data reached so far.
	 * @param string          $segment The reference property.
	 *
	 * @return ObjectEntity|string The referenced object, or why it was not found.
	 */
	private function referencedBy(ReferenceOrigin $at, string $segment): ObjectEntity|string {
		$reference = $this->referenceOf(value: ($at->data[$segment] ?? null));
		if ($reference === null) {
			return self::REASON_NO_REFERENCE;
		}

		return $this->findReferenced(id: $reference) ?? self::REASON_REFERENCE_NOT_FOUND;
	}//end referencedBy()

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

	/**
	 * The id a stored reference value names, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private function referenceOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end referenceOf()

	/**
	 * Read the referenced object as the system.
	 *
	 * @param string $id The reference.
	 *
	 * @return ObjectEntity|null
	 */
	private function findReferenced(string $id): ?ObjectEntity {
		try {
			return $this->lookups->objects->find(id: $id, options: new ObjectFindOptions(render: false, audit: false), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] reference "%s" did not resolve: %s', $id, $e->getMessage())
			);
			return null;
		}
	}//end findReferenced()

	/**
	 * The reference a schema declares for a property, or null when it declares none.
	 *
	 * The property's `$ref` is the only declaration of what the reference may
	 * name, so a property without one accepts nothing: the value is data the
	 * person saving the object controls.
	 *
	 * @param Schema|null $schema   The schema that declares the property.
	 * @param string      $property The reference property.
	 *
	 * @return ReferenceProperty|null
	 */
	private function declaredReference(?Schema $schema, string $property): ?ReferenceProperty {
		$ref = self::refOf(declared: (($schema?->getProperties() ?? [])[$property] ?? null));
		if (is_string($ref) === false || trim($ref) === '') {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] property "%s" declares no $ref, so its reference is not followed', $property)
			);
			return null;
		}

		return new ReferenceProperty(name: $property, ref: trim($ref));
	}//end declaredReference()

	/**
	 * The `$ref` of a property declaration, or null when the declaration is not an array.
	 *
	 * @param mixed $declared The property declaration.
	 *
	 * @return mixed The `$ref` as declared.
	 */
	private static function refOf(mixed $declared): mixed {
		if (is_array($declared) === false) {
			return null;
		}

		return ($declared['$ref'] ?? null);
	}//end refOf()

	/**
	 * Whether a referenced object is of the schema its reference property points at.
	 *
	 * A `$ref` that does not resolve to a schema accepts nothing.
	 *
	 * @param ReferenceProperty $property The reference property and its `$ref`.
	 * @param ObjectEntity      $related  The referenced object.
	 *
	 * @return bool
	 */
	private function isOfDeclaredSchema(ReferenceProperty $property, ObjectEntity $related): bool {
		// System-side: the comparison is metadata, and a writer who cannot read the target schema (an anonymous
		// form submit, a background job) must not silently turn the rule into one that sends nothing.
		$expected = $this->lookups->refs->resolveSchemaReference(reference: $property->ref, scope: SchemaReferenceResolverInterface::SYSTEM_SCOPE);
		$actual = (string)($related->getSchema() ?? '');
		if ($expected === null || $actual === '' || $expected !== $actual) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] reference "%s" is not an object of the schema "%s" declares', $property->name, $property->ref)
			);
			return false;
		}

		return true;
	}//end isOfDeclaredSchema()

	/**
	 * The schema of a referenced object, for the next hop; null when it cannot be read.
	 *
	 * @param ObjectEntity $object The referenced object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$id = (string)($object->getSchema() ?? '');
		if ($id === '') {
			return null;
		}

		try {
			return $this->lookups->schemas->find(id: $id, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] schema "%s" could not be read: %s', $id, $e->getMessage())
			);
			return null;
		}
	}//end schemaOf()

	/**
	 * Whether the referenced object may be read for the triggering one.
	 *
	 * A referenced object without an organisation is not tenant-bound and may
	 * be read. One with an organisation is read only for an object of that
	 * same organisation; an object without one may not reach into a tenant.
	 *
	 * @param ObjectEntity $origin  The triggering object.
	 * @param ObjectEntity $related The referenced object.
	 *
	 * @return bool
	 */
	private function sameTenant(ObjectEntity $origin, ObjectEntity $related): bool {
		$mine = (string)($origin->getOrganisation() ?? '');
		$theirs = (string)($related->getOrganisation() ?? '');
		if ($theirs === '') {
			return true;
		}

		return $mine === $theirs;
	}//end sameTenant()
}//end class
