<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileActors;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileExecution;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePlanner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePreparation;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRights;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRunner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileScannedWrite;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileStore;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The write-file pipeline in order: plan all, check the right, scan, write, record, report.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileExecutionTest extends TestCase {

	/** @var list<string> */
	private array $log = [];

	private bool $mayUpdate = true;

	private function execution(): WriteFileExecution {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$user->method('getUID')->willReturn('betalingen');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(function (IUser $u, callable $op): mixed {
			$this->log[] = 'runAs';
			return $op();
		});
		$objects->method('findSilent')->willReturnCallback(static function (string $id): ObjectEntity {
			$o = new ObjectEntity();
			$o->setUuid($id);
			return $o;
		});
		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturnCallback(function (): bool {
			$this->log[] = 'right';
			return $this->mayUpdate;
		});
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willReturnCallback(function (): array {
			$this->log[] = 'scan';
			return ['verdict' => 'clean'];
		});
		$scanner->method('record')->willReturnCallback(function (int $id): bool {
			$this->log[] = 'record:' . $id;
			return true;
		});
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->method('writeObjectFile')->willReturnCallback(function (ObjectEntity $o, string $name): File {
			$this->log[] = 'write:' . $name;
			$file = $this->createMock(File::class);
			$file->method('getId')->willReturn(count($this->log));
			$file->method('getName')->willReturn($name);
			return $file;
		});

		$store = new WriteFileStore(
			new WriteFileRights($rights, $l10n),
			new WriteFileScannedWrite(new WriteFileGuard($l10n, $scanner), new WriteFileDisk(new WriteFileOnObject($objects, $files), $l10n))
		);
		return new WriteFileExecution(
			new WriteFilePreparation(new WriteFilePlanner($l10n), new WriteFileActors($users, $l10n)),
			new WriteFileRunner($objects, $store)
		);
	}

	private function call(array $items): FlowNodeCall {
		return new FlowNodeCall(items: $items, config: ['fileName' => '{{n}}.txt'], context: ['runAs' => 'betalingen']);
	}

	public function testChecksScansWritesAndRecordsInOrderPerItem(): void {
		$items  = [['json' => ['uuid' => 'a', 'n' => '1', 'content' => 'x']], ['json' => ['uuid' => 'b', 'n' => '2', 'content' => 'y']]];
		$result = $this->execution()->run($this->call($items));

		$this->assertSame(['runAs', 'right', 'scan', 'write:1.txt', 'record:4', 'right', 'scan', 'write:2.txt', 'record:8'], $this->log);
		$this->assertSame('1.txt', $result[0]['json'][\OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode::OUTPUT_KEY]['name']);
		$this->assertSame('2.txt', $result[1]['json'][\OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode::OUTPUT_KEY]['name']);
		$this->assertSame('a', $result[0]['json']['uuid']);
	}

	public function testABadItemPlansFirstSoNothingIsWritten(): void {
		$items = [['json' => ['uuid' => 'a', 'n' => '1', 'content' => 'x']], ['json' => ['n' => '2', 'content' => 'y']]];
		try {
			$this->execution()->run($this->call($items));
			$this->fail('Expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('Item 1 names no object', $e->getMessage());
		}
		$this->assertSame([], $this->log);
	}

	public function testARefusedRightWritesNothingAndScansNothing(): void {
		$this->mayUpdate = false;
		try {
			$this->execution()->run($this->call([['json' => ['uuid' => 'a', 'n' => '1', 'content' => 'x']]]));
			$this->fail('Expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('may not change object a', $e->getMessage());
		}
		$this->assertSame(['runAs', 'right'], $this->log);
	}
}
