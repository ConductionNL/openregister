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
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRights;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRunner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileScannedWrite;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileStore;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Every planned write runs, in order, inside one run as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFileRunnerTest extends TestCase {

	public function testRunsEveryWriteInsideOneRunAsAndKeepsItemKeys(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('betalingen');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('runAs')->with($actor)->willReturnCallback(static fn (IUser $u, callable $op): mixed => $op());
		$objects->method('findSilent')->willReturn(new ObjectEntity());
		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturn(true);
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willReturn(['verdict' => 'clean']);
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->method('writeObjectFile')->willReturnCallback(function (ObjectEntity $o, string $name): File {
			$file = $this->createMock(File::class);
			$file->method('getId')->willReturn(strlen($name));
			$file->method('getName')->willReturn($name);
			return $file;
		});
		$store  = new WriteFileStore(
			new WriteFileRights($rights, $l10n),
			new WriteFileScannedWrite(new WriteFileGuard($l10n, $scanner), new WriteFileDisk(new WriteFileOnObject($objects, $files), $l10n))
		);
		$writes = [
			3 => ['uuid' => 'a', 'name' => 'one.txt', 'content' => 'x', 'share' => false],
			5 => ['uuid' => 'b', 'name' => 'three.txt', 'content' => 'y', 'share' => false],
		];

		$this->assertSame(
			[3 => ['id' => 7, 'name' => 'one.txt'], 5 => ['id' => 9, 'name' => 'three.txt']],
			(new WriteFileRunner($objects, $store))->run($writes, $actor)
		);
	}
}
