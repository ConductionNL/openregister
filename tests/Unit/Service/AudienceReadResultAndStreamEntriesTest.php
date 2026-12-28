<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of TimelineAudience (who may read a group-restricted entry, the
 * audienceGroups payload rules, and that a named-group entry cannot be public),
 * ObjectReadResult (which headers a batched read keeps, the problem instance
 * rewrite, the 422 and 500 answers) and FlowStreamEntries seeding, coverage
 * and unassigned tokens.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ObjectReadResult;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Service\Flow\FlowRunValues;
use OCA\OpenRegister\Service\Flow\FlowStreamEntries;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadResult::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowStream::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException::class)]
final class AudienceReadResultAndStreamEntriesTest extends TestCase {

	private function audience(?array $readerGroups, bool $withGroups = true): TimelineAudience {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($readerGroups !== null) {
			$user = $this->createMock(IUser::class);
		}
		$session->method('getUser')->willReturn($user);
		$groups = null;
		if ($withGroups === true) {
			$groups = $this->createMock(IGroupManager::class);
			$groups->method('getUserGroupIds')->willReturn($readerGroups ?? []);
		}
		return new TimelineAudience($session, $groups);
	}//end audience()

	private function refusal(callable $act): string {
		try {
			$act();
		} catch (TimelineValidationException $e) {
			return (string) $e->getErrors()['audienceGroups'];
		}
		$this->fail('No refusal');
	}//end refusal()

	public function testReadersNeedOneSharedGroupUnlessTheEntryNamesNone(): void {
		$reader = $this->audience(['staff', 7, ' ops ']);

		$this->assertSame(['staff', '7', ' ops '], $reader->readerGroups());
		$this->assertTrue($reader->mayReadGroups([]));
		$this->assertTrue($reader->mayReadGroups(['board', 'staff']));
		$this->assertTrue($reader->mayReadGroups(['7']));
		$this->assertFalse($reader->mayReadGroups(['board']));
		$this->assertTrue($reader->canRestrict());

		$entry = new TimelineEntry();
		$entry->setAudienceGroupList(['board']);
		$this->assertFalse($reader->mayRead($entry));

		$anonymous = $this->audience(null);
		$this->assertSame([], $anonymous->readerGroups());
		$this->assertFalse($anonymous->mayReadGroups(['staff']));

		$noGroups = $this->audience(['staff'], false);
		$this->assertSame([], $noGroups->readerGroups());
		$this->assertFalse($noGroups->canRestrict());
	}//end testReadersNeedOneSharedGroupUnlessTheEntryNamesNone()

	public function testPayloadIsAListOfTrimmedUniqueGroupIds(): void {
		$audience = $this->audience([]);

		$this->assertSame([], $audience->fromPayload(null));
		$this->assertSame([], $audience->fromPayload([]));
		$this->assertSame(['staff', 'board'], $audience->fromPayload([' staff ', 'board', 'staff']));
		$this->assertSame([str_repeat('g', 64)], $audience->fromPayload([str_repeat('g', 64)]));

		$list = 'audienceGroups must be a list of group ids';
		$this->assertSame($list, $this->refusal(fn () => $audience->fromPayload('staff')));
		$this->assertSame($list, $this->refusal(fn () => $audience->fromPayload(['a' => 'staff'])));

		$id = 'Every audience group must be a group id';
		foreach ([[' '], [3], ['a,b'], [str_repeat('g', 65)]] as $bad) {
			$this->assertSame($id, $this->refusal(fn () => $audience->fromPayload($bad)));
		}
	}//end testPayloadIsAListOfTrimmedUniqueGroupIds()

	public function testNamedGroupsCannotBePublicAndNeedAGroupBackend(): void {
		$entry = new TimelineEntry();
		$entry->setVisibility('internal');
		$this->audience([])->writeRequested($entry, ['audienceGroups' => ['staff']]);
		$this->assertSame(['staff'], $entry->audienceGroupList());

		$this->audience([])->writeRequested($entry, ['audienceGroups' => []]);
		$this->assertSame(['staff'], $entry->audienceGroupList());
		$this->audience([])->writeOnto($entry, [], 'public');
		$this->assertSame([], $entry->audienceGroupList());

		$public = new TimelineEntry();
		$public->setVisibility('public');
		$this->audience([])->writeOnto($public, null, 'public');
		$this->assertSame([], $public->audienceGroupList());
		$this->assertSame(
			'An entry for named groups is internal and cannot be public',
			$this->refusal(fn () => $this->audience([])->writeRequested($public, ['audienceGroups' => ['staff']]))
		);
		$this->assertSame(
			'This instance cannot restrict an entry to groups',
			$this->refusal(fn () => $this->audience([], false)->writeRequested($entry, ['audienceGroups' => ['staff']]))
		);
		$this->audience([], false)->writeRequested($entry, []);
	}//end testNamedGroupsCannotBePublicAndNeedAGroupBackend()

