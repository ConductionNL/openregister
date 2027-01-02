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
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileActors;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileExecution;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePlanner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePreparation;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRights;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRunner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileScannedWrite;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileStore;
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
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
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
		$record = function (ObjectEntity $object, string $fileName, string $content, bool $share): File {
			$this->written[] = [(string)$object->getUuid(), new FileUpload(fileName: $fileName, content: $content, share: $share)];
			$file = $this->createMock(File::class);
			$file->method('getId')->willReturn(40 + count($this->written));
			$file->method('getName')->willReturn($fileName);
			return $file;
		};
		$this->files->method('writeObjectFile')->willReturnCallback(
			static fn (ObjectEntity $object, string $fileName, string $content): File => $record($object, $fileName, $content, false)
		);
		$this->files->method('writeSharedObjectFile')->willReturnCallback(
			static fn (ObjectEntity $object, array $file): File => $record($object, $file['name'], $file['content'], true)
		);
	}//end setUp()

	private function node(): WriteFileNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('betalingen');
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$disabled = $this->createMock(IUser::class);
		$disabled->method('getUID')->willReturn('vertrokken');
		$disabled->method('isEnabled')->willReturn(false);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ['betalingen' => $user, 'vertrokken' => $disabled][$uid] ?? null);

		$store = new WriteFileStore(
			new WriteFileRights($this->rights, $l10n),
			new WriteFileScannedWrite(
				new WriteFileGuard($l10n, $this->scanner),
				new WriteFileDisk(new WriteFileOnObject($this->objects, $this->files), $l10n)
			)
		);

		return new WriteFileNode(
			new WriteFileExecution(
				new WriteFilePreparation(new WriteFilePlanner($l10n), new WriteFileActors($users, $l10n)),
				new WriteFileRunner($this->objects, $store)
			),
			new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class))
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

	/**
	 * @spec openspec/specs/flow-rule-parity/spec.md#scenario-an-unperformable-step-fails-rather-than-passes
	 */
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
	public function testAnUnknownEncodingIsRefusedAtSaveAndAKnownOneTaken(): void {
		$this->node()->validateConfig(['fileName' => 'a.txt', 'encoding' => 'base64']);
		$this->node()->validateConfig(['fileName' => 'a.txt', 'encoding' => '']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"encoding" must be "text" or "base64"');
		$this->node()->validateConfig(['fileName' => 'a.txt', 'encoding' => 'utf-16']);
	}//end testAnUnknownEncodingIsRefusedAtSaveAndAKnownOneTaken()

	public function testNoItemsIsNoWorkEvenWithoutAnActor(): void {
		$this->assertSame([], $this->node()->execute(new FlowNodeCall(items: [], config: ['fileName' => 'a.txt'], context: [])));
		$this->assertSame([], $this->written);
	}//end testNoItemsIsNoWorkEvenWithoutAnActor()

	public function testAFileNameThatIsOnlyAPathStepFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The file name is empty for object case-1.');

		$this->fire([['uuid' => 'case-1', 'content' => 'x', 'name' => '..']], ['fileName' => '{{name}}']);
	}//end testAFileNameThatIsOnlyAPathStepFailsTheStep()

	public function testARightsCheckThatFailsCountsAsNoRight(): void {
		$this->rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$this->rights->method('mayUpdateObject')->willThrowException(new RuntimeException('rights table offline'));

		try {
			$this->fire([['uuid' => 'case-1', 'content' => 'x']], ['fileName' => 'a.txt']);
			$this->fail('a failing rights check let the write through');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('may not change object case-1', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testARightsCheckThatFailsCountsAsNoRight()

	public function testAnItemFoundByItsEnvelopeIdIsWritten(): void {
		$this->fire([['@self' => ['id' => ' case-9 '], 'content' => 'x']], ['fileName' => 'a.txt']);

		$this->assertSame('case-9', $this->written[0][0]);
	}//end testAnItemFoundByItsEnvelopeIdIsWritten()

	public function testARunActingAsAnAccountThatIsNotEnabledFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This flow run acts as "vertrokken", which is not an enabled user account.');

		$this->node()->execute(new FlowNodeCall(items: [['json' => ['uuid' => 'c', 'content' => 'x']]], config: ['fileName' => 'a.txt'], context: ['runAs' => 'vertrokken']));
	}//end testARunActingAsAnAccountThatIsNotEnabledFailsTheStep()

	public function testTheConfigFormListsItsFieldsInOrderWithTheEncodingChoices(): void {
		$form = $this->node()->configForm();

		$this->assertSame(['fileName', 'content', 'encoding', 'uuid', 'share'], array_column($form, 'key'));
		$this->assertSame(['text', 'text', 'select', 'text', 'boolean'], array_column($form, 'type'));
		$this->assertTrue($form[0]['required']);
		$this->assertArrayNotHasKey('required', $form[1]);
		$this->assertSame(['text', 'base64'], array_column($form[2]['options'], 'value'));
		$this->assertSame('Base64, decoded first', $form[2]['options'][1]['label']);
		$this->assertSame('Which object gets the file. Leave empty for the object the step receives.', $form[3]['help']);
		$this->assertArrayNotHasKey('help', $form[4]);
	}//end testTheConfigFormListsItsFieldsInOrderWithTheEncodingChoices()

	public function testShareIsPassedOnlyWhenTheStepSaysTrue(): void {
		$this->fire([['uuid' => 'case-1', 'content' => 'x'], ['uuid' => 'case-2', 'content' => 'y']], ['fileName' => 'a.txt', 'share' => true]);
		$this->fire([['uuid' => 'case-3', 'content' => 'z']], ['fileName' => 'a.txt', 'share' => 'yes']);

		$this->assertSame([true, true, false], array_map(static fn (array $w): bool => $w[1]->share, $this->written));
	}//end testShareIsPassedOnlyWhenTheStepSaysTrue()

	public function testARunWithoutRunAsActsAsWhoTriggeredIt(): void {
		$out = $this->node()->execute(
			new FlowNodeCall(items: [['json' => ['uuid' => 'c', 'content' => 'x']]], config: ['fileName' => 'a.txt'], context: ['runAs' => ' ', 'triggeredBy' => 'betalingen'])
		);

		$this->assertSame(['id' => 41, 'name' => 'a.txt'], $out[0]['json']['writtenFile']);
	}//end testARunWithoutRunAsActsAsWhoTriggeredIt()

	public function testAnItemWithoutJsonIsWrittenFromTheStepConfigAlone(): void {
		$out = $this->node()->execute(
			new FlowNodeCall(items: [['json' => 'raw']], config: ['fileName' => 'a.txt', 'content' => 'fixed', 'uuid' => 'case-5'], context: ['runAs' => 'betalingen'])
		);

		$this->assertSame(['case-5', 'a.txt', 'fixed'], [$this->written[0][0], $this->written[0][1]->fileName, $this->written[0][1]->content]);
		$this->assertSame([0 => 'raw', 'writtenFile' => ['id' => 41, 'name' => 'a.txt']], $out[0]['json']);
	}//end testAnItemWithoutJsonIsWrittenFromTheStepConfigAlone()

	public function testItIsAServiceTaskOnObjects(): void {
		$this->assertSame('serviceTask', $this->node()->getKind());
		$this->assertSame('objects', $this->node()->getCategory());
	}//end testItIsAServiceTaskOnObjects()
}//end class
