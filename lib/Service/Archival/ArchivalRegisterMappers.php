<?php

/**
 * OpenRegister archival register mappers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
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

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;

/**
 * The register, schema and object mappers the archival services read the selection list and the retained records through.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class ArchivalRegisterMappers {
	/**
	 * Register lookups.
	 *
	 * @var RegisterMapperInterface
	 */
	public readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema lookups.
	 *
	 * @var SchemaMapperInterface
	 */
	public readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Read the register and schema mappers off the schema catalog; keep the object reader and writer.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog      The register and schema mappers.
	 * @param ObjectReaderInterface  $objectReader Object reads.
	 * @param ObjectWriterInterface  $objectWriter Object writes.
	 */
	public function __construct(
		RegisterSchemaCatalogInterface $catalog,
		public readonly ObjectReaderInterface $objectReader,
		public readonly ObjectWriterInterface $objectWriter,
	) {
		$this->registerMapper = $catalog->registers();
		$this->schemaMapper = $catalog->schemas();
	}//end __construct()
}//end class
