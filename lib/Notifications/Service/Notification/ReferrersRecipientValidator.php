<?php

/**
 * Schema-save validation of a `referrers` recipient (notifications-new-notes-and-referrers D-3).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-address-the-people-behind-referring-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use Closure;

/**
 * A `referrers` entry names where the referring objects live and whom to reach on each.
 *
 * `register`, `schema` and `property` are non-empty strings; `of`, when
 * present, is a property of the triggering schema; `recipients` is a
 * non-empty list of entries of any other kind. A nested `referrers` is
 * refused, so the kind is one level deep by construction. Each refusal
 * names the field it is about.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-address-the-people-behind-referring-objects
 */
final class ReferrersRecipientValidator {

	/**
	 * The recipient kind this validator checks.
	 *
	 * @var string
	 */
	public const KIND = 'referrers';

	/**
	 * The keys that name the referring objects, each a required non-empty string.
	 *
	 * @var array<int, string>
	 */
	private const REQUIRED = ['register', 'schema', 'property'];

	/**
	 * Errors for a `referrers` entry.
	 *
	 * @param RecipientEntry $entry  The entry.
	 * @param Closure        $nested Errors for one nested entry: fn (RecipientEntry): array.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-a-nested-referrers-block-is-refused
	 */
	public function errors(RecipientEntry $entry, Closure $nested): array {
		$errors = [];
		foreach (self::REQUIRED as $key) {
			$value = $entry->value(key: $key);
			if (is_string($value) === false || trim($value) === '') {
				$errors[] = $entry->error(
					code: 'notification-recipient-referrers-missing',
					detail: sprintf('kind=referrers requires a non-empty %s.', $key)
				);
			}
		}

		return array_merge($errors, $this->ofErrors(entry: $entry), $this->nestedErrors(entry: $entry, nested: $nested));
	}//end errors()

	/**
	 * Errors for `of`, which, when present, must be a property of the triggering schema.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function ofErrors(RecipientEntry $entry): array {
		if ($this->hasOf(entry: $entry) === false) {
			return [];
		}

		$property = $entry->value(key: 'of');
		if (is_string($property) === true && in_array($property, $entry->rule->schema->propKeys, true) === true) {
			return [];
		}

		$detail = sprintf('kind=referrers of "%s" is not declared on the schema.', $this->nameOf(property: $property));
		return [$entry->error(code: 'notification-recipient-referrers-bad-of', detail: $detail)];
	}//end ofErrors()

	/**
	 * Whether the entry names an `of` at all.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return bool
	 */
	private function hasOf(RecipientEntry $entry): bool {
		return is_array($entry->recipient) === true && array_key_exists('of', $entry->recipient) === true;
	}//end hasOf()

	/**
	 * The named `of` as text for the error, or '' when it is no scalar.
	 *
	 * @param mixed $property The declared `of`.
	 *
	 * @return string
	 */
	private function nameOf(mixed $property): string {
		if (is_scalar($property) === true) {
			return (string)$property;
		}

		return '';
	}//end nameOf()

	/**
	 * Errors for the nested `recipients`: a non-empty list, no `referrers`, each entry well-formed.
	 *
	 * @param RecipientEntry $entry  The entry.
	 * @param Closure        $nested Errors for one nested entry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function nestedErrors(RecipientEntry $entry, Closure $nested): array {
		$recipients = $entry->value(key: 'recipients');
		if (is_array($recipients) === false || $recipients === []) {
			return [$entry->error(code: 'notification-recipient-referrers-no-recipients', detail: 'kind=referrers requires a non-empty recipients list.')];
		}

		$block = ['entry' => $entry, 'nested' => $nested];
		$errors = [];
		foreach ($recipients as $index => $recipient) {
			$errors = array_merge($errors, $this->recipientErrors(block: $block, inner: new RecipientEntry(rule: $entry->rule, index: $index, recipient: $recipient)));
		}

		return $errors;
	}//end nestedErrors()

	/**
	 * The errors of one recipient inside a referrers block: a nested referrers block is refused, any other is validated by $nested.
	 *
	 * @param array{entry: RecipientEntry, nested: Closure} $block The referrers entry the recipient sits in, and the validator of one nested recipient entry.
	 * @param RecipientEntry                                $inner The recipient, at its index in the block's recipients list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function recipientErrors(array $block, RecipientEntry $inner): array {
		if ($this->isReferrersBlock(recipient: $inner->recipient) === true) {
			$detail = sprintf('kind=referrers recipients[%s] may not be another referrers block.', (string)$inner->index);

			return [$block['entry']->error(code: 'notification-recipient-referrers-nested', detail: $detail)];
		}

		return $block['nested']($inner);
	}//end recipientErrors()

	/**
	 * Whether a nested recipient is itself a referrers block.
	 *
	 * @param mixed $recipient The nested recipient.
	 *
	 * @return bool
	 */
	private function isReferrersBlock(mixed $recipient): bool {
		return is_array($recipient) === true && ($recipient['kind'] ?? null) === self::KIND;
	}//end isReferrersBlock()
}//end class
