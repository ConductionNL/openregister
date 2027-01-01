<?php

/**
 * OpenRegister DependencyBreaker
 *
 * The dependency breakers behind the Kernel breaker port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;

/**
 * Answers the Kernel breaker port with this request's shared breaker.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class DependencyBreaker implements DependencyBreakerInterface {

	/**
	 * Constructor.
	 *
	 * @param BreakerRegistry $breakers The breaker registry.
	 */
	public function __construct(
		private readonly BreakerRegistry $breakers,
	) {
	}//end __construct()

	/**
	 * Let a call through the key's breaker, or refuse it while the breaker is open.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 */
	#[\Override]
	public function allow(string $key): void {
		$this->breakers->breaker()->allow(key: $key);
	}//end allow()

	/**
	 * Make one call through the key's breaker and count its outcome.
	 *
	 * @param string   $key  The breaker key.
	 * @param callable $call Makes the call.
	 *
	 * @return mixed What the call returned.
	 */
	#[\Override]
	public function call(string $key, callable $call): mixed {
		return $this->breakers->breaker()->call(key: $key, call: $call);
	}//end call()

	/**
	 * Count a successful call for the key.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 */
	#[\Override]
	public function recordSuccess(string $key): void {
		$this->breakers->breaker()->recordSuccess(key: $key);
	}//end recordSuccess()

	/**
	 * Count a failed call for the key.
	 *
	 * @param string   $key        The breaker key.
	 * @param int|null $retryAfter Seconds the dependency asked us to wait, when it said.
	 *
	 * @return void
	 */
	#[\Override]
	public function recordFailure(string $key, ?int $retryAfter = null): void {
		$this->breakers->breaker()->recordFailure(key: $key, retryAfter: $retryAfter);
	}//end recordFailure()

	/**
	 * The breaker key of the language model dependency.
	 *
	 * @return string The key.
	 */
	#[\Override]
	public function llmKey(): string {
		return BreakerKeys::llmKey();
	}//end llmKey()

	/**
	 * The breaker key of one webhook host.
	 *
	 * @param string $host The host.
	 *
	 * @return string The key.
	 */
	#[\Override]
	public function webhookKey(string $host): string {
		return BreakerKeys::webhookKey(host: $host);
	}//end webhookKey()

	/**
	 * The breaker key of one source.
	 *
	 * @param string|int $sourceId The source id.
	 *
	 * @return string The key.
	 */
	#[\Override]
	public function sourceKey(string|int $sourceId): string {
		return BreakerKeys::sourceKey(sourceId: $sourceId);
	}//end sourceKey()
}//end class
