<?php

/**
 * AuditTrailReader: each item's trail read as the run's acting identity, one
 * entry under a named output, item indexes kept, and the refusals that fail
 * the step instead of completing it empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemShape
 * @uses \OCA\OpenRegister\Service\Flow\FlowItems
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemOptions
 * @uses \OCA\OpenRegister\Service\Flow\FlowNodeCall
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueRenderer
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueTemplate
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\AuditTrailRendering
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\AuditTrailTarget
 */
final class AuditTrailReaderTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private AuditTrailReader $reader;

	/**
	 * Who each runAs() call ran as, in order.
	 *
	 * @var list<string>
	 */
	private array $actedAs = [];

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$this->actedAs[] = $user->getUID();
				return $operation();
			}
		);
		$this->objects->method('findSilent')->willReturnCallback(
			static function (string $id): ObjectEntity {
				$entity = new ObjectEntity();
				$entity->setUuid('uuid-' . $id);
				return $entity;
			}
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				if ($uid === 'nobody') {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($uid !== 'gone');
				return $user;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$this->reader = new AuditTrailReader(objects: $this->objects, userManager: $users, l10n: $l10n);
	}//end setUp()

	/**
	 * Every item gets its own object's trail, read as the trimmed acting identity, and keeps its index.
	 *
	 * @return void
	 */
	public function testEachItemGetsItsOwnTrailReadAsTheActingIdentity(): void {
		$this->objects->expects($this->exactly(2))->method('getLogs')->willReturnCallback(
			static fn (string $uuid, array $filters): array => [['object' => $uuid, 'filters' => $filters]]
		);
		$call = new FlowNodeCall(
			items: [3 => [FlowItems::JSON => ['id' => 'a']], 7 => [FlowItems::JSON => ['id' => 'b']]],
			config: ['object' => '{{id}}'],
			context: ['runAs' => ' alice ']
		);

		$out = $this->reader->read(call: $call);

		$this->assertSame([['object' => 'uuid-a', 'filters' => []]], $out[0][FlowItems::JSON]['auditTrail']);
		$this->assertSame([['object' => 'uuid-b', 'filters' => []]], $out[1][FlowItems::JSON]['auditTrail']);
		$this->assertSame(['alice', 'alice'], $this->actedAs);
		$this->assertSame([0, 1], array_keys($out));
		$this->assertSame(['item' => 3], $out[0][FlowItems::PAIRED_ITEM]);
		$this->assertSame(['item' => 7], $out[1][FlowItems::PAIRED_ITEM]);
	}//end testEachItemGetsItsOwnTrailReadAsTheActingIdentity()

	/**
	 * One entry lands as a single record under the named output.
	 *
	 * @return void
	 */
	public function testOneEntryLandsUnderTheNamedOutput(): void {
		$this->objects->method('getLogs')->with('uuid-a', ['uuid' => 'e2'])->willReturn([['uuid' => 'e2']]);
		$call = new FlowNodeCall(
			items: [[FlowItems::JSON => ['id' => 'a']]],
			config: ['object' => '{{id}}', 'entry' => 'e2', 'output' => ' history '],
			context: ['runAs' => 'alice']
		);

		$json = $this->reader->read(call: $call)[0][FlowItems::JSON];

		$this->assertSame(['uuid' => 'e2'], $json['history']);
		$this->assertArrayNotHasKey('auditTrail', $json);
	}//end testOneEntryLandsUnderTheNamedOutput()

	/**
	 * An entry that matches more than one record is not a single entry and fails the step.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotExactlyOneRecordFails(): void {
		$this->objects->method('getLogs')->willReturn([['uuid' => 'e2'], ['uuid' => 'e3']]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object "a" has no audit-trail entry "e2".');

		$this->reader->read(call: new FlowNodeCall(
			items: [[FlowItems::JSON => ['id' => 'a']]],
			config: ['object' => '{{id}}', 'entry' => 'e2'],
			context: ['runAs' => 'alice']
		));
	}//end testAnEntryThatIsNotExactlyOneRecordFails()

	/**
	 * A failed trail read fails the step, keeping the cause.
	 *
	 * @return void
	 */
	public function testAFailedReadFailsTheStepWithItsCause(): void {
		$cause = new RuntimeException('database gone');
		$this->objects->method('getLogs')->willThrowException($cause);

		try {
			$this->reader->read(call: new FlowNodeCall(items: [[FlowItems::JSON => []]], config: ['object' => 'a'], context: ['runAs' => 'alice']));
			$this->fail('A failed read must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertSame('The audit-trail step could not read object "a": database gone', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAFailedReadFailsTheStepWithItsCause()

	/**
	 * A run without an acting identity, or with one that is unknown or disabled, reads nothing.
	 *
	 * @return void
	 */
	public function testARunWithoutAUsableIdentityReadsNothing(): void {
		$this->objects->expects($this->never())->method('getLogs');
		$refused = [];
		foreach ([[], ['runAs' => '  '], ['runAs' => 'nobody'], ['runAs' => 'gone']] as $context) {
			try {
				$this->reader->read(call: new FlowNodeCall(items: [[FlowItems::JSON => []]], config: ['object' => 'a'], context: $context));
			} catch (RuntimeException $e) {
				$refused[] = $e->getMessage();
			}
		}

		$this->assertCount(4, $refused);
		$this->assertStringContainsString('has no acting identity', $refused[0]);
		$this->assertStringContainsString('has no acting identity', $refused[1]);
		$this->assertStringContainsString('"nobody" (runAs) is not an enabled user account', $refused[2]);
		$this->assertStringContainsString('"gone" (runAs) is not an enabled user account', $refused[3]);
	}//end testARunWithoutAUsableIdentityReadsNothing()
}//end class
