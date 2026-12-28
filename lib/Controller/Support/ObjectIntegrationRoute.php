<?php

/**
 * OpenRegister object integration route
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The object and the integration an object integration action works on, as its route names them.
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
 */
final class ObjectIntegrationRoute {
	/**
	 * Name the object and the integration of an action.
	 *
	 * @param string $register      Register slug or numeric id.
	 * @param string $schema        Schema slug or numeric id.
	 * @param string $id            Object id as the route gives it (uuid, slug or numeric id).
	 * @param string $integrationId Integration id.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $id,
		public readonly string $integrationId,
	) {
	}//end __construct()

	/**
	 * The object this action works on, as the access guards take it.
	 *
	 * @return ObjectLinkRoute The register, schema and object id.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
	 */
	public function link(): ObjectLinkRoute {
		return new ObjectLinkRoute(register: $this->register, schema: $this->schema, id: $this->id);
	}//end link()
}//end class
