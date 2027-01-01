<?php

/**
 * OpenRegister object relations controller services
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
 * The service bundles of the object relations API.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectRelationsMappers $mappers The mappers bundle.
	 * @param ObjectRelationsGraph   $graph   The graph bundle.
	 * @param ObjectRelationsGuards  $guards  The guards bundle.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		public readonly ObjectRelationsMappers $mappers,
		public readonly ObjectRelationsGraph $graph,
		public readonly ObjectRelationsGuards $guards,
	) {
	}//end __construct()

	/**
	 * The doelbinding scope over the guards and the register lookup this bundle holds.
	 *
	 * @return ObjectRelationsPurposeScope The scope.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function purposeScope(): ObjectRelationsPurposeScope {
		return new ObjectRelationsPurposeScope(
			access: $this->guards->access,
			purposeGuard: $this->guards->purposeGuard,
			registerMapper: $this->mappers->registerMapper
		);
	}//end purposeScope()
}//end class