	public function testReadResultKeepsOnlyReadHeaders(): void {
		$result = new ObjectReadResult($this->createMock(LoggerInterface::class));
		$response = new JSONResponse(['id' => 1], 200);
		$response->setHeaders(
			['ETag' => '"a"', 'X-OR-Took' => '3', 'X-OpenRegister-Cache' => 'hit', 'X-Debug' => 'no', 'Content-Language' => 'nl']
		);

		$read = $result->fromResponse($response, '/api/objects/r/s?x=1');
		$this->assertSame(200, $read['status']);
		$this->assertSame(['id' => 1], $read['data']);
		foreach (['ETag' => '"a"', 'X-OR-Took' => '3', 'X-OpenRegister-Cache' => 'hit', 'Content-Language' => 'nl'] as $name => $value) {
			$this->assertSame($value, $read['headers'][$name], $name);
		}
		$this->assertArrayNotHasKey('X-Debug', $read['headers']);
		$this->assertNull($result->fromResponse(new Response(), '/x')['data']);

		$this->assertTrue($result->isReadHeader('Sunset'));
		$this->assertTrue($result->isReadHeader('api-version'));
		$this->assertFalse($result->isReadHeader('x-or'));
		$this->assertFalse($result->isReadHeader('content-type'));
	}//end testReadResultKeepsOnlyReadHeaders()

	public function testProblemInstanceIsTheUriWithoutItsQuery(): void {
		$result  = new ObjectReadResult($this->createMock(LoggerInterface::class));
		$problem = ['type' => 't', 'instance' => '/internal'];

		$this->assertSame('/api/o/1', $result->withReadInstance(['status' => 404, 'data' => $problem], '/api/o/1?_extend=x')['data']['instance']);
		$this->assertSame('/api/o/1', $result->withReadInstance(['status' => 400, 'data' => $problem], '/api/o/1')['data']['instance']);
		$this->assertSame('/internal', $result->withReadInstance(['status' => 399, 'data' => $problem], '/api/o/1')['data']['instance']);
		$this->assertSame(['instance' => '/i'], $result->withReadInstance(['status' => 404, 'data' => ['instance' => '/i']], '/u')['data']);
		$this->assertSame(['type' => 't'], $result->withReadInstance(['status' => 404, 'data' => ['type' => 't']], '/u')['data']);
		$this->assertSame('x', $result->withReadInstance(['status' => 500, 'data' => 'x'], '/u')['data']);
	}//end testProblemInstanceIsTheUriWithoutItsQuery()

	public function testNotBatchableAndServerError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('[ObjectReadBatch] A batched list read failed: boom');
		$result = new ObjectReadResult($logger);

		$refused = $result->notBatchable('a cursor');
		$this->assertSame(422, $refused->getStatus());
		$this->assertSame(['error' => 'A read with a cursor is sent as its own GET', 'batchable' => false], $refused->getData());

		$failed = $result->serverError(new RuntimeException('boom'));
		$this->assertSame(500, $failed->getStatus());
		$this->assertSame(['error' => 'The read could not be answered'], $failed->getData());
	}//end testNotBatchableAndServerError()

	public function testSeedPutsTheFirstPlaceOnTheRootAndTheRestOnChildren(): void {
		$entries = new FlowStreamEntries('run-1');
		$root    = FlowRunValues::streamIdFor('run-1', FlowStream::ROOT_PATH);
		$second  = FlowRunValues::streamIdFor('run-1', '0001.0002');
		$third   = FlowRunValues::streamIdFor('run-1', '0001.0003');

		$seeded = $entries->seed([], ['a', 'b', 'c']);
		$this->assertSame([$root, $second, $third], array_keys($seeded));
		$this->assertSame(
			['id' => $root, 'path' => FlowStream::ROOT_PATH, 'parent' => null, 'place' => 'a', 'status' => FlowRun::STATUS_QUEUED],
			$seeded[$root]
		);
		$this->assertSame(
			['id' => $third, 'path' => '0001.0003', 'parent' => $root, 'place' => 'c', 'status' => FlowRun::STATUS_QUEUED],
			$seeded[$third]
		);

		$this->assertSame('a', $entries->ref($seeded, $root)->place);
		$this->assertSame($root, $entries->ref($seeded, $second)->parent);
		$other = ['x' => ['id' => 'x', 'path' => '0009', 'parent' => null, 'place' => 'z', 'status' => 'running']];
		$this->assertSame(['x', $root], array_keys($entries->seed($other, ['a'])));

		$missing = $entries->ref($seeded, 'nope');
		$this->assertSame([FlowStream::ROOT_PATH, null, null], [$missing->path, $missing->parent, $missing->place]);
	}//end testSeedPutsTheFirstPlaceOnTheRootAndTheRestOnChildren()

	public function testCoveredAndUnassignedTokens(): void {
		$entries = new FlowStreamEntries('run-1');
		$covered = $entries->covered([['place' => 'b'], ['place' => null], ['place' => 'b'], ['place' => 'a']]);

		$this->assertSame(['b' => 2, 'a' => 1], $covered);
		$this->assertSame(['a', 'b', 'c', 'c'], $entries->unassigned(['c' => 2, 'b' => '3', 'a' => 2], $covered));
		$this->assertSame([], $entries->unassigned(['b' => 1], $covered));
		$this->assertSame(['1'], $entries->unassigned([1 => 1], []));
	}//end testCoveredAndUnassignedTokens()
}//end class
