<?php

/**
 * Interface => service map of the relation services in the Core area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The relation part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreRelationBindings {

	/**
	 * The relation interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Relation\LinkExposureInterface::class
			=> \OCA\OpenRegister\Service\Relation\LinkExposure::class,
		\OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface::class
			=> \OCA\OpenRegister\Service\Relation\ObjectRelationService::class,
		\OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface::class
			=> \OCA\OpenRegister\Service\Relation\ObjectTreeService::class,
		\OCA\OpenRegister\Service\Relation\RelationAnnotationValidatorInterface::class
			=> \OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class,
		\OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface::class
			=> \OCA\OpenRegister\Service\Relation\RelationGraphService::class,
		\OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface::class
			=> \OCA\OpenRegister\Service\Relation\RelationTypeResolver::class,
	];
}//end class
