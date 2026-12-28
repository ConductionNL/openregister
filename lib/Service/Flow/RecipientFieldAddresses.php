<?php

/**
 * Takes the external email addresses out of a role field's value on a flow item.
 *
 * Split out of FlowRecipientAddresses so that class keeps resolving and screening
 * recipients, while the rule for "which entries of a field are addresses rather
 * than users" lives here. A user always wins over an address.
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
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;

/**
 * Splits a role field's value into user entries and external addresses.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
 */
final class RecipientFieldAddresses {

	/**
	 * Constructor.
	 *
	 * @param MessageAudienceInterface $recipientResolver The Notifications audience port, asked whether a string names a user.
	 */
	public function __construct(
		private readonly MessageAudienceInterface $recipientResolver,
	) {

	}//end __construct()

	/**
	 * Take the addresses out of a field's value, leaving the user entries.
	 *
	 * A string is an address when it holds an `@` and names no user (a uid
	 * may itself look like an address, and a user wins). An object is a
	 * user when it carries `uid` / `userId` / `user_id`, otherwise an address
	 * when it carries `email` / `emailAddress`, the convention the party
	 * model reads.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return array{rest: mixed, addresses: array<int, array{address: string, name: string}>}
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Two entry shapes, each with a user and an address branch.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	public function splitAddresses(mixed $value): array {
		if (is_string($value) === true) {
			$value = [$value];
		}

		if (is_array($value) === false) {
			return ['rest' => $value, 'addresses' => []];
		}

		return $this->partitionEntries(entries: $value);
	}//end splitAddresses()

	/**
	 * Partition a list of recipient entries into external addresses and the rest.
	 *
	 * @param array<int|string, mixed> $entries The entries.
	 *
	 * @return array{rest: array<int, mixed>, addresses: array<int, array{address: string, name: string}>}
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function partitionEntries(array $entries): array {
		$rest = [];
		$addresses = [];
		foreach ($entries as $entry) {
			$entry = self::trimmedEntry(entry: $entry);
			$address = $this->externalAddressOf(entry: $entry);
			if ($address !== null) {
				$addresses[] = $address;
				continue;
			}

			$rest[] = $entry;
		}

		return ['rest' => $rest, 'addresses' => $addresses];
	}//end partitionEntries()

	/**
	 * A recipient entry with a string trimmed; anything else as it is.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return mixed
	 */
	private static function trimmedEntry(mixed $entry): mixed {
		if (is_string($entry) === true) {
			return trim($entry);
		}

		return $entry;
	}//end trimmedEntry()

	/**
	 * The external address one entry names, or null when it is a user or nothing.
	 *
	 * @param mixed $entry The (trimmed, when a string) entry.
	 *
	 * @return array{address: string, name: string}|null The address.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function externalAddressOf(mixed $entry): ?array {
		if (is_string($entry) === true) {
			return $this->bareAddressOf(entry: $entry);
		}

		if (is_array($entry) === false) {
			return null;
		}

		return $this->mappedAddressOf(entry: $entry);
	}//end externalAddressOf()

	/**
	 * A bare string that contains `@` and is not a user id is an external address.
	 *
	 * @param string $entry The trimmed entry.
	 *
	 * @return array{address: string, name: string}|null The address.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function bareAddressOf(string $entry): ?array {
		if (str_contains($entry, '@') === true && $this->recipientResolver->userExists(uid: $entry) === false) {
			return ['address' => $entry, 'name' => ''];
		}

		return null;
	}//end bareAddressOf()

	/**
	 * The address a map entry names, unless the map names a user.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return array{address: string, name: string}|null The address.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function mappedAddressOf(array $entry): ?array {
		if (FlowScalarText::orNull(value: ($entry['userId'] ?? $entry['uid'] ?? $entry['user_id'] ?? null)) !== null) {
			return null;
		}

		$address = FlowScalarText::orNull(value: ($entry['email'] ?? $entry['emailAddress'] ?? null));
		if ($address === null) {
			return null;
		}

		return [
			'address' => $address,
			'name' => (string)(FlowScalarText::orNull(value: ($entry['name'] ?? $entry['displayName'] ?? null)) ?? ''),
		];
	}//end mappedAddressOf()
}//end class
