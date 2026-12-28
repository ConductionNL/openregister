<?php

/**
 * ObjectSourceProviderLoader: adds a component's object-source providers to the registry on its first read.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderLoaderInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Installs a registry loader; a provider that cannot be resolved is logged and skipped.
 */
final class ObjectSourceProviderLoader implements ObjectSourceProviderLoaderInterface {

	/**
	 * @param ObjectSourceRegistry $registry  The shared object source registry.
	 * @param ContainerInterface   $container Resolves each provider class.
	 * @param LoggerInterface      $logger    Receives the warning for a provider that cannot be resolved.
	 */
	public function __construct(
		private readonly ObjectSourceRegistry $registry,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Add providers, resolved by class from the container, when the registry is first read.
	 *
	 * @param list<class-string> $providerClasses The provider classes, in order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function addProviders(array $providerClasses): void {
		$this->registry->addLoader(
			function (ObjectSourceRegistry $registry) use ($providerClasses): void {
				foreach ($providerClasses as $providerClass) {
					try {
						$registry->addProvider($this->container->get($providerClass));
					} catch (\Throwable $e) {
						$this->logger->warning('[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
					}
				}
			}
		);
	}//end addProviders()
}//end class
