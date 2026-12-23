<?php

/**
 * Resolves an export collaborator from the container, logging and refusing one that cannot be had.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The container and logger an object export resolves its services through.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportServiceLookup {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the right service, the recorders and the public export.
	 * @param LoggerInterface    $logger    Logs an unresolvable collaborator.
	 */
	public function __construct(
		public readonly ContainerInterface $container,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The service of this class, or null (logged) when the container cannot give one.
	 *
	 * @param string $class   The class to resolve.
	 * @param string $failure The log line when it cannot be resolved.
	 *
	 * @return object|null The service, or null.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function find(string $class, string $failure): ?object {
		try {
			$service = $this->container->get($class);
		} catch (Throwable $e) {
			$this->logger->error(message: $failure, context: ['error' => $e->getMessage()]);
			return null;
		}

		if (($service instanceof $class) === false) {
			return null;
		}

		return $service;
	}//end find()
}//end class
