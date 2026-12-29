<?php

/**
 * Tests for the summary of one referencing record in the reverse view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hinge;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Hinge\ReferencingRecordSummary;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReferencingRecordSummary.
 */
class ReferencingRecordSummaryTest extends TestCase {

	/**
	 * A schema with the given configuration.
	 *
	 * @param array|null $configuration The schema configuration.
	 *
	 * @return Schema The schema.
	 */
	private function schema(?array $configuration): Schema {
		$schema = new Schema();
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}

		return $schema;
	}//end schema()

	/**
	 * A record with the given fields.
	 *
	 * @param string        $uuid    The uuid.
	 * @param array         $data    The object data.
	 * @param DateTime|null $updated The last update.
	 *
	 * @return ObjectEntity The record.
	 */
	private function record(string $uuid, array $data, ?DateTime $updated): ObjectEntity {
		$record = new ObjectEntity();
		$record->setUuid($uuid);
		$record->setName('Record '.$uuid);
		$record->setObject($data);
		if ($updated !== null) {
			$record->setUpdated($updated);
		}

		return $record;
	}//end record()

	/**
	 * The lifecycle `field` gives the status; a non-scalar status and a missing update are null.
	 *
	 * @return void
	 */
	public function testStatusComesFromTheLifecycleField(): void {
		$records = [
			$this->record('a', ['phase' => 'open'], new DateTime('2026-09-14T10:00:00+00:00')),
			$this->record('b', ['phase' => ['nested']], null),
			$this->record('c', ['phase' => 7], null),
		];

		$this->assertSame(
			[
				['id' => 'a', 'title' => 'Record a', 'status' => 'open', 'updated' => '2026-09-14T10:00:00+00:00'],
				['id' => 'b', 'title' => 'Record b', 'status' => null, 'updated' => null],
				['id' => 'c', 'title' => 'Record c', 'status' => '7', 'updated' => null],
			],
			(new ReferencingRecordSummary())->summarisedRecords(
				schema: $this->schema(['x-openregister-lifecycle' => ['field' => 'phase']]),
				records: $records
			)
		);
	}//end testStatusComesFromTheLifecycleField()

	/**
	 * `property` is the fallback name of the lifecycle field.
	 *
	 * @return void
	 */
	public function testPropertyIsTheFallbackLifecycleName(): void {
		$summary = (new ReferencingRecordSummary())->summarisedRecords(
			schema: $this->schema(['x-openregister-lifecycle' => ['property' => 'state']]),
			records: [$this->record('a', ['state' => 'closed'], null)]
		);

		$this->assertSame('closed', $summary[0]['status']);
	}//end testPropertyIsTheFallbackLifecycleName()

	/**
	 * Without a usable lifecycle annotation no record has a status.
	 *
	 * @return void
	 */
	public function testNoLifecycleMeansNoStatus(): void {
		$record = $this->record('a', ['phase' => 'open', 'state' => 'open'], null);
		foreach ([null, ['x-openregister-lifecycle' => 'phase'], ['x-openregister-lifecycle' => ['field' => '']]] as $configuration) {
			$summary = (new ReferencingRecordSummary())->summarisedRecords(schema: $this->schema($configuration), records: [$record]);
			$this->assertNull($summary[0]['status']);
		}

		$this->assertSame([], (new ReferencingRecordSummary())->summarisedRecords(schema: $this->schema(null), records: []));
	}//end testNoLifecycleMeansNoStatus()
}//end class
