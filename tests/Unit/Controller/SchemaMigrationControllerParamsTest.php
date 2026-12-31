<?php

/**
 * SchemaMigrationInput: the proposed definition and the run options taken from the request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationInput;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Two request readers, driven on a controller holding only its request.
 */
#[CoversClass(\OCA\OpenRegister\Controller\SchemaMigrationController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationInput::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationMappers::class)]
class SchemaMigrationControllerParamsTest extends TestCase {

	/**
	 * Read one parameter through a reader of the input class.
	 *
	 * @param string $method The reader.
	 * @param string $name   The parameter it reads.
	 * @param mixed  $value  What the request carries.
	 *
	 * @return mixed What the reader gives.
	 */
	private function read(string $method, string $name, mixed $value): mixed {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with($name)->willReturn($value);
		$input = new SchemaMigrationInput(
			domain: new SchemaMigrationDomain(
				revalidationService: $this->createMock(SchemaRevalidatorInterface::class),
				migrationService: $this->createMock(SchemaMigrationServiceInterface::class),
				objectReader: $this->createMock(SchemaObjectReaderInterface::class)
			),
			mappers: new SchemaMigrationMappers(
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				changelogMapper: $this->createMock(SchemaChangelogMapperInterface::class),
				runMapper: $this->createMock(SchemaRunMapperInterface::class),
				runEntryMapper: $this->createMock(SchemaRunEntryMapperInterface::class)
			),
			request: $request
		);

		return $input->$method();
	}//end read()

	/**
	 * A proposed definition is taken when it is an object, else the current one is meant.
	 *
	 * @return void
	 */
	public function testTheProposedDefinitionIsTakenWhenItIsAnObject(): void {
		$this->assertSame(['properties' => ['title' => ['type' => 'string']]], $this->read('proposedDefinition', 'proposedDefinition', ['properties' => ['title' => ['type' => 'string']]]));
		$this->assertNull($this->read('proposedDefinition', 'proposedDefinition', 'not a definition'));
	}//end testTheProposedDefinitionIsTakenWhenItIsAnObject()

	/**
	 * Run options are taken when they are an object, else there are none.
	 *
	 * @return void
	 */
	public function testRunOptionsAreTakenWhenTheyAreAnObject(): void {
		$this->assertSame(['dryRun' => true], $this->read('options', 'options', ['dryRun' => true]));
		$this->assertSame([], $this->read('options', 'options', null));
	}//end testRunOptionsAreTakenWhenTheyAreAnObject()
}//end class
