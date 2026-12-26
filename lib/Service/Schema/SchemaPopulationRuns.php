<?php

/**
 * The run ledger and the object population of one schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;

/**
 * What a run over a schema's objects reads and records: the run and its
 * per-object entries, the schema, and the objects of the population.
 *
 * Shared by the revalidation and migration passes and the versioning reads of
 * the latest run (ADR-011 Rule 4).
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaPopulationRuns {
	/**
	 * The object service, once resolved.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Bundle the run ledger and the population source.
	 *
	 * The object service is resolved on first use when a container is given:
	 * every schema endpoint builds this bundle through SchemaVersioningService
	 * (SchemasController), and building the object service is ~10 ms of
	 * construction that only a revalidation, migration or slug-rename count
	 * reads.
	 *
	 * @param SchemaRunMapperInterface                     $runMapper      Run persistence.
	 * @param SchemaRunEntryMapperInterface                $runEntryMapper Per-object run entries.
	 * @param SchemaMapperInterface                        $schemaMapper   Schema lookup.
	 * @param ObjectOperationsInterface|ContainerInterface $objectSource   The object read/save pipeline, or the container that resolves it on first use.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly SchemaRunMapperInterface $runMapper,
		public readonly SchemaRunEntryMapperInterface $runEntryMapper,
		public readonly SchemaMapperInterface $schemaMapper,
		private readonly ObjectOperationsInterface|ContainerInterface $objectSource,
	) {
	}//end __construct()

	/**
	 * Bundle the run ledger and the population source from the container.
	 *
	 * @param ContainerInterface $container The container that holds the ledger and resolves the object service on first use.
	 *
	 * @return self The bundle.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public static function fromContainer(ContainerInterface $container): self {
		return new self(
			runMapper: $container->get(SchemaRunMapperInterface::class),
			runEntryMapper: $container->get(SchemaRunEntryMapperInterface::class),
			schemaMapper: $container->get(SchemaMapperInterface::class),
			objectSource: $container
		);
	}//end fromContainer()

	/**
	 * The object read/save pipeline over the population.
	 *
	 * @return ObjectOperationsInterface The object service.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function objects(): ObjectOperationsInterface {
		if ($this->objectService !== null) {
			return $this->objectService;
		}

		if ($this->objectSource instanceof ObjectOperationsInterface) {
			$this->objectService = $this->objectSource;
			return $this->objectService;
		}

		$this->objectService = $this->objectSource->get(ObjectOperationsInterface::class);
		return $this->objectService;
	}//end objects()
}//end class
