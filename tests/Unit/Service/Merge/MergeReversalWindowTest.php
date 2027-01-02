<?php

/**
 * Unit tests for MergeReversalWindow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Service\Merge\MergeReversalWindow;
use OCA\OpenRegister\Service\Merge\MergeService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeReversalWindow
 */
final class MergeReversalWindowTest extends TestCase {

	public function testReversibleInsideTheWindow(): void {
		$op = ['reversible' => true, 'mergedAt' => '2026-12-01T10:00:00+00:00', 'reversalWindowDays' => 10];
		$this->assertTrue((new MergeReversalWindow())->isReversible($op, '2026-12-10T10:00:00+00:00'));
	}//end testReversibleInsideTheWindow()

	public function testNotReversibleAfterTheWindow(): void {
		$op = ['reversible' => true, 'mergedAt' => '2026-12-01T10:00:00+00:00', 'reversalWindowDays' => 10];
		$this->assertFalse((new MergeReversalWindow())->isReversible($op, '2026-12-12T10:00:00+00:00'));
	}//end testNotReversibleAfterTheWindow()

	public function testNotReversibleWhenFlaggedReversedOrMissingDate(): void {
		$window = new MergeReversalWindow();
		$this->assertFalse($window->isReversible(['reversible' => false, 'mergedAt' => '2026-12-01T10:00:00+00:00']));
		$this->assertFalse($window->isReversible(['reversible' => true, 'mergedAt' => '']));
		$this->assertFalse($window->isReversible(['reversible' => true, 'mergedAt' => '2026-12-01T10:00:00+00:00', 'reversedAt' => '2026-12-02T10:00:00+00:00']));
		$this->assertFalse($window->isReversible(['reversible' => true, 'mergedAt' => 'not a date'], '2026-12-02T10:00:00+00:00'));
	}//end testNotReversibleWhenFlaggedReversedOrMissingDate()

	public function testDeadlineUsesConfiguredOrDefaultWindow(): void {
		$window = new MergeReversalWindow();
		$this->assertSame('2026-12-11', $window->reversalDeadline('2026-12-01T10:00:00+00:00', ['reversalWindowDays' => 10]));
		$default = MergeService::DEFAULT_REVERSAL_WINDOW_DAYS;
		$expected = (new \DateTimeImmutable('2026-12-01'))->add(new \DateInterval('P' . $default . 'D'))->format('Y-m-d');
		$this->assertSame($expected, $window->reversalDeadline('2026-12-01T10:00:00+00:00'));
		$this->assertSame('', $window->reversalDeadline('garbage'));
	}//end testDeadlineUsesConfiguredOrDefaultWindow()

	public function testRestorableSnapshotRefusesExpiredAndEmpty(): void {
		$window = new MergeReversalWindow();
		try {
			$window->restorableSnapshot(['reversible' => false]);
			$this->fail('expected expiry');
		} catch (RuntimeException $e) {
			$this->assertSame('Reversal window has expired.', $e->getMessage());
		}
		$fresh = ['reversible' => true, 'mergedAt' => (new \DateTimeImmutable())->format(DATE_ATOM)];
		$this->expectExceptionMessage('Merge operation has no restorable snapshot.');
		$window->restorableSnapshot($fresh + ['preMergeSnapshot' => ['objects' => []]]);
	}//end testRestorableSnapshotRefusesExpiredAndEmpty()

	public function testRestorableSnapshotReturnsTheSnapshot(): void {
		$snapshot = ['objects' => [['uuid' => 'a']]];
		$op = ['reversible' => true, 'mergedAt' => (new \DateTimeImmutable())->format(DATE_ATOM), 'preMergeSnapshot' => $snapshot];
		$this->assertSame($snapshot, (new MergeReversalWindow())->restorableSnapshot($op));
	}//end testRestorableSnapshotReturnsTheSnapshot()
}//end class
