<?php

/**
 *  * EmlHeaderReader — reads the canonical headers of a parsed message.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-non-utf-8-body-parts-must-be-transcoded-to-utf-8-on-a-best-effort-basis
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\IMessage;

/**
 * Extracts the canonical header map for {@see EmlParser}.
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 */
final class EmlHeaderReader {
	/**
	 * Extract canonical headers from the message.
	 *
	 * Decodes RFC 2047 encoded-words via zbateson's built-in header parsing.
	 *
	 * @param IMessage $message Parsed message.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function read(IMessage $message): array {
		$rawDate = $message->getHeaderValue(name: 'Date');

		return [
			'from' => $message->getHeaderValue(name: 'From'),
			'fromName' => (new EmlHeaderParser())->senderName(header: $message->getHeader('From')),
			'to' => $this->addressList(message: $message, name: 'To'),
			'cc' => $this->addressList(message: $message, name: 'Cc'),
			'replyTo' => $message->getHeaderValue(name: 'Reply-To'),
			'subject' => $message->getSubject(),
			'date' => (new EmlHeaderParser())->date(raw: $rawDate),
			'messageId' => $message->getMessageId(),
			// RFC 5322 reply-threading headers (REQ-RTH-010): the one message a
			// reply answers, and the whole ancestry. Angle brackets are stripped
			// and the names matched case-insensitively, the same normalisation
			// ReplyThreadResolver applies, so a stored id threads whether it was
			// written `<a1@x>` or `A1@X`.
			// `In-Reply-To` is a single id; zbateson's IdHeader already strips
			// its angle brackets. `References` is a list and getHeaderValue()
			// yields only its first id, so the whole chain is read from the raw
			// header and the brackets stripped here.
			'inReplyTo' => trim((string)$message->getHeaderValue(name: 'In-Reply-To')),
			'references' => $this->messageIds(message: $message, name: 'References'),
		];
	}//end read()

	/**
	 * Every RFC message id in a header, angle brackets stripped, in order.
	 *
	 * @param IMessage $message The message.
	 * @param string   $name    The header name.
	 *
	 * @return array<int, string> The ids, without their brackets.
	 *
	 * @spec openspec/specs/integration-email/spec.md#requirement-collected-mail-files-carry-their-thread-headers-req-rth-010
	 */
	private function messageIds(IMessage $message, string $name): array {
		$header = $message->getHeader($name);
		if ($header === null) {
			return [];
		}

		$raw = (string)$header->getRawValue();
		if (preg_match_all('/<([^<>\\s]+)>/', $raw, $matches) < 1) {
			return [];
		}

		return array_values($matches[1]);
	}//end messageIds()

	/**
	 * Split an RFC 2822 address-list into individual address tokens.
	 *
	 * Naive comma-split breaks on quoted display names containing commas
	 * (e.g. `"Doe, John" <john@example.com>` parses as two bad tokens).
	 * The walk ({@see AddressListSplitter}) preserves commas inside
	 * double-quoted strings and inside angle-bracketed addresses (the two
	 * contexts where RFC 2822 permits structural characters to appear).
	 *
	 * Backslash-escaped quotes inside quoted strings are honoured.
	 *
	 * @param IMessage $message Parsed message.
	 * @param string   $name    The header: To or Cc.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md
	 */
	private function addressList(IMessage $message, string $name): array {
		// The value getHeaderValue() gives an address header is its FIRST address,
		// so a mail to two people read as a mail to one.
		$header = $message->getHeader($name);
		if ($header instanceof AddressHeader) {
			$emails = array_map(static fn ($address): string => (string)$address->getEmail(), $header->getAddresses());

			return array_values(array_filter($emails, static fn (string $email): bool => $email !== ''));
		}

		return $this->splitAddressList(raw: $message->getHeaderValue(name: $name));
	}//end addressList()

	/**
	 * Split a raw address list into addresses.
	 *
	 * @param string|null $raw The raw header value.
	 *
	 * @return array<int, string>
	 */
	private function splitAddressList(?string $raw): array {
		if ($raw === null || $raw === '') {
			return [];
		}

		return (new EmlHeaderParser())->addresses(raw: $raw);
	}//end splitAddressList()
}//end class
