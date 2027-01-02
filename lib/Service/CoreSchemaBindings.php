<?php

/**
 * Interface => service map of the schema services in the Core area.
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
 * The schema part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreSchemaBindings {

	/**
	 * The schema interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface::class
			=> \OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaChangelogRecorder::class,
		\OCA\OpenRegister\Kernel\Contracts\PortalPropertyPolicyInterface::class
			=> \OCA\OpenRegister\Service\Schemas\PortalPropertyPolicy::class,
		\OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface::class
			=> \OCA\OpenRegister\Service\Schema\PropertyConversionService::class,
		\OCA\OpenRegister\Service\Schema\SchemaBatchMigratorInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaMigrationService::class,
		\OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaMigrationService::class,
		\OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaObjectReader::class,
		\OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaRevalidationService::class,
		\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclarationInterface::class
			=> \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class,
		\OCA\OpenRegister\Service\Schemas\ExtendingFormValidatorInterface::class
			=> \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class,
		\OCA\OpenRegister\Service\Schemas\FacetResultCacheClearerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FacetResultCacheClearerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer::class,
		\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class,
		\OCA\OpenRegister\Service\Schemas\PropertyVocabularyInterface::class
			=> \OCA\OpenRegister\Service\Schemas\PropertyVocabulary::class,
		\OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface::class
			=> \OCA\OpenRegister\Service\Schemas\ReferenceOptionsReader::class,
		\OCA\OpenRegister\Service\Schemas\SchemaCacheHandlerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\SchemaCacheHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaCacheHandlerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\SchemaCacheHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SemanticRoleHandlerInterface::class
			=> \OCA\OpenRegister\Service\Schemas\SemanticRoleHandler::class,
		\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluatorInterface::class
			=> \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface::class
			=> \OCA\OpenRegister\Service\Schema\SchemaEvolution::class,
	];
}//end class
