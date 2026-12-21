<?php

/**
 * WebhookDelivery — one inbound webhook delivery whose signature a receiver wants checked.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The signature scheme, the raw body and the request headers (kept lower-cased).
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
final class WebhookDelivery {
	/**
	 * GitHub: `X-Hub-Signature-256: sha256=<hex HMAC-SHA256 of the raw body>`.
	 */
	public const SCHEME_GITHUB = 'github-sha256';

	/**
	 * Jira: `X-Hub-Signature: sha256=<hex HMAC-SHA256 of the raw body>`.
	 */
	public const SCHEME_JIRA = 'jira-sha256';

	/**
	 * Tempo: `Tempo-Signature: <hex HMAC-SHA256 of the raw body followed by Tempo-Timestamp>`;
	 * the stored secret may be one string or a JSON object of several shared secrets.
	 */
	public const SCHEME_TEMPO = 'tempo-sha256';

	/**
	 * The request headers, names lower-cased.
	 *
	 * @var array<string, string>
	 */
	private array $headers = [];

	/**
	 * Constructor.
	 *
	 * @param string $scheme  One of the SCHEME_* constants.
	 * @param string $payload The raw request body, exactly as received.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $scheme,
		public readonly string $payload,
	) {
	}//end __construct()

	/**
	 * The same delivery with its request headers (any casing).
	 *
	 * @param array<string, string> $headers The request headers.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function withHeaders(array $headers): self {
		$copy = clone $this;
		$copy->headers = array_change_key_case($headers, CASE_LOWER);

		return $copy;
	}//end withHeaders()

	/**
	 * One request header, trimmed; empty when absent.
	 *
	 * @param string $name The header name (any casing).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function header(string $name): string {
		return trim((string)($this->headers[strtolower($name)] ?? ''));
	}//end header()
}//end class
