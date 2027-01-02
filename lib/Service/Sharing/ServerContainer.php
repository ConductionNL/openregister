<?php

/**
 * A PSR-11 view of the Nextcloud server container.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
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
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCP\Server;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Resolves services from the Nextcloud server container at call time.
 *
 * @spec openspec/specs/integration-shares/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) \OCP\Server::get() is the Nextcloud-prescribed static
 * entry to the server container, and this class is that container handed to a collaborator.
 */
final class ServerContainer implements ContainerInterface {

	/**
	 * Resolve a service from the Nextcloud server container.
	 *
	 * @param string $id Service id.
	 *
	 * @return object
	 *
	 * @spec exclude Plumbing: PSR-11 adapter method around Server::get(); no standalone behavioral contract.
	 */
	#[\Override]
	public function get(string $id): object {
		// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- PSR-11 adapter shim: this IS the container being handed to a collaborator, so there is no container to inject into it.
		return Server::get($id);
	}//end get()

	/**
	 * Whether the Nextcloud server container can resolve a service.
	 *
	 * @param string $id Service id.
	 *
	 * @return bool
	 *
	 * @spec exclude Plumbing: PSR-11 adapter method around Server::get(); no standalone behavioral contract.
	 */
	#[\Override]
	public function has(string $id): bool {
		try {
			// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- PSR-11 adapter shim: this IS the container being handed to a collaborator, so there is no container to inject into it.
			Server::get($id);
			return true;
		} catch (Throwable $e) {
			return false;
		}
	}//end has()
}//end class
