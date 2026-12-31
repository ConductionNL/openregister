<?php

/**
 * The collaborators a declared-flow import works with.
 *
 * Built once per import from the logger and the container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Bundles the factory, publisher and rights check of a declared-flow import.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class DeclaredFlowParts {
	/**
	 * Builds the flow entity.
	 *
	 * @var DeclaredFlowFactory
	 */
	public readonly DeclaredFlowFactory $factory;

	/**
	 * Publishes the flow versions.
	 *
	 * @var DeclaredFlowPublisher
	 */
	public readonly DeclaredFlowPublisher $publisher;

	/**
	 * Holds the graph to the node rights.
	 *
	 * @var DeclaredFlowRights
	 */
	public readonly DeclaredFlowRights $rights;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface         $logger    Records what was imported, and what could not be.
	 * @param ContainerInterface|null $container Resolves the organisation, version service and rights guard.
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		?ContainerInterface $container = null,
	) {
		$this->factory = new DeclaredFlowFactory(logger: $logger, container: $container);
		$this->publisher = new DeclaredFlowPublisher(logger: $logger, container: $container);
		$this->rights = new DeclaredFlowRights(container: $container);

	}//end __construct()
}//end class
