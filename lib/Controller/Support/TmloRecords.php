<?php

/**
 * OpenRegister tmlo records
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolvers;
use OCA\OpenRegister\Kernel\Contracts\Core\TmloServiceInterface;

/**
 * Services of the tmlo API.
 *
 * @spec openspec/changes/retrofit-2026-05-24-tmlo-metadata/tasks.md#task-1
 */
final class TmloRecords {
	/**
	 * The register-scoped schema lookup over the two mappers below.
	 *
	 * Built here rather than injected: it is a stateless collaborator over the
	 * register and schema mappers this bag already holds, so every unit test that
	 * mocks those two mappers keeps exercising the real resolution path. The
	 * controller reads it through the Core schema lookup port.
	 *
	 * @var SchemaLookupInterface
	 */
	public readonly SchemaLookupInterface $schemaLookup;

	/**
	 * Bundle the services.
	 *
	 * @param RegisterMapperInterface $registerMapper Register mapper
	 * @param SchemaMapperInterface   $schemaMapper   Schema mapper
	 * @param TmloServiceInterface    $tmloService    TMLO metadata service
	 * @param ObjectOperationsInterface  $objectService  Object service for querying objects
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-tmlo-metadata/tasks.md#task-1
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registerMapper,
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly TmloServiceInterface $tmloService,
		public readonly ObjectOperationsInterface $objectService,
	) {
		$this->schemaLookup = RegisterScopedSchemaResolvers::over(registerMapper: $registerMapper, schemaMapper: $schemaMapper);
	}//end __construct()
}//end class
