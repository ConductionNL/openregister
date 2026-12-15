<?php

/**
 * GraphQL access services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\GraphQL;

use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;

/**
 * The schema and property authorisation and the audit trail the GraphQL resolvers apply.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 */
final class GraphQLAccessServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectAccessInterface   $permissionHandler The object access check (Core port)
	 * @param PropertyAccessInterface $propertyRbac      The property access check (Core port)
	 * @param AuditReaderInterface    $auditTrailMapper  The audit trail read roles (Core port)
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function __construct(
		public readonly ObjectAccessInterface $permissionHandler,
		public readonly PropertyAccessInterface $propertyRbac,
		public readonly AuditReaderInterface $auditTrailMapper,
	) {
	}//end __construct()
}//end class
