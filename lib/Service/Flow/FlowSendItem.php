<?php

/**
 * One item of a flow send step and the recipients it resolved.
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
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An item's json, the users and addresses it resolved, the title and body its
 * templates rendered, and the recipient being sent to.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
 */
final class FlowSendItem
{

	/**
	 * The rendered title or subject.
	 *
	 * @var string
	 */
	public string $title = '';

	/**
	 * The rendered body.
	 *
	 * @var string
	 */
	public string $body = '';

	/**
	 * The recipient being sent to: a uid, or an address.
	 *
	 * @var string
	 */
	public string $recipient = '';

	/**
	 * The address's display name, when the recipient is an address.
	 *
	 * @var string
	 */
	public string $name = '';

	/**
	 * The {@see \OCA\OpenRegister\Event\FlowEmailSentEvent} kind of the recipients being sent to.
	 *
	 * @var string
	 */
	public string $kind = '';

	/**
	 * The users this item delivered to, for web push.
	 *
	 * @var array<int, string>
	 */
	public array $delivered = [];

	/**
	 * Constructor.
	 *
	 * @param array                 $json      The item's json.
	 * @param array<int, string>    $uids      The users the item resolved.
	 * @param array<string, string> $addresses The allowed addresses, address => display name.
	 */
	public function __construct(
		public readonly array $json,
		public readonly array $uids,
		public readonly array $addresses,
	) {
	}//end __construct()

	/**
	 * A lightweight object reference for the item, for a notification's object link.
	 *
	 * An item read from a register carries its uuid, and its `@self` envelope
	 * names the register and schema it lives in. The notifier links to the
	 * object only when it knows all three (the owning app's detail page from
	 * the deep link registry, else OpenRegister's object view), so a flow
	 * notification about a stored object opens that object on a click. An
	 * item built mid-flow may carry none of them, and then the notification
	 * simply carries no object deeplink.
	 *
	 * @return ObjectEntity The reference.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function objectReference(): ObjectEntity {
		$object = new ObjectEntity();
		$self   = $this->selfEnvelope();
		$this->identify(object: $object, self: $self);
		$this->place(object: $object, self: $self);

		return $object;
	}//end objectReference()

	/**
	 * The item's `@self` envelope, or an empty array when it has none.
	 *
	 * @return array The envelope.
	 */
	private function selfEnvelope(): array {
		$self = ($this->json['@self'] ?? null);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfEnvelope()

	/**
	 * Set the reference's uuid and name, when the item carries them.
	 *
	 * @param ObjectEntity $object The reference.
	 * @param array        $self   The item's `@self` envelope.
	 *
	 * @return void
	 */
	private function identify(ObjectEntity $object, array $self): void {
		$uuid = self::nonEmptyText(value: $this->firstOf(keys: ['uuid', 'id'], fallback: ($self['id'] ?? null)));
		if ($uuid !== null) {
			$object->setUuid($uuid);
		}

		$name = self::nonEmptyText(value: $this->firstOf(keys: ['name', 'title'], fallback: ($self['name'] ?? null)));
		if ($name !== null) {
			$object->setName($name);
		}
	}//end identify()

	/**
	 * Set the register and schema the reference lives in, when `@self` names them.
	 *
	 * @param ObjectEntity $object The reference.
	 * @param array        $self   The item's `@self` envelope.
	 *
	 * @return void
	 */
	private function place(ObjectEntity $object, array $self): void {
		$register = self::scalarText(value: ($self['register'] ?? null));
		if ($register !== null) {
			$object->setRegister($register);
		}

		$schema = self::scalarText(value: ($self['schema'] ?? null));
		if ($schema !== null) {
			$object->setSchema($schema);
		}
	}//end place()

	/**
	 * The first of the item's keys that is set (not null), else the fallback.
	 *
	 * @param array<int, string> $keys     The json keys, in order of preference.
	 * @param mixed              $fallback The value when none of them is set.
	 *
	 * @return mixed The value.
	 */
	private function firstOf(array $keys, mixed $fallback): mixed {
		foreach ($keys as $key) {
			if (isset($this->json[$key]) === true) {
				return $this->json[$key];
			}
		}

		return $fallback;
	}//end firstOf()

	/**
	 * A non-empty string as it is, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string, or null.
	 */
	private static function nonEmptyText(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyText()

	/**
	 * A non-empty string or integer as text, else null.
	 *
	 * @param mixed $value The `@self` value.
	 *
	 * @return string|null The text, or null.
	 */
	private static function scalarText(mixed $value): ?string {
		if (is_int($value) === true) {
			return (string)$value;
		}

		if (is_string($value) === true && trim($value) !== '') {
			return trim($value);
		}

		return null;
	}//end scalarText()
}//end class
