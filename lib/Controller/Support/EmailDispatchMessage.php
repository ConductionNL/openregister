<?php

/**
 * OpenRegister e-mail dispatch message
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Integration\Providers\MessageIdMinter;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use OCP\IRequest;

/**
 * Builds the outbound e-mail of a send request and validates its fields.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-e-mail-is-a-channel-of-the-dispatch-leaf
 */
class EmailDispatchMessage {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The send request.
	 */
	public function __construct(private readonly IRequest $request) {
	}//end __construct()

	/**
	 * The message to send with its minted Message-ID, or the sentence naming what is wrong.
	 *
	 * @return array{message: OutboundMessage, messageId: string}|string The built message, or the refusal.
	 */
	public function build(): array|string {
		$composed = $this->composed();
		if (is_string($composed) === true) {
			return $composed;
		}

		$messageId = (new MessageIdMinter())->mint(host: $this->request->getServerHost());
		$message   = new OutboundMessage(
			path: trim((string)$this->request->getParam('path', '')),
			body: $composed,
			headers: [MessageIdMinter::HEADER => $messageId]
		);

		return ['message' => $message, 'messageId' => $messageId];
	}//end build()

	/**
	 * An outbound message for a path, body and headers.
	 *
	 * @param string                         $path  The send path.
	 * @param array{body: array<mixed>, headers: array<string,string>} $parts The vendor-shaped body and the request headers.
	 *
	 * @return OutboundMessage
	 */
	public function outbound(string $path, array $parts): OutboundMessage {
		return new OutboundMessage(path: $path, body: $parts['body'], headers: $parts['headers']);
	}//end outbound()

	/**
	 * The e-mail body the source receives, or the sentence naming what is wrong.
	 *
	 * @return array<string,mixed>|string `{to: [...], subject, text, html?, replyTo?}`, or the refusal.
	 */
	private function composed(): array|string {
		$to = $this->addresses(value: $this->request->getParam('to', null));
		if ($to === null) {
			return 'to must be an e-mail address or a list of them';
		}

		$body = $this->withRequiredText(body: ['to' => $to]);
		if (is_string($body) === true) {
			return $body;
		}

		$body = $this->withHtml(body: $body, html: $this->request->getParam('html', null));

		return $this->withReplyTo(body: $body, replyTo: $this->request->getParam('replyTo', null));
	}//end composed()

	/**
	 * The body with its subject and text, or the sentence naming the first one missing.
	 *
	 * @param array<string,mixed> $body The body so far.
	 *
	 * @return array<string,mixed>|string
	 */
	private function withRequiredText(array $body): array|string {
		foreach (['subject', 'text'] as $field) {
			$value = $this->request->getParam($field, null);
			if (is_string($value) === false || trim($value) === '') {
				return $field . ' is required';
			}

			$body[$field] = $value;
		}

		return $body;
	}//end withRequiredText()

	/**
	 * The body with its HTML alternative when a non-blank one is given.
	 *
	 * @param array<string,mixed> $body The body so far.
	 * @param mixed               $html The `html` parameter.
	 *
	 * @return array<string,mixed>
	 */
	private function withHtml(array $body, mixed $html): array {
		if (is_string($html) === true && trim($html) !== '') {
			$body['html'] = $html;
		}

		return $body;
	}//end withHtml()

	/**
	 * The body with its reply-to address when one is given, or the sentence when it is not an address.
	 *
	 * @param array<string,mixed> $body    The body so far.
	 * @param mixed               $replyTo The `replyTo` parameter.
	 *
	 * @return array<string,mixed>|string
	 */
	private function withReplyTo(array $body, mixed $replyTo): array|string {
		if ($replyTo === null || $replyTo === '') {
			return $body;
		}

		if (self::isAddress(value: $replyTo) === false) {
			return 'replyTo must be an e-mail address';
		}

		$body['replyTo'] = trim($replyTo);

		return $body;
	}//end withReplyTo()

	/**
	 * One address or a list of them, each a valid address; null when any is not.
	 *
	 * @param mixed $value The `to` parameter.
	 *
	 * @return array<int,string>|null The addresses, or null.
	 */
	private function addresses(mixed $value): ?array {
		if (is_string($value) === true) {
			$value = [$value];
		}

		if (is_array($value) === false || $value === []) {
			return null;
		}

		return self::validAddresses(values: $value);
	}//end addresses()

	/**
	 * Every value trimmed, when each is a valid address; null when any is not.
	 *
	 * @param array<mixed> $values The candidate addresses.
	 *
	 * @return array<int,string>|null The addresses, or null.
	 */
	private static function validAddresses(array $values): ?array {
		$addresses = [];
		foreach ($values as $address) {
			if (self::isAddress(value: $address) === false) {
				return null;
			}

			$addresses[] = trim($address);
		}

		return $addresses;
	}//end validAddresses()

	/**
	 * Whether a value is a string holding one valid e-mail address, ignoring surrounding space.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true string $value
	 */
	private static function isAddress(mixed $value): bool {
		return is_string($value) === true && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
	}//end isAddress()
}//end class
