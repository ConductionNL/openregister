<?php

/**
 * RegisterSeedActionProvidersEvent: asks the installed apps for their seed providers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

use OCP\EventDispatcher\Event;

/**
 * Dispatched once per request, the first time a seed provider is looked up;
 * a leaf app's listener adds its provider.
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */
class RegisterSeedActionProvidersEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param SeedActionProviderRegistry $registry The registry being filled.
	 */
	public function __construct(
		private readonly SeedActionProviderRegistry $registry,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Add a provider; a later one with the same id replaces the earlier.
	 *
	 * @param SeedActionProviderInterface $provider The provider.
	 *
	 * @return void
	 */
	public function registerProvider(SeedActionProviderInterface $provider): void {
		$this->registry->register(provider: $provider);
	}//end registerProvider()
}//end class
