<?php

/**
 * The outcome of one committed cascade restore: the counts the restore response carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use PHPUnit\Framework\TestCase;

/**
 * `restored` counts the root as well as its dependants; the plan decides the extra keys.
 */
class CascadeRestoreResultTest extends TestCase {

	/**
	 * Without a plan the cascade was not asked for: the root plus dependants are counted and `cascade` is false.
	 *
	 * @return void
	 */
	public function testWithoutAPlanTheCascadeIsReportedAsNotAskedFor(): void {
		$result = new CascadeRestoreResult(dependants: [new ObjectEntity(), new ObjectEntity()], relinked: 4);

		$this->assertSame(['restored' => 3, 'relinked' => 4, 'cascade' => false], $result->toArray());
	}//end testWithoutAPlanTheCascadeIsReportedAsNotAskedFor()

	/**
	 * The root alone is one restored object.
	 *
	 * @return void
	 */
	public function testTheRootAloneCountsAsOneRestoredObject(): void {
		$result = new CascadeRestoreResult(dependants: [], relinked: 0);

		$this->assertSame(1, $result->toArray()['restored']);
		$this->assertSame(0, $result->toArray()['relinked']);
	}//end testTheRootAloneCountsAsOneRestoredObject()

	/**
	 * With a plan the response adds what was skipped, per skipped class, and whether the cascade was known.
	 *
	 * @return void
	 */
	public function testAPlanAddsTheSkippedClassesAndWhetherTheCascadeWasKnown(): void {
		$plan   = new CascadeRestorePlan(root: 'root-uuid', cascadeKnown: true, items: []);
		$result = new CascadeRestoreResult(dependants: [new ObjectEntity()], relinked: 1, plan: $plan);

		$counts = $result->toArray();

		$this->assertSame(2, $counts['restored']);
		$this->assertSame(1, $counts['relinked']);
		$this->assertTrue($counts['cascadeKnown']);
		$this->assertArrayNotHasKey('cascade', $counts);
		$this->assertSame(CascadeRestoreService::SKIPPED_CLASSES, array_keys($counts['skipped']));
		$this->assertSame([], array_filter($counts['skipped']));
	}//end testAPlanAddsTheSkippedClassesAndWhetherTheCascadeWasKnown()
}//end class
