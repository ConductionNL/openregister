<?php

/**
 * Unit coverage for BulkJobSchemaVersions and BulkJobReversalWindow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;


namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use DateTime;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversalWindow;
use OCA\OpenRegister\Service\BulkJob\BulkJobSchemaVersions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Locks the schema version reads, the homogeneity guard and the reversal window.
 */
#[CoversClass(BulkJobSchemaVersions::class)]
#[CoversClass(BulkJobReversalWindow::class)]
#[UsesClass(BulkJob::class)]
#[UsesClass(ObjectEntity::class)]
final class BulkJobSchemaVersionsTest extends TestCase {

	/**
	 * An object with the given schema version.
	 *
	 * @param string|null $version The version, or null for none.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function objectAt(?string $version): ObjectEntity {
		$object = new ObjectEntity();
		if ($version !== null) {
			$object->setSchemaVersion($version);
		}

		return $object;
	}//end objectAt()

	/**
	 * An action that declares the given guards.
	 *
	 * @param array<int, string> $guards The guards.
	 *
	 * @return BulkActionInterface The action.
	 */
	private function actionWith(array $guards): BulkActionInterface {
		$action = $this->createMock(BulkActionInterface::class);
		$action->method('getGuards')->willReturn($guards);
		$action->method('getId')->willReturn('close');

		return $action;
	}//end actionWith()

	/**
	 * An object without a schema version has none; a versioned one gives its version.
	 *
	 * @return void
	 */
	public function testAnUnversionedObjectHasNoVersion(): void {
		$versions = new BulkJobSchemaVersions();

		$this->assertNull($versions->versionOf(object: new ObjectEntity()));
		$this->assertNull($versions->versionOf(object: null));
		$this->assertSame('1.2.0', $versions->versionOf(object: self::objectAt('1.2.0')));
	}//end testAnUnversionedObjectHasNoVersion()

	/**
	 * A mixed selection is refused with the counts per version.
	 *
	 * @return void
	 */
	public function testAMixedSelectionIsRefusedWithTheCountsPerVersion(): void {
		$objects = ['a' => self::objectAt('2.0.0'), 'b' => self::objectAt('1.0.0'), 'c' => self::objectAt('1.0.0'), 'd' => self::objectAt(null)];

		try {
			(new BulkJobSchemaVersions())->assertGuards(action: $this->actionWith([BulkActionInterface::GUARD_HOMOGENEITY]), objects: $objects);
			$this->fail('The mixed selection was not refused.');
		} catch (BulkJobRefusedException $exception) {
			$this->assertStringContainsString('1.0.0 (2), 2.0.0 (1), unversioned (1)', $exception->getMessage());
		}
	}//end testAMixedSelectionIsRefusedWithTheCountsPerVersion()

	/**
	 * One version, or an action without the guard, passes.
	 *
	 * @return void
	 */
	public function testOneVersionOrNoGuardPasses(): void {
		$versions = new BulkJobSchemaVersions();
		$same     = [self::objectAt('1.0.0'), self::objectAt('1.0.0')];
		$mixed    = [self::objectAt('1.0.0'), self::objectAt('2.0.0')];

		$versions->assertGuards(action: $this->actionWith([BulkActionInterface::GUARD_HOMOGENEITY]), objects: $same);
		$versions->assertGuards(action: $this->actionWith([]), objects: $mixed);
		$this->addToAssertionCount(1);
	}//end testOneVersionOrNoGuardPasses()

	/**
	 * A reversible job gets its deadline from now; a job that is not reversible gets none.
	 *
	 * @return void
	 */
	public function testAReversibleJobGetsADeadlineFromNow(): void {
		$job = new BulkJob();
		BulkJobReversalWindow::stamp(job: $job);
		$this->assertNull($job->getReversibleUntil());

		$job->setReversalWindow(3600);
		$before = time();
		BulkJobReversalWindow::stamp(job: $job);

		$until = $job->getReversibleUntil();
		$this->assertInstanceOf(DateTime::class, $until);
		$this->assertGreaterThanOrEqual($before + 3600, $until->getTimestamp());
		$this->assertLessThanOrEqual(time() + 3600, $until->getTimestamp());
	}//end testAReversibleJobGetsADeadlineFromNow()
}//end class
