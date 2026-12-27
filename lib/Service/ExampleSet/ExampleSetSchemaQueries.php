<?php

/**
 * OpenRegister Example Set Schema Queries
 *
 * Schema facts, owners and validation of the example-set loader.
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

use Psr\Container\ContainerInterface;

/**
 * Schema facts, owners and validation of the example-set loader.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
class ExampleSetSchemaQueries {
	/**
	 * Schema facts: text properties, write rules, ids.
	 *
	 * @var ExampleSetSchemaFacts
	 */
	public readonly ExampleSetSchemaFacts $facts;

	/**
	 * Owners of stored objects.
	 *
	 * @var ExampleSetOwnership
	 */
	public readonly ExampleSetOwnership $ownership;

	/**
	 * Validates objects against their schema.
	 *
	 * @var ExampleSetRefusals
	 */
	public readonly ExampleSetRefusals $refusals;

	/**
	 * Constructor.
	 *
	 * @param \Closure           $service   Gives the object service, or null when it cannot be built.
	 * @param ContainerInterface $container Hands out ValidateObject and the Core ObjectOwnershipInterface.
	 *
	 * @return void
	 */
	public function __construct(\Closure $service, ContainerInterface $container) {
		$this->facts     = new ExampleSetSchemaFacts(service: $service);
		$this->ownership = new ExampleSetOwnership(service: $service, container: $container);
		$this->refusals  = new ExampleSetRefusals(schemaId: $this->facts->schemaId(...), container: $container);
	}//end __construct()
}//end class
