<?php

/**
 * OasIssueLog: writes a generated document's validation issues to the log
 * once per distinct set of issues, not on every request.
 *
 * Every OAS request validates the document it builds and logs each issue it
 * finds. An unchanged install builds the same document, so it found the same
 * issues again and wrote them all again: on a fleet install (28 registers,
 * 238 schemas) ~4,600 warnings, ~70 ms and ~1 MB of nextcloud.log per call,
 * mostly the same declared NLGov deviations. The issues are logged as before,
 * each via warning() (or error()) with its path and code, the first time a
 * set is found; the same set found again within the hour is not written
 * again. A change to the document that changes its issues logs them again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Logs a validation report's issues, once per distinct set within the hour.
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
 */
class OasIssueLog {
	/**
	 * Distributed cache prefix.
	 */
	private const CACHE_PREFIX = 'openregister_oas_issues_logged';

	/**
	 * How long a logged set is not written again (seconds).
	 */
	private const TTL = 3600;

	/**
	 * The distributed cache, once looked up; false when there is none.
	 *
	 * @var ICache|false|null
	 */
	private ICache|false|null $cache = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory|null $cacheFactory Distributed cache; without one every set is logged every time.
	 */
	public function __construct(
		private readonly ?ICacheFactory $cacheFactory = null,
	) {
	}//end __construct()

	/**
	 * Log every issue of the set, unless the same set was logged within the hour.
	 *
	 * @param LoggerInterface                                                              $logger The logger.
	 * @param array<int, array{severity: string, message: string, path: string, code: string}> $issues The issues.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	public function log(LoggerInterface $logger, array $issues): void {
		if ($issues === []) {
			return;
		}

		$cache = $this->cache();
		if ($cache === null) {
			$this->write(logger: $logger, issues: $issues);
			return;
		}

		$this->logOnce(logger: $logger, cache: $cache, issues: $issues);
	}//end log()

	/**
	 * Log the set through the cache: skip it when the same set was logged within the hour, else write and mark it.
	 *
	 * @param LoggerInterface                                                              $logger The logger.
	 * @param ICache                                                                       $cache  The cache.
	 * @param array<int, array{severity: string, message: string, path: string, code: string}> $issues The issues.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function logOnce(LoggerInterface $logger, ICache $cache, array $issues): void {
		$key = hash('xxh128', (string)json_encode(array_values($issues)));
		if ($this->wasLogged(cache: $cache, key: $key) === true) {
			return;
		}

		$this->write(logger: $logger, issues: $issues);
		$this->markLogged(cache: $cache, key: $key);
	}//end logOnce()

	/**
	 * Write each issue at its severity: error() for errors, warning() for the rest.
	 *
	 * @param LoggerInterface                                                              $logger The logger.
	 * @param array<int, array{severity: string, message: string, path: string, code: string}> $issues The issues.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function write(LoggerInterface $logger, array $issues): void {
		foreach ($issues as $issue) {
			$context = ['path' => $issue['path'], 'code' => $issue['code']];
			if ($issue['severity'] === OasValidationReport::SEVERITY_ERROR) {
				$logger->error('OAS validation: '.$issue['message'], $context);
				continue;
			}

			$logger->warning('OAS validation: '.$issue['message'], $context);
		}
	}//end write()

	/**
	 * Whether this set was logged within the hour; an unreadable cache says no.
	 *
	 * @param ICache $cache The cache.
	 * @param string $key   The set's hash.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function wasLogged(ICache $cache, string $key): bool {
		try {
			return $cache->get($key) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end wasLogged()

	/**
	 * Remember that this set was logged; a failing cache only means it is logged again.
	 *
	 * @param ICache $cache The cache.
	 * @param string $key   The set's hash.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function markLogged(ICache $cache, string $key): void {
		try {
			$cache->set($key, 1, self::TTL);
		} catch (Throwable) {
			// Not remembered: the next request logs the set again.
		}
	}//end markLogged()

	/**
	 * The distributed cache, or null when none is configured.
	 *
	 * @return ICache|null
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function cache(): ?ICache {
		if ($this->cache === null) {
			$this->cache = $this->lookUpCache();
		}

		if ($this->cache === false) {
			return null;
		}

		return $this->cache;
	}//end cache()

	/**
	 * The distributed cache from the factory, or false when there is no available one.
	 *
	 * @return ICache|false
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	private function lookUpCache(): ICache|false {
		if ($this->cacheFactory === null || $this->cacheFactory->isAvailable() === false) {
			return false;
		}

		return $this->cacheFactory->createDistributed(self::CACHE_PREFIX);
	}//end lookUpCache()
}//end class
