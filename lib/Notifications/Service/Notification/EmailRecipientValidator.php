<?php

/**
 * Schema-save validation of an `email` recipient (REQ-ERO-007).
 *
 * Split out of NotificationRecipientValidator, like ReferrersRecipientValidator:
 * an `email` entry's address path has its own rules (a declared first
 * segment, a `$ref` on a reference it goes through, a hop limit, and an
 * email channel on the rule).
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
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ReferencedAddressLimits;

/**
 * Validates one `email` recipient entry of an `x-openregister-notifications` rule.
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */
final class EmailRecipientValidator {

	/**
	 * Errors for one `email` recipient entry (REQ-ERO-007).
	 *
	 * The first path segment must be a declared property, and when the path
	 * goes through a reference that property must declare the `$ref` the
	 * notifier compares the referenced object's schema with (without it the
	 * rule would be saved and then never send); the path may follow at most
	 * ReferencedAddressLimits::MAX_HOPS references, and the rule must
	 * send e-mail: an `email` entry on a rule without the email channel would
	 * reach nobody, every time, in silence.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function errors(RecipientEntry $entry): array {
		$segments = $this->emailSegments(entry: $entry);
		if ($segments === []) {
			$detail = 'kind=email requires a `field` naming the address, e.g. "supplierRef.contactEmail".';
			return [$entry->error(code: 'notification-recipient-email-field-missing', detail: $detail)];
		}

		return array_merge(
			$this->emailFirstSegmentErrors(entry: $entry, segments: $segments),
			$this->emailDepthErrors(entry: $entry, segments: $segments),
			$this->emailChannelErrors(entry: $entry)
		);
	}//end errors()

	/**
	 * The trimmed address path of an `email` entry.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return string
	 */
	private function emailPath(RecipientEntry $entry): string {
		return trim((string)($entry->value(key: 'field') ?? ''));
	}//end emailPath()

	/**
	 * The non-empty segments of an `email` entry's address path.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return array<int, string>
	 */
	private function emailSegments(RecipientEntry $entry): array {
		$segments = explode('.', $this->emailPath(entry: $entry));
		return array_values(array_filter($segments, static fn (string $segment): bool => $segment !== ''));
	}//end emailSegments()

	/**
	 * Errors for the first path segment: declared, and with a `$ref` when the path goes through it.
	 *
	 * @param RecipientEntry     $entry    The entry.
	 * @param array<int, string> $segments The non-empty path segments, at least one.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function emailFirstSegmentErrors(RecipientEntry $entry, array $segments): array {
		if (in_array($segments[0], $entry->rule->schema->propKeys, true) === false) {
			$detail = sprintf('field "%s" is not declared on the schema.', $segments[0]);
			return [$entry->error(code: 'notification-recipient-field-unknown', detail: $detail)];
		}

		if (count($segments) === 1) {
			return [];
		}

		return $this->referenceWithoutRefErrors(entry: $entry, first: $segments[0]);
	}//end emailFirstSegmentErrors()

	/**
	 * The error for an e-mail path whose first segment goes through a reference that declares no `$ref`.
	 *
	 * @param RecipientEntry $entry The entry.
	 * @param string         $first The first segment, a declared property.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function referenceWithoutRefErrors(RecipientEntry $entry, string $first): array {
		if ($this->declaresRef(entry: $entry, first: $first) === true) {
			return [];
		}

		$detail = sprintf(
			'field "%s" goes through "%s", which declares no `$ref`: '
			. 'the referenced object cannot be checked against a schema, so the rule would never send.',
			$this->emailPath(entry: $entry),
			$first
		);
		return [$entry->error(code: 'notification-recipient-email-reference-has-no-ref', detail: $detail)];
	}//end referenceWithoutRefErrors()

	/**
	 * Whether the property a path goes through declares a non-empty `$ref`.
	 *
	 * @param RecipientEntry $entry The entry.
	 * @param string         $first The first segment, a declared property.
	 *
	 * @return bool
	 */
	private function declaresRef(RecipientEntry $entry, string $first): bool {
		$declared = ($entry->rule->schema->properties[$first] ?? null);
		$ref      = null;
		if (is_array($declared) === true) {
			$ref = ($declared['$ref'] ?? null);
		}

		return is_string($ref) === true && trim($ref) !== '';
	}//end declaresRef()

	/**
	 * The error for an e-mail path that follows more than MAX_HOPS references.
	 *
	 * @param RecipientEntry     $entry    The entry.
	 * @param array<int, string> $segments The non-empty path segments.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function emailDepthErrors(RecipientEntry $entry, array $segments): array {
		if (count($segments) <= (ReferencedAddressLimits::MAX_HOPS + 1)) {
			return [];
		}

		$detail = sprintf('field "%s" follows more than %d references.', $this->emailPath(entry: $entry), ReferencedAddressLimits::MAX_HOPS);
		return [$entry->error(code: 'notification-recipient-email-path-too-deep', detail: $detail)];
	}//end emailDepthErrors()

	/**
	 * The error for an `email` entry on a rule that sends no e-mail.
	 *
	 * @param RecipientEntry $entry The entry.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function emailChannelErrors(RecipientEntry $entry): array {
		if (in_array('email', (array)($entry->rule->spec['channels'] ?? []), true) === true) {
			return [];
		}

		$detail = 'is kind=email but the rule has no "email" channel, so it would reach nobody.';
		return [$entry->error(code: 'notification-recipient-email-needs-email-channel', detail: $detail)];
	}//end emailChannelErrors()
}//end class
