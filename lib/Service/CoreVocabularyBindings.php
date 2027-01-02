<?php

/**
 * Interface => service map of the vocabulary services in the Core area.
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
 * The vocabulary part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreVocabularyBindings {

	/**
	 * The vocabulary interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilder::class,
		\OCA\OpenRegister\Service\Vocabulary\CodedValueGuardInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\CodedValueGuard::class,
		\OCA\OpenRegister\Service\Vocabulary\ConceptDeleteGuardInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\ConceptDeleteGuard::class,
		\OCA\OpenRegister\Service\Vocabulary\ConceptRepositoryInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\ConceptRepository::class,
		\OCA\OpenRegister\Service\Vocabulary\ConceptShapeGuardInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\ConceptShapeGuard::class,
		\OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface::class
			=> \OCA\OpenRegister\Service\Vocabulary\VocabularyLabels::class,
	];
}//end class
