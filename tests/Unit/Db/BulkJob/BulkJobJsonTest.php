<?php

/**
 * Direct test of a bulk job's serialised form (BulkJobJson through
 * BulkJob::jsonSerialize): key order, the nested counts, the json
 * defaults, datetime formatting and the reversible flag.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\BulkJob;

use DateTime;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJob\BulkJobJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the serialised form of a bulk job.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
class BulkJobJsonTest extends TestCase {

	/**
	 * The keys in order: the four counts move under `counts` after `processed`,
	 * and `reversible` follows `startedBy`.
	 *
	 * @return void
	 */
	public function testKeyOrderNestsTheCountsAndPlacesReversible(): void {
		$this->assertSame(
			[
				'id',
				'uuid',
				'action',
				'parameters',
				'selectionType',
				'selection',
				'registerId',
				'schemaId',
				'justification',
				'state',
				'total',
				'processed',
				'counts',
				'cursor',
				'report',
				'startedBy',
				'reversible',
				'reversalWindow',
				'reversibleUntil',
				'reversesJobId',
				'reversedByJobId',
				'created',
				'updated',
			],
			array_keys((new BulkJob())->jsonSerialize())
		);
	}//end testKeyOrderNestsTheCountsAndPlacesReversible()

	/**
	 * The counts are nested, not repeated at the top level.
	 *
	 * @return void
	 */
	public function testCountsAreNested(): void {
		$job = new BulkJob();
		$job->setApplied(4);
		$job->setSkipped(3);
		$job->setRefused(2);
		$job->setFailed(1);
		$job->setProcessed(10);
		$json = $job->jsonSerialize();

		$this->assertSame(['applied' => 4, 'skipped' => 3, 'refused' => 2, 'failed' => 1], $json['counts']);
		$this->assertSame(10, $json['processed']);
		foreach (['applied', 'skipped', 'refused', 'failed'] as $count) {
			$this->assertArrayNotHasKey($count, $json);
		}
	}//end testCountsAreNested()

	/**
	 * Unset json columns serialise as empty arrays, set ones as given.
	 *
	 * @return void
	 */
	public function testJsonColumnsDefaultToEmptyArrays(): void {
		$json = (new BulkJob())->jsonSerialize();
		$this->assertSame([], $json['parameters']);
		$this->assertSame([], $json['selection']);
		$this->assertSame([], $json['report']);

		$job = new BulkJob();
		$job->setParameters(['status' => 'closed']);
		$job->setSelection(['ids' => ['a', 'b']]);
		$job->setReport(['refused' => [['id' => 'a', 'reason' => 'locked']]]);
		$json = $job->jsonSerialize();
		$this->assertSame(['status' => 'closed'], $json['parameters']);
		$this->assertSame(['ids' => ['a', 'b']], $json['selection']);
		$this->assertSame(['refused' => [['id' => 'a', 'reason' => 'locked']]], $json['report']);
	}//end testJsonColumnsDefaultToEmptyArrays()

	/**
	 * Datetimes serialise as ISO 8601, unset ones as null.
	 *
	 * @return void
	 */
	public function testDatetimesAreIso8601(): void {
		$job = new BulkJob();
		$job->setCreated(new DateTime('2026-12-05T10:11:12+00:00'));
		$json = $job->jsonSerialize();

		$this->assertSame('2026-12-05T10:11:12+00:00', $json['created']);
		$this->assertNull($json['updated']);
		$this->assertNull($json['reversibleUntil']);
	}//end testDatetimesAreIso8601()

	/**
	 * The reversal window and what `reversible` says.
	 *
	 * @return array<string, array{int|null, bool}>
	 */
	public static function reversalWindows(): array {
		return [
			'no window' => [null, false],
			'zero' => [0, false],
			'negative' => [-5, false],
			'one second' => [1, true],
			'a day' => [86400, true],
		];
	}//end reversalWindows()

	/**
	 * Only a positive reversal window makes a job reversible, and the
	 * serialised flag says the same as isReversible().
	 *
	 * @param int|null $window   The reversal window in seconds.
	 * @param bool     $expected Whether the job is reversible.
	 *
	 * @return void
	 */
	#[DataProvider('reversalWindows')]
	public function testReversibleFollowsAPositiveWindow(?int $window, bool $expected): void {
		$job = new BulkJob();
		$job->setReversalWindow($window);

		$this->assertSame($expected, $job->isReversible());
		$this->assertSame($expected, $job->jsonSerialize()['reversible']);
		$this->assertSame($window, $job->jsonSerialize()['reversalWindow']);
	}//end testReversibleFollowsAPositiveWindow()

	/**
	 * The serialiser takes the flag it is handed, whatever the window says.
	 *
	 * @return void
	 */
	public function testTheSerialiserUsesTheFlagItIsGiven(): void {
		$values = [
			'fieldTypes' => ['uuid' => 'string', 'startedBy' => 'string', 'processed' => 'integer', 'applied' => 'integer'],
			'uuid' => 'j1',
			'startedBy' => 'alice',
			'processed' => 1,
			'applied' => 1,
		];
		$json = (new BulkJobJson())->serialise(values: $values, reversible: true);

		$this->assertSame(
			[
				'uuid' => 'j1',
				'startedBy' => 'alice',
				'reversible' => true,
				'processed' => 1,
				'counts' => ['applied' => 1, 'skipped' => null, 'refused' => null, 'failed' => null],
				'parameters' => [],
				'selection' => [],
				'report' => [],
			],
			$json
		);
	}//end testTheSerialiserUsesTheFlagItIsGiven()

	/**
	 * Previewed, running, paused and cancelling jobs are active; the rest are not.
	 *
	 * @return array<string, array{string|null, bool}>
	 */
	public static function states(): array {
		return [
			'previewed' => [BulkJob::STATE_PREVIEWED, true],
			'running' => [BulkJob::STATE_RUNNING, true],
			'paused' => [BulkJob::STATE_PAUSED, true],
			'cancelling' => [BulkJob::STATE_CANCELLING, true],
			'cancelled' => [BulkJob::STATE_CANCELLED, false],
			'completed' => [BulkJob::STATE_COMPLETED, false],
			'failed' => [BulkJob::STATE_FAILED, false],
			'unset' => [null, false],
		];
	}//end states()

	/**
	 * Which states still have work ahead.
	 *
	 * @param string|null $state    The job state.
	 * @param bool        $expected Whether the job is active.
	 *
	 * @return void
	 */
	#[DataProvider('states')]
	public function testIsActive(?string $state, bool $expected): void {
		$job = new BulkJob();
		if ($state !== null) {
			$job->setState($state);
		}

		$this->assertSame($expected, $job->isActive());
	}//end testIsActive()
}//end class
