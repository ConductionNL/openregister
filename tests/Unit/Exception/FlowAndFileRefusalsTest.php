<?php

/**
 * Fourteen refusals and two flow signals not named *Exception, from flows,
 * credentials, sources, record templates, files and scheduled messages,
 * tested on their own
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use Exception;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Exception\FlowRunExpired;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCA\OpenRegister\Exception\RecordTemplateRefused;
use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;
use OCA\OpenRegister\Kernel\Contracts\SourceHarvestRefused;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageRefusal;
use OCA\OpenRegister\Service\Credential\DeclaredProviderDecisionRefused;
use OCA\OpenRegister\Service\File\DocumentStoreMoving;
use OCA\OpenRegister\Service\File\UrlFetchRefused;
use OCA\OpenRegister\Service\Flow\FlowAdoptionRefused;
use OCA\OpenRegister\Service\Flow\FlowAdoptionRefusedInterface;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowItemsFailed;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Timer\CalendarBlackoutRefusal;
use OCA\OpenRegister\Service\Organisation\ObjectGraphTransferRefusal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's carried value, status and message, tested on the refusal
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class FlowAndFileRefusalsTest extends TestCase {

	/**
	 * A refused adoption answers through its interface with the reason it
	 * was given.
	 *
	 * @return void
	 */
	public function testARefusedAdoptionKeepsItsReason(): void {
		$refusal = new FlowAdoptionRefused(FlowAdoptionRefused::REASON_ALREADY_OWNED, 'This flow already has an owner.');

		$this->assertInstanceOf(FlowAdoptionRefusedInterface::class, $refusal);
		$this->assertSame('already-owned', $refusal->getReason());
		$this->assertSame('no-acting-user', FlowAdoptionRefused::REASON_NO_ACTING_USER);
		$this->assertSame('This flow already has an owner.', $refusal->getMessage());
	}//end testARefusedAdoptionKeepsItsReason()

	/**
	 * A refused run is a 403 with its verdict and cause; an expired run and
	 * a refused edit are plain runtime refusals, the edit with a default
	 * sentence that says a share does not let you edit.
	 *
	 * @return void
	 */
	public function testFlowRunAndEditRefusals(): void {
		$cause = new RuntimeException('no run share');
		$run   = new FlowRunRefused('not-shared', 'You cannot run this flow.', $cause);

		$this->assertSame(403, $run->getCode());
		$this->assertSame('not-shared', $run->getVerdict());
		$this->assertSame($cause, $run->getPrevious());
		$this->assertSame(RuntimeException::class, get_parent_class(new FlowRunExpired('expired')));
		$this->assertSame(
			'Only the owner of this flow can change it. A share lets you see or run it, not edit it.',
			(new FlowEditRefused())->getMessage()
		);
		$this->assertSame('Read only.', (new FlowEditRefused('Read only.'))->getMessage());
	}//end testFlowRunAndEditRefusals()

	/**
	 * Failed flow items count the failures and name the first error; without
	 * a throwable error the sentence stops at the count.
	 *
	 * @return void
	 */
	public function testFailedItemsCountAndNameTheFirstError(): void {
		$failed  = [['item' => 'a', 'error' => new RuntimeException('Schema not found')], ['item' => 'b', 'error' => new RuntimeException('Locked')]];
		$refusal = new FlowItemsFailed(succeeded: [['item' => 'c']], failed: $failed);
		$noCause = new FlowItemsFailed(succeeded: [], failed: [['item' => 'a', 'error' => 'text']]);

		$this->assertSame('2 item(s) failed: Schema not found', $refusal->getMessage());
		$this->assertSame([['item' => 'c']], $refusal->succeeded);
		$this->assertSame($failed, $refusal->failed);
		$this->assertSame('1 item(s) failed', $noCause->getMessage());
		$this->assertSame('0 item(s) failed', (new FlowItemsFailed(succeeded: [], failed: []))->getMessage());
	}//end testFailedItemsCountAndNameTheFirstError()

	/**
	 * A blackout names what cannot be booked, the period with its dates and
	 * the working calendar.
	 *
	 * @return void
	 */
	public function testABlackoutNamesPeriodAndCalendar(): void {
		$period  = ['name' => 'Kerstreces', 'from' => '2026-12-24', 'to' => '2027-01-04'];
		$refusal = new CalendarBlackoutRefusal('gemeente', 'deadline', $period);

		$this->assertSame(
			"A deadline cannot be booked in 'Kerstreces' (2026-12-24 to 2027-01-04) on working calendar 'gemeente'.",
			$refusal->getMessage()
		);
		$this->assertSame('gemeente', $refusal->slug);
		$this->assertSame('deadline', $refusal->kind);
		$this->assertSame($period, $refusal->period);
	}//end testABlackoutNamesPeriodAndCalendar()

	/**
	 * A refused provider decision, a refused scheduled message and a refused
	 * record template keep the status they are answered with.
	 *
	 * @return void
	 */
	public function testStatusCarryingRefusals(): void {
		$decision = new DeclaredProviderDecisionRefused('Only an administrator decides.', 403);
		$message  = new ScheduledMessageRefusal('The time is in the past.', 400);
		$template = new RecordTemplateRefused(422, 'The template has errors.', [['path' => 'naam', 'message' => 'Missing.']]);

		$this->assertSame(403, $decision->getStatus());
		$this->assertSame('Only an administrator decides.', $decision->getMessage());
		$this->assertSame(400, $message->status);
		$this->assertSame(422, $template->getCode());
		$this->assertSame([['path' => 'naam', 'message' => 'Missing.']], $template->getFindings());
		$this->assertSame([], (new RecordTemplateRefused(404, 'Unknown.'))->getFindings());
	}//end testStatusCarryingRefusals()

	/**
	 * A refused harvest says whether it is an error or an expected skip, and
	 * publishes its reasons as constants.
	 *
	 * @return void
	 */
	public function testARefusedHarvestSaysWhetherItIsAnError(): void {
		$running  = new SourceHarvestRefused(SourceHarvestRefused::ALREADY_RUNNING, false);
		$noMapper = new SourceHarvestRefused(SourceHarvestRefused::MAPPING_MISSING, true);

		$this->assertFalse($running->isError());
		$this->assertSame('already-running', $running->getMessage());
		$this->assertTrue($noMapper->isError());
		$this->assertSame(
			['source-disabled', 'fetcher-missing', 'mapping-missing'],
			[SourceHarvestRefused::DISABLED, SourceHarvestRefused::FETCHER_MISSING, SourceHarvestRefused::MAPPING_MISSING]
		);
	}//end testARefusedHarvestSaysWhetherItIsAnError()

	/**
	 * A refused URL fetch keeps its reason; a moving document store is a 503
	 * naming its error and register.
	 *
	 * @return void
	 */
	public function testFileRefusals(): void {
		$fetch  = new UrlFetchRefused(UrlFetchRefused::TOO_LARGE, 'The file is larger than 50 MB.');
		$moving = new DocumentStoreMoving(7);

		$this->assertSame('too-large', $fetch->reason);
		$this->assertSame('The file is larger than 50 MB.', $fetch->getMessage());
		$this->assertSame(
			['refused-address', 'timeout', 'status', 'empty'],
			[UrlFetchRefused::REFUSED_ADDRESS, UrlFetchRefused::TIMEOUT, UrlFetchRefused::STATUS, UrlFetchRefused::EMPTY]
		);
		$this->assertSame(7, $moving->registerId);
		$this->assertSame(503, $moving->getCode());
		$this->assertSame('document-store-move', $moving->getMessage());
	}//end testFileRefusals()

	/**
	 * The two bare refusals keep the parent their callers catch them by.
	 *
	 * @return void
	 */
	public function testBareRefusalsKeepTheirParent(): void {
		$this->assertSame(RuntimeException::class, get_parent_class(ObjectGraphTransferRefusal::class));
		$this->assertSame(Exception::class, get_parent_class(FileActionRefusal::class));
		$this->assertSame('Refused.', (new FileActionRefusal('Refused.', 403))->getMessage());
	}//end testBareRefusalsKeepTheirParent()
	/**
	 * A plain stop ends the run as stopped with no error; an error stop
	 * fails it with its reason and keeps the check that stopped it.
	 *
	 * @return void
	 */
	public function testAStopEndsTheRunAsStoppedOrFailed(): void {
		$plain = new FlowStop();
		$error = new FlowStop('The amount is above the limit.', true, 'check-amount');

		$this->assertSame('stopped', $plain->getMessage());
		$this->assertFalse($plain->isError());
		$this->assertSame(FlowEngine::STATUS_STOPPED, $plain->runStatus());
		$this->assertNull($plain->runError());
		$this->assertNull($plain->checkId());
		$this->assertTrue($error->isError());
		$this->assertSame(FlowEngine::STATUS_FAILED, $error->runStatus());
		$this->assertSame('The amount is above the limit.', $error->runError());
		$this->assertSame('check-amount', $error->checkId());
	}//end testAStopEndsTheRunAsStoppedOrFailed()

	/**
	 * A suspension keeps when to resume, and has none when it waits for a
	 * person or a signal.
	 *
	 * @return void
	 */
	public function testASuspensionKeepsWhenToResume(): void {
		$at    = new \DateTime('2026-12-07T09:00:00Z');
		$timed = new FlowSuspension($at, 'waiting for the deadline');
		$open  = new FlowSuspension();

		$this->assertSame($at, $timed->getResumeAt());
		$this->assertSame('waiting for the deadline', $timed->getMessage());
		$this->assertNull($open->getResumeAt());
		$this->assertSame('suspended', $open->getMessage());
	}//end testASuspensionKeepsWhenToResume()
}//end class
