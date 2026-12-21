<?php

/**
 * SchemaMigrationController: the proposed definition and the run options taken from the request.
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

use OCA\OpenRegister\Controller\Support\SchemaMigrationParams;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Two request readers of the schema migration endpoints.
 *
 * @covers \OCA\OpenRegister\Controller\Support\SchemaMigrationParams
 */
class SchemaMigrationControllerParamsTest extends TestCase {

	/**
	 * Read one parameter through the endpoints' params reader.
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
		return (new SchemaMigrationParams(request: $request))->{$method}();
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
		$this->assertSame(['dryRun' => true], $this->read('migrationOptions', 'options', ['dryRun' => true]));
		$this->assertSame([], $this->read('migrationOptions', 'options', null));
	}//end testRunOptionsAreTakenWhenTheyAreAnObject()
}//end class
