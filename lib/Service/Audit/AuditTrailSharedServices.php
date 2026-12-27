<?php

/**
 * AuditTrailSharedServices: the shared services the audit-trail mapper reads, behind their interfaces.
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

use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Hands the audit-trail mapper the shared services it reads on a write.
 *
 * The aggregation service is built with `new` over the app config the mapper
 * holds and handed back typed against its interface. The retention resolver,
 * the lifecycle action context and the off-edge marks are handed back exactly
 * as the container returns them, so the caller's own `instanceof` and failure
 * handling stay as they were. The lifecycle action context is asked for under
 * its Compliance-owned contract, TransitionInFlightInterface; the others under
 * the same container id as before.
 *
 * The per-row attributions stay in AuditTrailCollaborators.
 */
final class AuditTrailSharedServices {

	/**
	 * A fresh audit aggregation service over the given app config.
	 *
	 * @param IAppConfig $appConfig The app config the window is read from.
	 *
	 * @return AuditAggregationServiceInterface
	 */
	public static function aggregation(IAppConfig $appConfig): AuditAggregationServiceInterface {
		return new AuditAggregationService(appConfig: $appConfig);
	}//end aggregation()

	/**
	 * The audit retention resolver, exactly as the container returns it.
	 *
	 * @param ContainerInterface $container The container the mapper holds.
	 *
	 * @return mixed The shared AuditRetentionResolverInterface instance.
	 */
	public static function retentionResolverFrom(ContainerInterface $container): mixed {
		return $container->get(AuditRetentionResolver::class);
	}//end retentionResolverFrom()

	/**
	 * The request's lifecycle action context, exactly as the container returns it.
	 *
	 * @param ContainerInterface $container The container the mapper holds.
	 *
	 * @return mixed The shared TransitionInFlightInterface instance (the lifecycle action context).
	 */
	public static function lifecycleActionContextFrom(ContainerInterface $container): mixed {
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
	public static function offEdgeMarksFrom(ContainerInterface $container): mixed {
		return $container->get(LifecycleOffEdgeMarksInterface::class);
	}//end offEdgeMarksFrom()
}//end class
