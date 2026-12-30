<?php

/**
 * ObjectTaskRecord: a record carries every field it was built from and keeps them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Contract
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Contract;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectTaskFields;
use OCA\OpenRegister\Contract\ObjectTaskRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The record copies its fields one to one, defaults an unset field, and is not changed by a later edit of the fields.
 */
#[CoversClass(\OCA\OpenRegister\Contract\ObjectTaskRecord::class)]
#[CoversClass(\OCA\OpenRegister\Contract\ObjectTaskFields::class)]
class ObjectTaskRecordTest extends TestCase {

	/**
	 * Every field arrives on the record under the same name.
	 *
	 * @return void
	 */
	public function testEveryFieldArrivesOnTheRecord(): void {
		$decided = new DateTimeImmutable('2026-11-20T10:15:00+00:00');
		$created = new DateTimeImmutable('2026-11-19T09:00:00+00:00');
		$due     = new DateTimeImmutable('2026-11-25T00:00:00+00:00');

		$fields = new ObjectTaskFields();
		$fields->uuid           = 't-1';
		$fields->title          = 'Team lead approval';
		$fields->workflowStepId = 'teamleider';
		$fields->state          = 'completed';
		$fields->isTerminal     = true;
		$fields->outcome        = 'approved';
		$fields->assignee       = 'karin';
		$fields->decidedBy      = 'karin';
		$fields->onBehalfOf     = 'jan';
		$fields->mandate        = 'Absence of the team lead';
		$fields->decidedAt      = $decided;
		$fields->createdAt      = $created;
		$fields->kind           = 'advice';
		$fields->dueAt          = $due;
		$fields->metadata       = ['zaak' => 'Z-1'];

		$record = new ObjectTaskRecord(fields: $fields);

		$this->assertSame('t-1', $record->uuid);
		$this->assertSame('Team lead approval', $record->title);
		$this->assertSame('teamleider', $record->workflowStepId);
		$this->assertSame('completed', $record->state);
		$this->assertTrue($record->isTerminal);
		$this->assertSame('approved', $record->outcome);
		$this->assertSame('karin', $record->assignee);
		$this->assertSame('karin', $record->decidedBy);
		$this->assertSame('jan', $record->onBehalfOf);
		$this->assertSame('Absence of the team lead', $record->mandate);
		$this->assertSame($decided, $record->decidedAt);
		$this->assertSame($created, $record->createdAt);
		$this->assertSame('advice', $record->kind);
		$this->assertSame($due, $record->dueAt);
		$this->assertSame(['zaak' => 'Z-1'], $record->metadata);
	}//end testEveryFieldArrivesOnTheRecord()

	/**
	 * An open, unkinded task left at its defaults has no decision, delegation, dates or metadata.
	 *
	 * @return void
	 */
	public function testUnsetFieldsKeepTheDefaultsOfTheFormerOptionalArguments(): void {
		$fields = new ObjectTaskFields();
		$fields->uuid  = 't-2';
		$fields->title = 'Check the file';
		$fields->state = 'available';

		$record = new ObjectTaskRecord(fields: $fields);

		$this->assertFalse($record->isTerminal);
		$this->assertNull($record->workflowStepId);
		$this->assertNull($record->outcome);
		$this->assertNull($record->assignee);
		$this->assertNull($record->decidedBy);
		$this->assertNull($record->onBehalfOf);
		$this->assertNull($record->mandate);
		$this->assertNull($record->decidedAt);
		$this->assertNull($record->createdAt);
		$this->assertNull($record->kind);
		$this->assertNull($record->dueAt);
		$this->assertSame([], $record->metadata);
	}//end testUnsetFieldsKeepTheDefaultsOfTheFormerOptionalArguments()

	/**
	 * Editing the fields after the record is built leaves the record as it was.
	 *
	 * @return void
	 */
	public function testALaterEditOfTheFieldsLeavesTheRecordAlone(): void {
		$fields = new ObjectTaskFields();
		$fields->uuid  = 't-3';
		$fields->state = 'active';

		$record = new ObjectTaskRecord(fields: $fields);
		$fields->state = 'completed';

		$this->assertSame('active', $record->state);
	}//end testALaterEditOfTheFieldsLeavesTheRecordAlone()
}//end class
