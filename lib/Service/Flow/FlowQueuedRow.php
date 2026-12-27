<?php

/**
 * Builds the row of a flow run about to be queued.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The row of a run about to be queued: its attribution, pinned version,
 * credential identity and debug items, read off the flow.
 *
 * Split from {@see FlowRunService}.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowQueuedRow {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazily resolves the flow mapper.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The row of a run about to be queued.
	 *
	 * @param string               $flowId      The flow.
	 * @param FlowRunQueueOptions  $options     The queue request.
	 * @param array<string, mixed> $attribution The resolved attribution.
	 * @param mixed                $version     The pinned published version, or null.
	 *
	 * @return FlowRun The unsaved run.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowCredentialIdentity::resolve is a pure resolver.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function build(string $flowId, FlowRunQueueOptions $options, array $attribution, mixed $version): FlowRun {
		$flow     = $this->flowFor(flowId: $flowId);
		$identity = FlowCredentialIdentity::resolve(flow: $flow, runAs: $attribution['user']);
		$row      = new FlowRunRow(attribution: $attribution, version: $version, credentialIdentity: $identity);

		return $row->build(flowId: $flowId, options: (new FlowRunDebugItems())->options(options: $options, flow: $flow));
	}//end build()

	/**
	 * The flow a run is queued for, or null when it cannot be read.
	 *
	 * Null falls back to the `runner` identity, which is today's behaviour.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return Flow|null
	 */
	private function flowFor(string $flowId): ?Flow {
		try {
			$flow = $this->container->get(FlowMapperInterface::class)->findByUuid($flowId);
		} catch (Throwable $e) {
			return null;
		}

		if ($flow instanceof Flow) {
			return $flow;
		}

		return null;
	}//end flowFor()
}//end class
