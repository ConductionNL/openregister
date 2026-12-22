<?php

/**
 * The Nextcloud services the anonymisation backend selection reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The platform bundle of {@see AnonymisationBackendService}.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final readonly class AnonymisationBackendPlatform {

	/**
	 * Bundle the services.
	 *
	 * @param IAppManager    $appManager    App manager used for ExApp detection.
	 * @param IAppConfig     $appConfig     App configuration store.
	 * @param ICacheFactory  $cacheFactory  Factory for the distributed probe cache.
	 * @param IClientService $clientService HTTP client factory for endpoint probes.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function __construct(
		public IAppManager $appManager,
		public IAppConfig $appConfig,
		public ICacheFactory $cacheFactory,
		public IClientService $clientService,
	) {
	}//end __construct()

	/**
	 * The probe result cache, backed by the distributed cache when one is available.
	 *
	 * @param LoggerInterface $logger Receives the warning when no cache backend exists.
	 *
	 * @return ProbeResultCache The cache of the last probe results.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function probeCache(LoggerInterface $logger): ProbeResultCache {
		$cache = null;
		try {
			$cache = $this->cacheFactory->createDistributed('openregister_anon_probe');
		} catch (Throwable $e) {
			$logger->warning('[AnonymisationBackendService] cache backend unavailable: ' . $e->getMessage());
		}

		return new ProbeResultCache(cache: $cache, appConfig: $this->appConfig);
	}//end probeCache()
}//end class
