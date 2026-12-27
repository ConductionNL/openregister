<?php

/**
 * AuditTrailCollaborators: the audit helpers the audit-trail mapper builds, behind their interfaces.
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
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Builds the helpers the audit-trail mapper runs on every row it writes.
 *
 * The mapper lives in the Db layer and builds these with `new` from the
 * container and app config it already holds. This class does exactly that and
 * hands the instance back typed against its interface, so the Db layer names
 * the interface and never the class that implements it. The elevation frame
 * is static request state; its read is delegated unchanged. The shared
 * services the mapper looks up are handed back as the container returns them,
 * so the caller's own `instanceof` and failure handling stay exactly as they
 * were. The lifecycle action context is asked for under its Compliance-owned
 * contract, TransitionInFlightInterface, which the lifecycle binds to the same
 * shared instance; the others under the same container id as before.
 *
 * Types only: what is attributed, merged or recorded stays with the caller.
 *
 * The fresh builds sit in AuditTrailAttributionFactories and the container
 * reads in AuditTrailContainerReads; both are built here with new.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditTrailCollaborators {

	/**
	 * A fresh purpose attribution.
	 *
	 * @param ContainerInterface $container Resolves the request-scoped purpose context.
	 *
	 * @return PurposeAttributionInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public static function purposeAttribution(ContainerInterface $container): PurposeAttributionInterface {
		return (new AuditTrailAttributionFactories())->purposeAttribution(container: $container);
	}//end purposeAttribution()

	/**
	 * A fresh token attribution.
	 *
	 * @param ContainerInterface $container Resolves the request-scoped token context.
	 *
	 * @return TokenAttributionInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public static function tokenAttribution(ContainerInterface $container): TokenAttributionInterface {
		return (new AuditTrailAttributionFactories())->tokenAttribution(container: $container);
	}//end tokenAttribution()

	/**
	 * A fresh organisation-context attribution.
	 *
	 * @return OrganisationContextAttributionInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public static function organisationContextAttribution(): OrganisationContextAttributionInterface {
		return (new AuditTrailAttributionFactories())->organisationContextAttribution();
	}//end organisationContextAttribution()

	/**
	 * The acting-agent attribution of the open MCP agent frame.
	 *
	 * @return ActingAgentAttribution
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public static function actingAgentAttribution(): ActingAgentAttribution {
		return new ActingAgentAttribution();
	}//end actingAgentAttribution()

	/**
	 * A fresh audit aggregation service over the given app config.
	 *
	 * @param IAppConfig $appConfig The app config the window is read from.
	 *
	 * @return AuditAggregationServiceInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public static function aggregation(IAppConfig $appConfig): AuditAggregationServiceInterface {
		return (new AuditTrailAttributionFactories())->aggregation(appConfig: $appConfig);
	}//end aggregation()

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
	public static function elevationAttribution(ContainerInterface $container, AuditTrail $row): ?array {
		return (new AuditTrailContainerReads())->elevationAttribution(container: $container, row: $row);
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
	public static function retentionResolverFrom(ContainerInterface $container): mixed {
		return (new AuditTrailContainerReads())->retentionResolverFrom(container: $container);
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
	public static function lifecycleActionContextFrom(ContainerInterface $container): mixed {
		return (new AuditTrailContainerReads())->lifecycleActionContextFrom(container: $container);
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
		return (new AuditTrailContainerReads())->offEdgeMarksFrom(container: $container);
	}//end offEdgeMarksFrom()
}//end class
