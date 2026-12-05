<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * `openregister.write-file` writes one file per item onto an object, and fails
 * the step, writing nothing, when it cannot.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileNodeTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private ObjectUpdateRightsInterface&MockObject $rights;

	private ObjectFileWriterInterface&MockObject $files;

	private ?UploadMalwareCheckInterface $scanner;

	/**
	 * The file ids a verdict was recorded for.
	 *
	 * @var list<int>
	 */
	private array $recorded = [];

	/**
	 * The uploads the file service received, per object uuid.
	 *
	 * @var list<array{0: string, 1: FileUpload}>
	 */
	private array $written = [];

	protected function setUp(): void {
		parent::setUp();
		$this->written = [];
		$this->recorded = [];
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willReturn(['verdict' => 'clean', 'engine' => 'test', 'scannedAt' => '2026-12-05T09:00:00+00:00', 'members' => 0]);
		$scanner->method('record')->willReturnCallback(
			function (int $fileId, array $verdict): bool {
				$this->recorded[] = $fileId;
				return true;
			}
		);
		$this->scanner = $scanner;
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $op): mixed => $op());
		$this->objects->method('findSilent')->willReturnCallback(
			static function (string $id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($id);
				return $object;
			}
		);
		$this->rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$this->rights->method('mayUpdateObject')->willReturn(true);
		$this->files = $this->createMock(ObjectFileWriterInterface::class);
		$this->files->method('writeObjectFile')->willReturnCallback(
			function (ObjectEntity $object, string $fileName, string $content, bool $share=false): File {
				$this->written[] = [(string)$object->getUuid(), new FileUpload(fileName: $fileName, content: $content, share: $share)];
				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn(40 + count($this->written));
				$file->method('getName')->willReturn($fileName);
				return $file;
			}
		);
	}//end setUp()

	private function node(): WriteFileNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('betalingen');
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($uid === 'betalingen' ? $user : null));

		return new WriteFileNode(
			$this->objects,
			$this->rights,
			$this->files,
			$users,
			new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)),
			$this->scanner
		);
	}//end node()

	/**
	 * Run the node.
	 *
	 * @param list<array<string, mixed>> $jsons  The items' json.
	 * @param array<string, mixed>       $config The config.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fire(array $jsons, array $config): array {
		$items = array_map(static fn (array $json): array => ['json' => $json], $jsons);

		return $this->node()->execute(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'betalingen']));
	}//end fire()

	public function testItIsTheWriteFileType(): void {
		$this->assertSame('openregister.write-file', $this->node()->getId());
	}//end testItIsTheWriteFileType()

	public function testEachItemWritesItsContentOnItsObjectAndReportsTheFile(): void {
		$out = $this->fire(
			[['uuid' => 'case-1', 'number' => 'Z-1', 'content' => 'hello'], ['uuid' => 'case-2', 'number' => 'Z-2', 'content' => 'world']],
			['fileName' => 'note-{{number}}.txt']
		);

		$this->assertSame(['case-1', 'note-Z-1.txt', 'hello'], [$this->written[0][0], $this->written[0][1]->fileName, $this->written[0][1]->content]);
		$this->assertSame(['case-2', 'note-Z-2.txt', 'world'], [$this->written[1][0], $this->written[1][1]->fileName, $this->written[1][1]->content]);
		$this->assertSame(['id' => 41, 'name' => 'note-Z-1.txt'], $out[0]['json']['writtenFile']);
		$this->assertSame([41, 42], $this->recorded, 'Each written file carries its scan verdict.');
	}//end testEachItemWritesItsContentOnItsObjectAndReportsTheFile()

	public function testBase64ContentIsDecodedAndTheObjectCanBeNamed(): void {
		$this->fire([['pdf' => base64_encode('%PDF-1.7')]], ['fileName' => 'a.pdf', 'content' => '{{pdf}}', 'encoding' => 'base64', 'uuid' => 'case-9']);

		$this->assertSame('case-9', $this->written[0][0]);
		$this->assertSame('%PDF-1.7', $this->written[0][1]->content);
	}//end testBase64ContentIsDecodedAndTheObjectCanBeNamed()

	public function testAPathInTheNameIsCutToTheBaseName(): void {
		$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => '../../etc/passwd']);

		$this->assertSame('passwd', $this->written[0][1]->fileName);
	}//end testAPathInTheNameIsCutToTheBaseName()

	public function testNoContentFailsTheStepAndWritesNothing(): void {
		try {
			$this->fire([['uuid' => 'case-1', 'content' => 'x'], ['uuid' => 'case-2']], ['fileName' => 'a.txt']);
			$this->fail('A missing content must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('no content', $e->getMessage());
		}

		$this->assertSame([], $this->written, 'Every item is checked before the first write.');
	}//end testNoContentFailsTheStepAndWritesNothing()

	public function testAnItemWithoutAnObjectFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('names no object');

		$this->fire([['content' => 'x']], ['fileName' => 'a.txt']);
	}//end testAnItemWithoutAnObjectFailsTheStep()

	public function testInvalidBase64FailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not valid base64');

		$this->fire([['uuid' => 'case-1', 'content' => '%%%']], ['fileName' => 'a.bin', 'encoding' => 'base64']);
	}//end testInvalidBase64FailsTheStep()

	public function testNoRightOnTheObjectFailsTheStep(): void {
		$this->rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$this->rights->method('mayUpdateObject')->willReturn(false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('may not change object case-1');

		$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => 'a.txt']);
	}//end testNoRightOnTheObjectFailsTheStep()

	public function testARefusedWriteFailsTheStepNamingTheFile(): void {
		$this->files = $this->createMock(ObjectFileWriterInterface::class);
		$this->files->method('writeObjectFile')->willThrowException(new RuntimeException('quota exceeded'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"a.txt" could not be written on object case-1: quota exceeded');

		$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => 'a.txt']);
	}//end testARefusedWriteFailsTheStepNamingTheFile()

	public function testAConfigWithoutAFileNameIsRefusedAtSave(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->node()->validateConfig(['content' => '{{x}}']);
	}//end testAConfigWithoutAFileNameIsRefusedAtSave()

	public function testARunActingAsNobodyFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('acts as nobody');

		$this->node()->execute(new FlowNodeCall(items: [['json' => ['uuid' => 'c', 'content' => 'x']]], config: ['fileName' => 'a.txt'], context: []));
	}//end testARunActingAsNobodyFailsTheStep()

	public function testWithoutAScannerNothingIsWritten(): void {
		$this->scanner = null;

		try {
			$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => 'a.txt']);
			$this->fail('Without files_antivirus the write must fail.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('files_antivirus', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testWithoutAScannerNothingIsWritten()

	public function testBytesTheScannerRefusesAreNotWritten(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willThrowException(new RuntimeException('Eicar-Test-Signature'));
		$this->scanner = $scanner;

		try {
			$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => 'a.txt']);
			$this->fail('A refused scan must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('Eicar-Test-Signature', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testBytesTheScannerRefusesAreNotWritten()
}//end class
