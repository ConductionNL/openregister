<?php

/**
 * OpenRegister schema migration domain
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

use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\RenameReferenceWarnings;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;

/**
 * The domain services of the schema migration API.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaMigrationDomain {

	/**
	 * Revalidation engine.
	 *
	 * @var SchemaRevalidatorInterface
	 */
	public readonly SchemaRevalidatorInterface $revalidationService;

	/**
	 * Migration engine.
	 *
	 * @var SchemaMigrationServiceInterface
	 */
	public readonly SchemaMigrationServiceInterface $migrationService;

	/**
	 * Locates a schema's register and reads its stored values.
	 *
	 * @var SchemaObjectReaderInterface
	 */
	public readonly SchemaObjectReaderInterface $objectReader;

	/**
	 * Publishes and previews a property type change.
	 *
	 * @var PropertyConversionServiceInterface|null
	 */
	public readonly ?PropertyConversionServiceInterface $conversions;

	/**
	 * Names what a rename leaves pointing at the old name.
	 *
	 * @var RenameReferenceWarnings|null
	 */
	public readonly ?RenameReferenceWarnings $renameWarnings;

	/**
	 * Bundle the services.
	 *
	 * @param SchemaMigrationRun        $migration  The revalidation, the migration and the object reader.
	 * @param SchemaMigrationConversion $conversion The conversions and the rename warnings.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(SchemaMigrationRun $migration, SchemaMigrationConversion $conversion) {
		$this->revalidationService = $migration->services->revalidationService;
		$this->migrationService    = $migration->services->migrationService;
		$this->objectReader        = $migration->objectReader;
		$this->conversions         = $conversion->conversions;
		$this->renameWarnings      = $conversion->renameWarnings;
	}//end __construct()
}//end class
