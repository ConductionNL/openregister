<?php

/**
 * AuditTrailCollaborators: the per-row attributions the audit-trail mapper builds, behind their interfaces.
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
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Builds the helpers the audit-trail mapper runs on every row it writes.
 *
 * The mapper lives in the Db layer and builds these with `new` from the
 * container it already holds. This class does exactly that and hands the
 * instance back typed against its interface, so the Db layer names the
 * interface and never the class that implements it. The elevation frame is
 * asked through the container; its read is delegated unchanged. The shared
 * services the mapper reads (aggregation, retention, lifecycle context and
 * off-edge marks) are handed out by AuditTrailSharedServices.
 *
 * Types only: what is attributed, merged or recorded stays with the caller.
 */
final class AuditTrailCollaborators {

	/**
	 * A fresh purpose attribution.
	 *
	 * @param ContainerInterface $container Resolves the request-scoped purpose context.
	 *
	 * @return PurposeAttributionInterface
	 */
	public static function purposeAttribution(ContainerInterface $container): PurposeAttributionInterface {
		return new PurposeAttribution(container: $container);
	}//end purposeAttribution()

	/**
	 * A fresh token attribution.
	 *
	 * @param ContainerInterface $container Resolves the request-scoped token context.
	 *
	 * @return TokenAttributionInterface
	 */
	public static function tokenAttribution(ContainerInterface $container): TokenAttributionInterface {
		return new TokenAttribution(container: $container);
	}//end tokenAttribution()

	/**
	 * A fresh organisation-context attribution.
	 *
	 * @return OrganisationContextAttributionInterface
	 */
	public static function organisationContextAttribution(): OrganisationContextAttributionInterface {
		return new OrganisationContextAttribution();
	}//end organisationContextAttribution()

	/**
	 * The acting-agent attribution of the open MCP agent frame.
	 *
	 * @return ActingAgentAttribution
	 */
	public static function actingAgentAttribution(): ActingAgentAttribution {
		return new ActingAgentAttribution();
	}//end actingAgentAttribution()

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
	 */
	public static function elevationAttribution(ContainerInterface $container, AuditTrail $row): ?array {
		try {
			return $container->get(ElevationAttributionInterface::class)->attributionFor(row: $row);
		} catch (Throwable) {
			return null;
		}
	}//end elevationAttribution()
}//end class
