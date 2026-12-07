<?php

/**
 * OpenRegister breaker keys
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Resilience
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

/**
 * The key format of every dependency breaker, in one stateless place.
 *
 * Callers that only need a key (the HTTP client, the webhook sender, the LLM
 * port) build it here instead of reaching into the breaker registry, which
 * holds the shared breaker, its cache and its configuration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerKeys {

	/**
	 * The breaker key for an outbound HTTP host, or a call site's named dependency.
	 *
	 * @param string $hostOrName The host, or the `openregister_dependency` the call site named.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public static function outboundKey(string $hostOrName): string {
		return 'outbound:' . strtolower(trim($hostOrName));
	}//end outboundKey()

	/**
	 * The breaker key for a webhook receiver host.
	 *
	 * @param string $host The receiver host.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public static function webhookKey(string $host): string {
		return 'webhook:' . strtolower(trim($host));
	}//end webhookKey()

	/**
	 * The breaker key for an outside database source.
	 *
	 * @param string|int $sourceId The source id.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public static function sourceKey(string|int $sourceId): string {
		return 'source:' . (string) $sourceId;
	}//end sourceKey()

	/**
	 * The breaker key for the LLM provider.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public static function llmKey(): string {
		return 'llm';
	}//end llmKey()

	/**
	 * The dependency class of a breaker key: the part before the first colon.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return string One of `database`, `llm`, `source`, `outbound`, `webhook`, or the bare key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public static function classOf(string $key): string {
		return explode(':', $key, 2)[0];
	}//end classOf()
}//end class
