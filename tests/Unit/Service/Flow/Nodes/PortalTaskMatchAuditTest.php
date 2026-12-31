<?php

/**
 * PortalTaskMatchAudit: the entry that records which party a portal task was matched to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\Nodes\PortalTaskMatchAudit;
use OCA\OpenRegister\Service\Flow\Nodes\PortalTaskRound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskMatchAudit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskRound::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
final class PortalTaskMatchAuditTest extends TestCase {

	public function testTheEntryNamesTheTaskTheRoleTheCaseTheMatchedPartyAndTheCycle(): void {
		$task = new Task();
		$task->setUuid('task-1');
		$round = (new PortalTaskRound([['id' => 1]], ['title' => 't']))->withParty(partyReference: 'party-9');

		$entry = (new PortalTaskMatchAudit(round: $round, actor: 'mila'))->entry(task: $task, match: ['role' => 'applicant', 'caseUuid' => 'case-4']);

		$this->assertSame('task-1', $entry->uuid);
		$this->assertSame('match', $entry->action);
		$this->assertSame('mila', $entry->actor);
		$this->assertSame("Matched party role 'applicant' on case 'case-4' to 'party-9' (cycle 1).", $entry->reason);
	}//end testTheEntryNamesTheTaskTheRoleTheCaseTheMatchedPartyAndTheCycle()

	public function testARunWithoutAnActingIdentityKeepsItNull(): void {
		$task = new Task();
		$task->setUuid('task-2');
		$round = (new PortalTaskRound([], []))->withParty(partyReference: 'party-1');

		$entry = (new PortalTaskMatchAudit(round: $round, actor: null))->entry(task: $task, match: ['role' => 'r', 'caseUuid' => 'c']);

		$this->assertNull($entry->actor);
	}//end testARunWithoutAnActingIdentityKeepsItNull()
}//end class
