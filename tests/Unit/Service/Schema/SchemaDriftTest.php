<?php

/**
 * SchemaDriftTest: SchemaDrift lists the changes between two definitions as plain data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use OCA\OpenRegister\Service\Schema\SchemaDrift;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
class SchemaDriftTest extends TestCase {

	/**
	 * Two equal definitions have no changes.
	 *
	 * @return void
	 */
	public function testEqualDefinitionsHaveNoChanges(): void {
		$definition = ['properties' => ['name' => ['type' => 'string']], 'required' => ['name']];

		$this->assertSame([], (new SchemaDrift(new SchemaDiffService()))->changesBetween(old: $definition, new: $definition));
	}//end testEqualDefinitionsHaveNoChanges()

	/**
	 * A removed property comes back as a change naming it.
	 *
	 * @return void
	 */
	public function testARemovedPropertyIsListed(): void {
		$old = ['properties' => ['name' => ['type' => 'string'], 'age' => ['type' => 'integer']]];
		$new = ['properties' => ['name' => ['type' => 'string']]];

		$changes = (new SchemaDrift(new SchemaDiffService()))->changesBetween(old: $old, new: $new);

		$this->assertCount(1, $changes);
		$this->assertSame('age', $changes[0]['property']);
	}//end testARemovedPropertyIsListed()
}//end class
