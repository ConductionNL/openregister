<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: RbacPermissionCheck (identifiedBy,
 * callerOwns, callerIsAdmin), HardeningControl (meetsFloor, state per unit),
 * TransportResult (hasRejections, success and partial success) and PollDraft
 * (storedTitle cut at 128 characters, deadlineDateTime, pollType aliases).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionCheck;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Edepot\Transport\TransportResult;
use OCA\OpenRegister\Service\Hardening\HardeningControl;
use OCA\OpenRegister\Service\Hardening\HardeningControlLabel;
use OCA\OpenRegister\Service\Hardening\HardeningReading;
use OCA\OpenRegister\Service\PollDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacPermissionCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Hardening\HardeningControl::class)]
#[CoversClass(\OCA\OpenRegister\Service\Edepot\Transport\TransportResult::class)]
#[CoversClass(\OCA\OpenRegister\Service\PollDraft::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\FloorRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlLabel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningReading::class)]
final class CallerFloorTransportAndPollMethodsTest extends TestCase {

	public function testCallerOwnsOnlyANamedMatchingOwner(): void {
		$check = (new RbacPermissionCheck(new Schema(), 'read'))->forCaller('anna', []);

		$this->assertTrue($check->callerOwns('anna'));
		$this->assertFalse($check->callerOwns('bram'));
		$this->assertFalse($check->callerOwns(null));
		$this->assertFalse((new RbacPermissionCheck(new Schema(), 'read'))->callerOwns(null));
		$this->assertFalse((new RbacPermissionCheck(new Schema(), 'read'))->forCaller(null, [])->callerOwns('anna'));
	}//end testCallerOwnsOnlyANamedMatchingOwner()

	public function testIdentifiedByAndCallerIsAdmin(): void {
		$check = new RbacPermissionCheck(new Schema(), 'update');

		$this->assertSame($check, $check->identifiedBy('u-1'));
		$this->assertSame('u-1', $check->objectUuid);
		$this->assertFalse($check->forCaller('anna', ['staff'])->callerIsAdmin());
		$this->assertTrue($check->forCaller('anna', ['admin'])->callerIsAdmin());
		$this->assertFalse($check->forCaller('anna', ['admin'], false)->callerIsAdmin());
		$this->assertTrue($check->forCaller('anna', [], true)->callerIsAdmin());
	}//end testIdentifiedByAndCallerIsAdmin()

	private function control(?int $value, int $floor, string $comparator, string $unit): HardeningControl {
		return new HardeningControl(
			label: new HardeningControlLabel(id: 'c', title: 'Control', category: 'auth', source: 'BIO'),
			reading: new HardeningReading(value: $value, floor: $floor, comparator: $comparator, unit: $unit)
		);
	}//end control()

	public function testMeetsFloorPerComparator(): void {
		$this->assertTrue($this->control(12, 12, 'atLeast', 'chars')->meetsFloor());
		$this->assertFalse($this->control(11, 12, 'atLeast', 'chars')->meetsFloor());
		$this->assertTrue($this->control(30, 30, 'atMost', 'minutes')->meetsFloor());
		$this->assertFalse($this->control(31, 30, 'atMost', 'minutes')->meetsFloor());
		$this->assertFalse($this->control(null, 0, 'atLeast', 'chars')->meetsFloor());
	}//end testMeetsFloorPerComparator()

	public function testStatePerUnit(): void {
		$this->assertSame('unknown', $this->control(null, 1, 'atLeast', 'switch')->state());
		$this->assertSame('off', $this->control(0, 1, 'atLeast', 'switch')->state());
		$this->assertSame('on', $this->control(1, 1, 'atLeast', 'switch')->state());
		$this->assertSame('on', $this->control(0, 1, 'atLeast', 'chars')->state());
	}//end testStatePerUnit()

	public function testTransportResultRejections(): void {
		$all     = new TransportResult('ref-1', [['accepted' => true], ['accepted' => true]]);
		$partial = new TransportResult('ref-2', [['accepted' => true], ['accepted' => false]]);
		$none    = new TransportResult('ref-3', [['accepted' => false]]);
		$empty   = new TransportResult();

		$this->assertFalse($all->hasRejections());
		$this->assertTrue($all->isSuccess());
		$this->assertFalse($all->isPartialSuccess());

		$this->assertTrue($partial->hasRejections());
		$this->assertFalse($partial->isSuccess());
		$this->assertTrue($partial->isPartialSuccess());

		$this->assertTrue($none->hasRejections());
		$this->assertFalse($none->isPartialSuccess());

		$this->assertTrue($empty->isSuccess());
		$this->assertNull($empty->getTransferReference());
	}//end testTransportResultRejections()

	public function testTransportResultFailedIsACopy(): void {
		$result = new TransportResult('ref-1', [['accepted' => true]]);
		$failed = $result->failed('timeout');

		$this->assertTrue($result->isSuccess());
		$this->assertNull($result->getErrorMessage());
		$this->assertFalse($failed->isSuccess());
		$this->assertFalse($failed->isPartialSuccess());
		$this->assertSame(
			['success' => false, 'objectResults' => [['accepted' => true]], 'errorMessage' => 'timeout', 'transferReference' => 'ref-1'],
			$failed->toArray()
		);
	}//end testTransportResultFailedIsACopy()

	public function testPollStoredTitleIsCutAt128Characters(): void {
		$long = str_repeat('é', 130);

		$this->assertSame(str_repeat('é', 128), (new PollDraft($long))->storedTitle());
		$this->assertSame('Vergadering', (new PollDraft('Vergadering'))->storedTitle());
	}//end testPollStoredTitleIsCutAt128Characters()

	public function testPollDeadline(): void {
		$poll = new PollDraft('Datum');
		$this->assertNull($poll->deadlineDateTime());
		$this->assertSame(0, $poll->expire());

		$with = $poll->withOptions(['a', 'b'], new DateTimeImmutable('2027-01-02T10:00:00+01:00'));
		$this->assertSame('2027-01-02T09:00:00+00:00', $with->deadlineDateTime()->format(DATE_ATOM));
		$this->assertSame(1798880400, $with->expire());
		$this->assertSame(['a', 'b'], $with->options());
		$this->assertSame([], $poll->options());
	}//end testPollDeadline()

	public function testPollTypeAliases(): void {
		$poll = new PollDraft('Keuze');

		$this->assertSame('textPoll', $poll->pollType());
		$this->assertSame('datePoll', $poll->withType(' Date ')->pollType());
		$this->assertSame('textPoll', $poll->withType('TEXTPOLL')->pollType());
		$this->assertSame('textPoll', $poll->withType('')->pollType());
		$this->assertSame('rankedPoll', $poll->withType('rankedPoll')->pollType());
	}//end testPollTypeAliases()
}//end class
