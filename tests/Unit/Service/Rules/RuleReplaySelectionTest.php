<?php

/**
 * Unit tests for RuleReplaySelection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\RuleReplaySelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scope and the bulk job selection a rule replay derives from its selection.
 */
#[CoversClass(RuleReplaySelection::class)]
class RuleReplaySelectionTest extends TestCase {

	/**
	 * Build a schema with an id.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	/**
	 * The scope names the register and the schema of the selection.
	 *
	 * @return void
	 */
	public function testScopeNamesTheRegisterAndTheSchema(): void {
		$selection = new RuleReplaySelection(schema: $this->schema(id: 7), registerId: 3, criteria: ['ids' => ['a']]);

		$this->assertSame(expected: ['register' => 3, 'schema' => 7], actual: $selection->scope());
	}//end testScopeNamesTheRegisterAndTheSchema()

	/**
	 * A selection without a register leaves the register open in its scope.
	 *
	 * @return void
	 */
	public function testScopeWithoutARegisterLeavesItNull(): void {
		$selection = new RuleReplaySelection(schema: $this->schema(id: 7), registerId: null, criteria: []);

		$this->assertSame(expected: ['register' => null, 'schema' => 7], actual: $selection->scope());
	}//end testScopeWithoutARegisterLeavesItNull()

	/**
	 * The bulk job selection carries the same criteria, register and schema.
	 *
	 * @return void
	 */
	public function testForBulkJobCarriesCriteriaRegisterAndSchema(): void {
		$criteria  = ['query' => ['status' => 'open']];
		$selection = new RuleReplaySelection(schema: $this->schema(id: 9), registerId: 4, criteria: $criteria);

		$job = $selection->forBulkJob();

		$this->assertSame(expected: $criteria, actual: $job->criteria);
		$this->assertSame(expected: 4, actual: $job->registerId);
		$this->assertSame(expected: 9, actual: $job->schemaId);
	}//end testForBulkJobCarriesCriteriaRegisterAndSchema()
}//end class
