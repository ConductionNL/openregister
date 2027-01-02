<?php

/**
 * Interface => service map of the merge and survivorship services in the Core area.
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
 * The merge and survivorship part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreMergeBindings {

	/**
	 * The merge and survivorship interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Kernel\Contracts\ObjectMergerInterface::class
			=> \OCA\OpenRegister\Service\Merge\MergeService::class,
		\OCA\OpenRegister\Service\Merge\MasterRecomputeInterface::class
			=> \OCA\OpenRegister\Service\Merge\MasterRecomputeService::class,
		\OCA\OpenRegister\Service\Merge\ReferenceFinderInterface::class
			=> \OCA\OpenRegister\Service\Merge\RelationIndexReferenceFinder::class,
		\OCA\OpenRegister\Service\Merge\ReferenceWriterInterface::class
			=> \OCA\OpenRegister\Service\Merge\SavePathReferenceWriter::class,
		\OCA\OpenRegister\Service\Survivorship\SourceRecordResolverInterface::class
			=> \OCA\OpenRegister\Service\Survivorship\SourceRecordResolver::class,
		\OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidatorInterface::class
			=> \OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidator::class,
		\OCA\OpenRegister\Service\Survivorship\SurvivorshipResolverInterface::class
			=> \OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver::class,
		\OCA\OpenRegister\Service\Survivorship\TrustTierResolverInterface::class
			=> \OCA\OpenRegister\Service\Survivorship\TrustTierResolver::class,
	];
}//end class
