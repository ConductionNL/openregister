<?php

/**
 * OpenRegister WebhookResponseBodyPreview
 *
 * The log-safe preview of a webhook target's response body.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use Closure;

/**
 * Truncates a response body for log context, and redacts it entirely when the
 * webhook target is on an internal or private network.
 *
 * The persisted `WebhookLog.responseBody` is capped separately (1 MB, by the
 * delivery recorder). This shorter cap applies only to log lines, because they
 * flow into shared aggregation and should not carry full bodies. A body from a
 * private host is never echoed, so the log cannot become an SSRF
 * exfiltration channel.
 *
 * @spec openspec/specs/webhooks/spec.md
 */
final class WebhookResponseBodyPreview {

	/**
	 * Maximum response body length kept in structured log context, in bytes (1 KB).
	 */
	public const PREVIEW_BYTES = 1024;

	/**
	 * What a body from a private host is replaced with.
	 */
	public const REDACTED = '[redacted: webhook target is on an internal/private network]';

	/**
	 * Constructor.
	 *
	 * @param Closure $isPrivateHost (string $host): bool, whether a lower-cased host is internal or private.
	 */
	public function __construct(
		private readonly Closure $isPrivateHost,
	) {
	}//end __construct()

	/**
	 * The preview of a response body for log context.
	 *
	 * @param string $body Raw response body.
	 * @param string $url  Webhook target URL, for the private-host check.
	 *
	 * @return string The body, truncated with a marker past the cap, or the redaction for a private host.
	 *
	 * @spec openspec/specs/webhooks/spec.md
	 */
	public function preview(string $body, string $url): string {
		$parsedHost = parse_url($url, PHP_URL_HOST);
		if (is_string($parsedHost) === false) {
			$parsedHost = '';
		}

		$host = strtolower($parsedHost);
		if ($host !== '' && ($this->isPrivateHost)($host) === true) {
			return self::REDACTED;
		}

		if (strlen($body) <= self::PREVIEW_BYTES) {
			return $body;
		}

		return substr($body, 0, self::PREVIEW_BYTES).'... [truncated]';
	}//end preview()
}//end class
