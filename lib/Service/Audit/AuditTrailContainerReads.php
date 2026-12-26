<?php

/**
 * The shared services the audit-trail mapper reads from the container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the elevation attribution, the retention resolver, the lifecycle action
 * context and the off-edge marks from the container, exactly as it returns them.
 *
 * AuditTrailCollaborators builds it with new and delegates each read here, so
 * the caller's own instanceof and failure handling stay exactly as they were.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditTrailContainerReads {

	/**
	 * The elevation attribution of the open object-action frame, if it used the row's register, schema and verb.
	 *
	 * Asked through the container like the other ambient frames the mapper
	 * reads: an action run (Processes) answers the Compliance-owned port. When
	 * nothing answers, no elevation is stamped.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param AuditTrail         $row       The audit row being written.
	 *
	 * @return array{elevatedBy: string, triggeredBy: string|null, runAs: string}|null The attribution.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function elevationAttribution(ContainerInterface $container, AuditTrail $row): ?array {
		try {
			return $container->get(ElevationAttributionInterface::class)->attributionFor(row: $row);
		} catch (Throwable) {
			return null;
		}
	}//end elevationAttribution()
	/**
	 * The audit retention resolver, exactly as the container returns it.
	 *
	 * @param ContainerInterface $container The container the mapper holds.
	 *
	 * @return mixed The shared AuditRetentionResolverInterface instance.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function retentionResolverFrom(ContainerInterface $container): mixed {
		return $container->get(AuditRetentionResolver::class);
	}//end retentionResolverFrom()
	/**
	 * The request's lifecycle action context, exactly as the container returns it.
	 *
	 * @param ContainerInterface $container The container the mapper holds.
	 *
	 * @return mixed The shared TransitionInFlightInterface instance (the lifecycle action context).
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function lifecycleActionContextFrom(ContainerInterface $container): mixed {
		return $container->get(TransitionInFlightInterface::class);
	}//end lifecycleActionContextFrom()
	/**
	 * The moves off the declared transitions in flight, read by the audit trail.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return mixed The shared off-edge marks (LifecycleOffEdgeMarksInterface).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function offEdgeMarksFrom(ContainerInterface $container): mixed {
		return $container->get(\OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface::class);
	}//end offEdgeMarksFrom()
}//end class
