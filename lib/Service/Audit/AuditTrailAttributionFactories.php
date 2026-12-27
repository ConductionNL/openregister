<?php

/**
 * The attribution and aggregation helpers the audit-trail mapper builds fresh.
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

use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Builds the purpose, token and organisation-context attributions and the
 * aggregation service fresh, typed against their interfaces.
 *
 * AuditTrailCollaborators builds it with new and delegates each factory here,
 * so the Db layer keeps naming the interfaces only.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditTrailAttributionFactories {

	/**
	 * A fresh purpose attribution.
	 *
	 * @param ContainerInterface $container Resolves the request-scoped purpose context.
	 *
	 * @return PurposeAttributionInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function purposeAttribution(ContainerInterface $container): PurposeAttributionInterface {
		return new PurposeAttribution(container: $container);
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
	public function tokenAttribution(ContainerInterface $container): TokenAttributionInterface {
		return new TokenAttribution(container: $container);
	}//end tokenAttribution()
	/**
	 * A fresh organisation-context attribution.
	 *
	 * @return OrganisationContextAttributionInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function organisationContextAttribution(): OrganisationContextAttributionInterface {
		return new OrganisationContextAttribution();
	}//end organisationContextAttribution()
	/**
	 * A fresh audit aggregation service over the given app config.
	 *
	 * @param IAppConfig $appConfig The app config the window is read from.
	 *
	 * @return AuditAggregationServiceInterface
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function aggregation(IAppConfig $appConfig): AuditAggregationServiceInterface {
		return new AuditAggregationService(appConfig: $appConfig);
	}//end aggregation()
}//end class
