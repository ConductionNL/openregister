<?php

/**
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

use OCA\OpenRegister\Db\FlowRun;
use Psr\Container\ContainerInterface;

/**
 * The graph a run walks: the version it is pinned to, its stream walk and its subject.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunGraph {
	/**
	 * Constructor.
	 *
	 * @param FlowRunStores      $stores    The stream persistence.
	 * @param ContainerInterface $container Lazily resolves the published versions.
	 */
	public function __construct(
		private readonly FlowRunStores $stores,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The pass over the graph the run is pinned to, or null when that version cannot be resolved.
	 *
	 * An unpinned (draft test) run passes the caller's document through.
	 *
	 * @param FlowRunPass $pass The run and the caller's (live) flow document.
	 *
	 * @return FlowRunPass|null The pinned pass.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function pinned(FlowRunPass $pass): ?FlowRunPass {
		$flow = (new FlowPublishedGraph($this->container))->overlayOnto(run: $pass->run, live: $pass->flow);
		if ($flow === null) {
			return null;
		}

		return $pass->withFlow(flow: $flow);
	}//end pinned()

	/**
	 * The stream walk for this pass, or null when the run service was built without stream persistence.
	 *
	 * @param FlowRunPass            $pass    The pass.
	 * @param FlowStreamAdvance|null $advance The branch advance, when this pass advances one stream.
	 *
	 * @return FlowStreamWalk|null The walk.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function streamWalkFor(FlowRunPass $pass, ?FlowStreamAdvance $advance): ?FlowStreamWalk {
		return (new FlowStreamWalkFactory(streams: $this->stores->streams))->walkFor(pass: $pass, advance: $advance);
	}//end streamWalkFor()

	/**
	 * Refresh the subject's own fields on a resumed run's stored items, which hold a
	 * trigger-time snapshot of it.
	 *
	 * @param FlowRun $run     The run.
	 * @param object  $subject The subject as it stands.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function refreshSubject(FlowRun $run, object $subject): void {
		(new FlowRunSubjectRefresh())->refresh(run: $run, subject: $subject);
	}//end refreshSubject()
}//end class
