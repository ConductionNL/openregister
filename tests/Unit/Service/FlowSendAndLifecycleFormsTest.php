<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of FlowSend (address channel, distinct recipients, outcome
 * buckets, kill-switch vs failure, report counts, samples and truncation) and
 * LifecycleDeclarationForms (final as list or reference, initial as string or
 * reference, endpoint errors in order).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowSend;
use OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSend::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
final class FlowSendAndLifecycleFormsTest extends TestCase {

	private function send(string $channel = 'email'): FlowSend {
		$send = new FlowSend($channel, [], [], []);
		$send->actor = 'flow:intake';
		$send->note(
			['uids' => ['anna', 'bo', 'anna'], 'unknown' => ['ghost']],
			['allowed' => ['x@example.org' => true], 'refused' => ['y' => ['address' => 'y@evil.test', 'reason' => 'domain']]]
		);
		return $send;
	}//end send()

	public function testOnlyEmailAcceptsAddressesAndRecipientsAreDistinct(): void {
		$this->assertTrue($this->send()->acceptsAddresses());
		$this->assertFalse($this->send('notification')->acceptsAddresses());

		$send = $this->send();
		$send->note(['uids' => ['bo', 'cy'], 'unknown' => []], ['allowed' => ['x@example.org' => true], 'refused' => []]);
		$this->assertSame(['anna' => true, 'bo' => true, 'cy' => true], $send->distinct);
		$this->assertSame(4, $send->recipientCount());
		$this->assertSame(['ghost' => true], $send->unknown);
		$this->assertSame(['y' => ['address' => 'y@evil.test', 'reason' => 'domain']], $send->refused);
	}//end testOnlyEmailAcceptsAddressesAndRecipientsAreDistinct()

	public function testUndeliveredSplitsKillSwitchFromFailure(): void {
		$send = $this->send('notification');
		$send->undelivered('anna', 'kill-switch');
		$send->undelivered('bo', 'timeout');

		$this->assertSame(['anna'], $send->outcomes['skippedByKillSwitch']);
		$this->assertSame(['bo'], $send->outcomes['failed']);
		$this->assertSame(['notification to "bo" failed (timeout)'], $send->failures);
	}//end testUndeliveredSplitsKillSwitchFromFailure()

	public function testAddAllPutsUsersThenAddressesInOneBucket(): void {
		$send = $this->send();
		$send->addAll('rateLimited');

		$this->assertSame(['anna', 'bo', 'x@example.org'], $send->outcomes['rateLimited']);
		$this->assertSame([], $send->outcomes['delivered']);
	}//end testAddAllPutsUsersThenAddressesInOneBucket()

	public function testReportCountsSamplesAndTruncates(): void {
		$send = $this->send();
		$send->addAll('delivered');

		$report = $send->report(2);
		$this->assertSame(['channel' => 'email', 'actor' => 'flow:intake', 'recipients' => 3], array_slice($report, 0, 3));
		$this->assertSame(['count' => 3, 'sample' => ['anna', 'bo']], $report['delivered']);
		$this->assertSame(['count' => 0, 'sample' => []], $report['failed']);
		$this->assertSame(['count' => 1, 'sample' => ['ghost']], $report['unknownRecipients']);
		$this->assertSame(['count' => 1, 'sample' => [['address' => 'y@evil.test', 'reason' => 'domain']]], $report['refusedRecipients']);
		$this->assertTrue($report['truncated']);

		$this->assertFalse($send->report(3)['truncated']);
		$this->assertSame(
			[
				'channel',
				'actor',
				'recipients',
				'delivered',
				'skippedByPreference',
				'skippedByKillSwitch',
				'rateLimited',
				'failed',
				'unknownRecipients',
				'refusedRecipients',
				'truncated',
			],
			array_keys($report)
		);

		$quiet = new FlowSend('email', [], [], []);
		$this->assertArrayNotHasKey('unknownRecipients', $quiet->report(5));
		$this->assertArrayNotHasKey('refusedRecipients', $quiet->report(5));
		$this->assertFalse($quiet->report(0)['truncated']);
	}//end testReportCountsSamplesAndTruncates()

	public function testFinalIsAListOrAFullReference(): void {
		$forms = new LifecycleDeclarationForms();

		$this->assertNull($forms->validateForm(null));
		$this->assertNull($forms->validateForm(['closed', 'rejected']));
		$this->assertNull($forms->validateForm([]));
		$this->assertNull($forms->validateForm(['from' => 'status', 'field' => 'isEnd']));
		$this->assertFalse($forms->isReferenceForm(['closed']));
		$this->assertFalse($forms->isReferenceForm('closed'));
		$this->assertTrue($forms->isReferenceForm(['field' => 'isEnd']));
		$this->assertTrue($forms->isReferenceForm(['from' => null]));

		foreach (['closed', ['from' => 'status'], ['field' => 'isEnd'], ['from' => ' ', 'field' => 'isEnd'], ['from' => 'status', 'field' => 3]] as $bad) {
			$this->assertSame('lifecycle-final-malformed', $forms->validateForm($bad)['code'] ?? null, json_encode($bad));
		}
	}//end testFinalIsAListOrAFullReference()

	public function testInitialIsAStringOrAFullReference(): void {
		$forms = new LifecycleDeclarationForms();

		$this->assertNull($forms->validateInitialForm('open'));
		$this->assertNull($forms->validateInitialForm(['from' => 'status', 'field' => 'isStart']));
		$this->assertSame(
			['code' => 'lifecycle-initial-malformed', 'message' => 'x-openregister-lifecycle.initial must be a string or an object with "from" and "field".'],
			$forms->validateInitialForm(3)
		);
		$objectForm = [
			'code'    => 'lifecycle-initial-malformed',
			'message' => 'x-openregister-lifecycle.initial object form must declare non-empty "from" and "field" strings.',
		];
		foreach ([['from' => 'status'], ['field' => 'isStart'], ['from' => '', 'field' => 'isStart'], ['from' => 'status', 'field' => 1]] as $bad) {
			$this->assertSame($objectForm, $forms->validateInitialForm($bad), json_encode($bad));
		}
	}//end testInitialIsAStringOrAFullReference()

	public function testEndpointsCollectBothErrorsInOrder(): void {
		$forms = new LifecycleDeclarationForms();

		$this->assertSame([], $forms->validateEndpoints([]));
		$this->assertSame([], $forms->validateEndpoints(['initial' => 'open', 'final' => ['closed']]));
		$this->assertSame([], $forms->validateEndpoints(['initial' => null, 'final' => null]));
		$this->assertSame(
			['lifecycle-initial-malformed', 'lifecycle-final-malformed'],
			array_column($forms->validateEndpoints(['initial' => 3, 'final' => 'closed']), 'code')
		);
		$this->assertSame(['lifecycle-final-malformed'], array_column($forms->validateEndpoints(['final' => ['from' => 'x']]), 'code'));
	}//end testEndpointsCollectBothErrorsInOrder()
}//end class
