<?php

/**
 * OpenRegister ExampleSetStoreParts
 *
 * The helpers ExampleSetStore hands its calls to, built once from the container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The reads, writes, schema lookups, ownership and validation ExampleSetStore hands its calls to.
 *
 * They all share one lazy object service: OpenRegister's object operations are fetched from the
 * container on first use, so the occ command keeps a light DI graph.
 * Split out of ExampleSetStore (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
final class ExampleSetStoreParts {
	/**
	 * Reads rows.
	 *
	 * @var ExampleSetRowReads
	 */
	public readonly ExampleSetRowReads $reads;

	/**
	 * Creates and updates rows.
	 *
	 * @var ExampleSetRowWrites
	 */
	public readonly ExampleSetRowWrites $writes;

	/**
	 * Updates rows.
	 *
	 * @var ExampleSetRowUpdates
	 */
	public readonly ExampleSetRowUpdates $updates;

	/**
	 * Deletes rows.
	 *
	 * @var ExampleSetRowDeletes
	 */
	public readonly ExampleSetRowDeletes $deletes;

	/**
	 * Reads register and schema ids and what a schema lets a write change.
	 *
	 * @var ExampleSetSchemaReads
	 */
	public readonly ExampleSetSchemaReads $schemas;

	/**
	 * Reads and hands over the owner of a stored object.
	 *
	 * @var ExampleSetOwnership
	 */
	public readonly ExampleSetOwnership $ownership;

	/**
	 * Writes one new row, in draft when its data declares a draft.
	 *
	 * @var ExampleSetCreate
	 */
	public readonly ExampleSetCreate $creates;

	/**
	 * Asks the schema's validator about an object.
	 *
	 * @var ExampleSetValidation
	 */
	public readonly ExampleSetValidation $validation;

	/**
	 * Build every part over one lazily fetched object service.
	 *
	 * @param ContainerInterface $container Hands out ObjectOperationsInterface, ObjectValidatorInterface and ObjectGrantsInterface.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		LoggerInterface $logger,
	) {
		$service          = fn (): ?ObjectOperationsInterface => $this->objectService();
		$this->reads      = new ExampleSetRowReads(objectService: $service, logger: $logger);
		$this->writes     = new ExampleSetRowWrites(objectService: $service);
		$this->updates    = new ExampleSetRowUpdates(writes: $this->writes, container: $container);
		$this->deletes    = new ExampleSetRowDeletes(reads: $this->reads, logger: $logger);
		$this->schemas    = new ExampleSetSchemaReads(objectService: $service);
		$this->ownership  = new ExampleSetOwnership(objectService: $service, container: $container);
		$this->creates    = new ExampleSetCreate(writes: $this->writes);
		$this->validation = new ExampleSetValidation(schemas: $this->schemas, container: $container);
	}//end __construct()

	/**
	 * OpenRegister's object operations, or null when they cannot be built.
	 *
	 * @return ObjectOperationsInterface|null
	 */
	private function objectService(): ?ObjectOperationsInterface {
		try {
			$service = $this->container->get(ObjectOperationsInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($service instanceof ObjectOperationsInterface) {
			return $service;
		}

		return null;
	}//end objectService()
}//end class
