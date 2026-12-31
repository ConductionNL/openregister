<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: SubFlowRun (fan-out flag, the
 * child gets a copy of the parent token, a finished child's token values
 * merge back into the parent's), FlowStreamClosure (parks only when
 * suspended; each with-er returns a copy) and ExportRequest (page and
 * public flag set on copies; fromContract keeps the stored rows and
 * refuses a contract-only one).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCA\OpenRegister\Service\Export\ExportPage;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowStreamClosure;
use OCA\OpenRegister\Service\Flow\FlowStreamRef;
use OCA\OpenRegister\Service\Flow\FlowStreamRelease;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamClosure::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\ExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRelease::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportPage::class)]
final class ChildRunAndRequestObjectsTest extends TestCase {

	private function subFlowRun(array $config, array $context): SubFlowRun {
		return new SubFlowRun(new SubFlowTarget([], 'flow-1', []), $config, $context);
	}

	public function testOnlyATrueFlagFansOut(): void {
		$this->assertTrue($this->subFlowRun(['fanOut' => true], [])->fansOut());
		$this->assertFalse($this->subFlowRun(['fanOut' => 'true'], [])->fansOut());
		$this->assertFalse($this->subFlowRun([], [])->fansOut());
	}

	public function testTheChildGetsTheParentTokenValues(): void {
		$token = new FlowToken(['caseId' => 7]);
		$run = $this->subFlowRun([], [FlowToken::CONTEXT_KEY => $token]);

		$held = FlowRunQueueOptions::HELD_BY_CALLER;

		$child = $run->withChildToken(['input' => 1]);
		$this->assertSame(['input' => 1, FlowToken::CONTEXT_KEY => ['caseId' => 7], $held => true], $child);

		// A stored (array) token is read as a value bag; integer keys are dropped.
		$stored = $this->subFlowRun([], [FlowToken::CONTEXT_KEY => ['a' => 1, 0 => 'list']]);
		$this->assertSame([FlowToken::CONTEXT_KEY => ['a' => 1], $held => true], $stored->withChildToken([]));
		$this->assertSame([FlowToken::CONTEXT_KEY => [], $held => true], $this->subFlowRun([], [])->withChildToken([]));

		// A child the caller does not wait for is left to the worker.
		$this->assertSame([FlowToken::CONTEXT_KEY => [], $held => false], $this->subFlowRun(['wait' => false], [])->withChildToken([]));
	}

	public function testAFinishedChildMergesItsTokenBack(): void {
		$token = new FlowToken(['caseId' => 7, 'step' => 'start']);
		$run = $this->subFlowRun([], [FlowToken::CONTEXT_KEY => $token]);

		$child = new FlowRun();
		$child->setContext([FlowToken::CONTEXT_KEY => ['step' => 'done', 'result' => 'ok']]);
		$run->absorb($child);
		$this->assertSame(['caseId' => 7, 'step' => 'done', 'result' => 'ok'], $token->all());

		$empty = new FlowRun();
		$run->absorb($empty);
		$this->assertSame(['caseId' => 7, 'step' => 'done', 'result' => 'ok'], $token->all());
	}

	public function testAClosureParksOnlyWhenSuspended(): void {
		$release = new FlowStreamRelease([], 'owner', true);
		$stream = new FlowStreamRef('s-1');

		$this->assertTrue((new FlowStreamClosure($stream, FlowRun::STATUS_SUSPENDED, $release))->parks());
		$this->assertFalse((new FlowStreamClosure($stream, 'completed', $release))->parks());
	}

	public function testClosureWithersReturnCopies(): void {
		$closure = new FlowStreamClosure(new FlowStreamRef('s-1'), FlowRun::STATUS_SUSPENDED, new FlowStreamRelease([], 'owner', true));
		$at = new DateTime('2026-12-24 09:00:00');

		$this->assertNull($closure->resumeAt());
		$this->assertNull($closure->error());

		$waking = $closure->wakingAt($at);
		$this->assertSame($at, $waking->resumeAt());
		$this->assertNull($closure->resumeAt());

		$failed = $waking->because('timer lost');
		$this->assertSame('timer lost', $failed->error());
		$this->assertSame($at, $failed->resumeAt());
		$this->assertNull($waking->error());
		$this->assertNull($failed->wakingAt(null)->resumeAt());
	}

	public function testAnExportRequestSetsPageAndAudienceOnCopies(): void {
		$request = new ExportRequest();
		$this->assertNull($request->page());
		$this->assertFalse($request->isForThePublic());

		$page = new ExportPage(3);
		$paged = $request->withPage($page);
		$this->assertSame($page, $paged->page());
		$this->assertNull($request->page());

		$public = $paged->forThePublic();
		$this->assertTrue($public->isForThePublic());
		$this->assertSame($page, $public->page());
		$this->assertFalse($paged->isForThePublic());
	}

	public function testFromContractKeepsTheStoredRows(): void {
		$register = new Register();
		$schema = new Schema();
		$user = $this->createMock(IUser::class);

		$request = ExportRequest::fromContract(new ObjectExportRequest($register, $schema, ['status' => 'open'], $user));
		$this->assertSame($register, $request->register);
		$this->assertSame($schema, $request->schema);
		$this->assertSame(['status' => 'open'], $request->filters);
		$this->assertSame($user, $request->currentUser);
		$this->assertNull($request->page());
		$this->assertFalse($request->isForThePublic());

		$bare = ExportRequest::fromContract(new ObjectExportRequest());
		$this->assertNull($bare->register);
		$this->assertNull($bare->schema);
	}

	public function testFromContractRefusesAContractOnlySchema(): void {
		$this->expectException(InvalidArgumentException::class);
		ExportRequest::fromContract(new ObjectExportRequest(null, $this->createMock(SchemaInterface::class)));
	}
}
