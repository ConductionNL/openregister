<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for value-object methods no test named: MailboxPage (cursor,
 * clamped limit, one row more fetched to know there is a next page),
 * ObjectSearchHit (ids from @self before the top level, app label copied),
 * ZaaktypeSkeletonDraft (last stage and milestone, the report),
 * ApprovalChoice::excludesRecords and AnonymisationPlan::touchesAnything.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\ApprovalChoice;
use OCA\OpenRegister\Service\Case\ZaaktypeSkeletonDraft;
use OCA\OpenRegister\Service\MailboxPage;
use OCA\OpenRegister\Service\Search\ObjectSearchHit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\MailboxPage::class)]
#[CoversClass(\OCA\OpenRegister\Service\Search\ObjectSearchHit::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\ZaaktypeSkeletonDraft::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\ApprovalChoice::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\AnonymisationPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisedPayload::class)]
final class PagingAndPlanObjectsTest extends TestCase {

	public function testMailboxPageDefaultsAndCursor(): void {
		$page = new MailboxPage(3, 'INBOX');

		$this->assertSame(0, $page->cursorId());
		$this->assertSame(1, $page->limit());
		$this->assertSame(2, $page->fetchSize());
		$this->assertSame(0, $page->startingAfter('', 10)->cursorId());
		$this->assertSame(120, $page->startingAfter('120', 10)->cursorId());
	}

	public function testMailboxPageCopiesAndClampsItsLimit(): void {
		$page = (new MailboxPage(3, 'INBOX'))->startingAfter('7', 50);

		$this->assertSame(50, $page->limit());
		$this->assertSame(51, $page->fetchSize());
		$clamped = $page->withLimitAtMost(20);
		$this->assertSame(20, $clamped->limit());
		$this->assertSame(7, $clamped->cursorId());
		$this->assertSame(50, $page->limit());
		$this->assertSame(50, $page->withLimitAtMost(100)->limit());
		$this->assertSame(1, $page->withLimitAtMost(0)->limit());
		$this->assertSame(1, (new MailboxPage(3, 'INBOX'))->startingAfter(null, -5)->withLimitAtMost(10)->limit());
		$this->assertSame('INBOX', $clamped->mailbox);
		$this->assertSame(3, $clamped->accountId);
	}

	public function testObjectSearchHitPrefersSelfMetadata(): void {
		$hit = new ObjectSearchHit(['id' => 'top', 'register' => 1, 'schema' => 2, '@self' => ['id' => 'self', 'register' => '5', 'schema' => 6]]);

		$this->assertSame(['uuid' => 'self', 'register' => 5, 'schema' => 6], $hit->ids());
		$this->assertNull($hit->appLabel());
	}

	public function testObjectSearchHitFallsBackToTheTopLevel(): void {
		$this->assertSame(
			['uuid' => 'top', 'register' => 1, 'schema' => 2],
			(new ObjectSearchHit(['id' => 'top', 'register' => 1, 'schema' => 2, '@self' => 'not metadata']))->ids()
		);
		$this->assertSame(['uuid' => '', 'register' => 0, 'schema' => 0], (new ObjectSearchHit([]))->ids());
		$this->assertSame([], (new ObjectSearchHit(['@self' => 'x']))->selfData());
	}

	public function testObjectSearchHitWithAppLabelIsACopy(): void {
		$hit = new ObjectSearchHit(['id' => 'a']);
		$labelled = $hit->withAppLabel('Dossiers');

		$this->assertSame('Dossiers', $labelled->appLabel());
		$this->assertNull($hit->appLabel());
		$this->assertSame(['id' => 'a'], $labelled->object());
	}

	public function testZaaktypeSkeletonDraft(): void {
		$draft = new ZaaktypeSkeletonDraft(['title' => 'Vergunning']);
		$this->assertNull($draft->lastMilestoneKey());

		$draft->items[] = ['key' => 'stage-1', 'children' => [['key' => 'm0'], ['key' => 'm1']]];
		$draft->items[] = ['key' => 'stage-2', 'children' => [['key' => 'n0'], ['key' => 'n1'], ['key' => 'n2']]];
		$draft->note('doorlooptijd', ['mapped', 'P8W', 'none']);

		$this->assertSame('stage-2', $draft->lastStage()['key']);
		$this->assertSame('n1', $draft->lastMilestoneKey());
		$this->assertSame(
			[
				'draft' => true,
				'definition' => ['settings' => ['title' => 'Vergunning'], 'items' => $draft->items],
				'report' => [['element' => 'doorlooptijd', 'status' => 'mapped', 'reason' => 'P8W', 'action' => 'none']],
			],
			$draft->result()
		);
	}

	public function testApprovalChoiceExcludesRecordsOnlyForAPartialApprovalWithIds(): void {
		$this->assertFalse((new ApprovalChoice())->excludesRecords());
		$this->assertFalse((new ApprovalChoice('approve_all', ['a']))->excludesRecords());
		$this->assertFalse((new ApprovalChoice('approve_partial', []))->excludesRecords());
		$this->assertTrue((new ApprovalChoice('approve_partial', ['a'], ['a' => 'still in use']))->excludesRecords());
	}

	public function testAnonymisationPlanTouchesAnythingOnlyWithChanges(): void {
		$changed = new AnonymisationPlan('u', 'default', new AnonymisedPayload(['n' => 'Sanne'], ['n' => 'x'], ['n'], []), 'f');
		$untouched = new AnonymisationPlan('u', 'default', new AnonymisedPayload(['n' => 'x'], ['n' => 'x'], [], ['n']), 'f');

		$this->assertTrue($changed->touchesAnything());
		$this->assertSame(['n' => 'x'], $changed->after);
		$this->assertFalse($untouched->touchesAnything());
		$this->assertSame(['n'], $untouched->keptProperties);
	}
}
