<?php

/**
 * ReimportPlan unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportPlan;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use PHPUnit\Framework\TestCase;

/**
 * A re-import plan reads the check's result, and a change set can be added without losing the rest.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class ReimportPlanTest extends TestCase {

	/**
	 * The result's properties, import source and change set are read; missing ones are empty.
	 *
	 * @return void
	 */
	public function testTheResultIsReadAndMissingPartsAreEmpty(): void {
		$request = new ReimportRequest(['apply' => true]);
		$changes = new SchemaChangeSet([], 'patch', 'patch');
		$plan    = new ReimportPlan($request, ['properties' => ['name' => ['type' => 'string']], 'importSource' => ['ref' => 'x'], 'changeSet' => $changes]);

		$this->assertSame($request, $plan->request);
		$this->assertSame(['name' => ['type' => 'string']], $plan->properties);
		$this->assertSame(['ref' => 'x'], $plan->importSource);
		$this->assertSame($changes, $plan->changeSet);

		$empty = new ReimportPlan($request, []);
		$this->assertSame([], $empty->properties);
		$this->assertSame([], $empty->importSource);
		$this->assertNull($empty->changeSet);
	}//end testTheResultIsReadAndMissingPartsAreEmpty()

	/**
	 * A plan with a change set is a new plan that keeps the request, properties and import source.
	 *
	 * @return void
	 */
	public function testWithChangeSetKeepsTheRestAndLeavesTheOriginal(): void {
		$request = new ReimportRequest([]);
		$plan    = new ReimportPlan($request, ['properties' => ['a' => []], 'importSource' => ['ref' => 'y']]);
		$changes = new SchemaChangeSet([], 'major', 'major');

		$next = $plan->withChangeSet($changes);

		$this->assertNotSame($plan, $next);
		$this->assertSame($request, $next->request);
		$this->assertSame(['a' => []], $next->properties);
		$this->assertSame(['ref' => 'y'], $next->importSource);
		$this->assertSame($changes, $next->changeSet);
		$this->assertNull($plan->changeSet);
	}//end testWithChangeSetKeepsTheRestAndLeavesTheOriginal()
}//end class
