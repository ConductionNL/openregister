<?php

/**
 * Behaviour tests for ExampleSetFiles: which fragment files may be attached, and
 * how attach, presence and delete report their outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;


use OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectFilesInterface;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Service\ExampleSet\AttachedFile;
use OCA\OpenRegister\Tests\Support\FunctionShadow;

/**
 * Behaviour of the files an example set attaches to its objects.
 */
class ExampleSetFilesBehaviourTest extends TestCase {

	/** @var ObjectFilesInterface&MockObject */
	private ObjectFilesInterface $fileService;

	private string $dir;

	private string $outside;

	protected function setUp(): void {
		$this->fileService = $this->createMock(ObjectFilesInterface::class);
		$base              = sys_get_temp_dir().'/t12files-'.getmypid().'-'.bin2hex(random_bytes(4));
		$this->dir         = $base.'/fragment';
		$this->outside     = $base.'/outside.txt';
		mkdir($this->dir.'/docs', 0777, true);
		file_put_contents($this->dir.'/docs/brief.txt', 'Geachte heer');
		file_put_contents($this->outside, 'secret');
	}//end setUp()

	protected function tearDown(): void {
		@unlink($this->dir.'/docs/brief.txt');
		@rmdir($this->dir.'/docs');
		@rmdir($this->dir);
		@unlink($this->outside);
		@rmdir(dirname($this->outside));
	}//end tearDown()

	private function files(): ExampleSetFiles {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with($this->logicalOr(
			\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileReaderInterface::class,
			\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface::class
		))->willReturn($this->fileService);
		return new ExampleSetFiles($container);
	}//end files()

	private function named(string $name, int $id=0, int $size=12): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn($id);
		$file->method('getSize')->willReturn($size);
		return $file;
	}//end named()

	/**
	 * The instance keeps every written file whole: reading it back by id finds all of its 12 bytes.
	 */
	private function keepsEveryFile(): void {
		$this->fileService->method('getFileById')->willReturnCallback(fn (int $id): File => $this->named(name: 'brief.txt', id: $id));
	}//end keepsEveryFile()

	public function testAFileInsideTheFragmentFolderIsNotRefused(): void {
		$this->assertSame([], $this->files()->refusals($this->dir, ['files' => [['path' => 'docs/brief.txt']]]));
	}

	public function testAnObjectWithoutFilesHasNoRefusals(): void {
		$this->assertSame([], $this->files()->refusals($this->dir, []));
	}

	public function testRefusesMissingEscapingAndDirectoryPaths(): void {
		$refusals = $this->files()->refusals(
			$this->dir,
			['files' => [['path' => 'docs/missing.txt'], ['path' => '../outside.txt'], ['path' => 'docs']]]
		);

		$this->assertSame(
			[
				'file "docs/missing.txt" is not a readable file inside the fragment\'s folder',
				'file "../outside.txt" is not a readable file inside the fragment\'s folder',
				'file "docs" is not a readable file inside the fragment\'s folder',
			],
			$refusals
		);
	}

	public function testRefusesEverythingWhenTheFragmentFolderDoesNotExist(): void {
		$this->assertCount(1, $this->files()->refusals($this->dir.'/nope', ['files' => [['path' => 'docs/brief.txt']]]));
	}

	public function testAttachAddsReadableFilesAndCollectsErrorsForTheRest(): void {
		$this->keepsEveryFile();
		$this->fileService->expects($this->exactly(2))->method('addFile')->willReturnCallback(
			function (FileTarget $target, FileUpload $upload): File {
				$args = [$target->object, $upload->fileName, $upload->content, $upload->share];
				if ($args[3] === true) {
					throw new \RuntimeException('quota exceeded');
				}

				$this->assertSame(['obj-1', 'brief.txt', 'Geachte heer', false], array_slice($args, 0, 4));
				return $this->named(name: 'brief.txt', id: 88);
			}
		);

		$result = $this->files()->attach(
			$this->dir,
			['files' => [['path' => 'docs/brief.txt'], ['path' => 'gone.txt'], ['path' => 'docs/brief.txt', 'share' => true]]],
			'obj-1'
		);

		$this->assertSame([['id' => '88', 'name' => 'brief.txt', 'shared' => false]], $result['files']);
		$this->assertSame(['file "gone.txt" is not there', 'file "docs/brief.txt": quota exceeded'], $result['errors']);
	}

	public function testAShareFlagThatIsNotLiterallyTrueDoesNotShare(): void {
		$this->keepsEveryFile();
		$this->fileService->expects($this->once())->method('addFile')
			->with(
				$this->callback(fn (FileTarget $target): bool => $target->object === 'obj-1'),
				$this->callback(fn (FileUpload $upload): bool => $upload->fileName === 'brief.txt' && $upload->content === 'Geachte heer' && $upload->share === false)
			)
			->willReturn($this->named(name: 'brief.txt', id: 1));

		$result = $this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt', 'share' => 'yes']]], 'obj-1');

		$this->assertFalse($result['files'][0]['shared']);
	}

	public function testADeclaredFileIsAddedWithItsTags(): void {
		$this->keepsEveryFile();
		$this->fileService->expects($this->once())->method('addFile')
			->with(
				$this->anything(),
				$this->callback(fn (FileUpload $upload): bool => $upload->tags === ['portal:from-applicant'])
			)
			->willReturn($this->named(name: 'brief.txt', id: 3));

		$result = $this->files()->attach(
			$this->dir,
			['files' => [['path' => 'docs/brief.txt', 'tags' => ['portal:from-applicant', 'portal:from-applicant']]]],
			'obj-1'
		);

		$this->assertSame([], $result['errors']);
	}

	public function testAFileWithoutTagsIsAddedWithNone(): void {
		$this->keepsEveryFile();
		$this->fileService->expects($this->once())->method('addFile')
			->with($this->anything(), $this->callback(fn (FileUpload $upload): bool => $upload->tags === []))
			->willReturn($this->named(name: 'brief.txt', id: 3));

		$this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt']]], 'obj-1');
	}

	public function testTagsThatAreNotAListOfNamesAreRefusedAndNotWritten(): void {
		$this->fileService->expects($this->never())->method('addFile');
		$bad = [['path' => 'docs/brief.txt', 'tags' => 'portal:from-applicant'], ['path' => 'docs/brief.txt', 'tags' => ['']], ['path' => 'docs/brief.txt', 'tags' => ['a' => 'x']]];

		$this->assertSame(
			array_fill(0, 3, 'file "docs/brief.txt": tags must be a list of non-empty names'),
			$this->files()->refusals($this->dir, ['files' => $bad])
		);
		$this->assertCount(3, $this->files()->attach($this->dir, ['files' => $bad], 'obj-1')['errors']);
	}

	public function testAFileTheInstanceTookAwayAfterTheWriteIsRefusedWithItsReason(): void {
		// files_antivirus without a scanner: the write returns a file, the read-back finds nothing.
		$this->fileService->method('addFile')->willReturn($this->named(name: 'brief.txt', id: 7));
		$this->fileService->method('getFileById')->with(7)->willReturn(null);

		$result = $this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt']]], 'obj-1');

		$this->assertSame([], $result['files']);
		$this->assertCount(1, $result['errors']);
		$this->assertStringStartsWith(
			'file "docs/brief.txt": refused by the instance: it was gone right after it was written (files_antivirus',
			$result['errors'][0]
		);
	}

	public function testAFileTheInstanceKeptOnlyPartOfIsRefused(): void {
		$this->fileService->method('addFile')->willReturn($this->named(name: 'brief.txt', id: 7));
		$this->fileService->method('getFileById')->willReturn($this->named(name: 'brief.txt', id: 7, size: 0));

		$result = $this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt']]], 'obj-1');

		$this->assertSame([], $result['files']);
		$this->assertStringStartsWith('file "docs/brief.txt": refused by the instance: it holds 0 of the 12 bytes written', $result['errors'][0]);
	}

	public function testAnIdThatCannotBeFoundIsNotARefusalWhileTheFolderListsTheFile(): void {
		$this->fileService->method('addFile')->willReturn($this->named(name: 'brief.txt', id: 7));
		$this->fileService->method('getFileById')->willReturn(null);
		$this->fileService->method('getFiles')->with('obj-1')->willReturn([$this->named('brief.txt')]);

		$result = $this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt']]], 'obj-1');

		$this->assertSame([['id' => '7', 'name' => 'brief.txt', 'shared' => false]], $result['files']);
		$this->assertSame([], $result['errors']);
	}

	public function testAReadBackThatCannotRunDoesNotRefuseTheFile(): void {
		$this->fileService->method('addFile')->willReturn($this->named(name: 'brief.txt', id: 7));
		$this->fileService->method('getFileById')->willThrowException(new \RuntimeException('no user folder'));

		$result = $this->files()->attach($this->dir, ['files' => [['path' => 'docs/brief.txt']]], 'obj-1');

		$this->assertSame([['id' => '7', 'name' => 'brief.txt', 'shared' => false]], $result['files']);
		$this->assertSame([], $result['errors']);
	}

	public function testNamesListsTheNamesOfTheObjectsFiles(): void {
		$this->fileService->method('getFiles')->with('obj-1')->willReturn([$this->named('a.pdf'), 'junk', $this->named('b.txt')]);

		$this->assertSame(['a.pdf', 'b.txt'], $this->files()->names('obj-1'));
	}

	public function testNamesIsEmptyWhenTheFilesCannotBeRead(): void {
		$this->fileService->method('getFiles')->willThrowException(new \RuntimeException('no folder'));

		$this->assertSame([], $this->files()->names('obj-1'));
	}

	public function testPresentByNameDoesNotLookUpTheId(): void {
		$this->fileService->expects($this->never())->method('getFileById');

		$this->assertTrue($this->files()->present(['name' => 'a.pdf', 'id' => 5], ['a.pdf']));
	}

	public function testPresentFallsBackToTheFileId(): void {
		$this->fileService->method('getFileById')->willReturnCallback(fn (int $id): ?File => ($id === 5 ? $this->named('x') : null));

		$this->assertTrue($this->files()->present(['name' => 'renamed.pdf', 'id' => 5], ['a.pdf']));
		$this->assertFalse($this->files()->present(['name' => 'renamed.pdf', 'id' => 6], ['a.pdf']));
	}

	public function testPresentIsFalseWhenTheLookupFails(): void {
		$this->fileService->method('getFileById')->willThrowException(new \RuntimeException('down'));

		$this->assertFalse($this->files()->present([], []));
	}

	public function testDeleteRemovesAnExistingFile(): void {
		$file = $this->named('a.pdf', 9);
		$this->fileService->method('getFileById')->with(9)->willReturn($file);
		$this->fileService->expects($this->once())->method('deleteFile')->with($file)->willReturn(true);

		$this->assertSame('', $this->files()->deleteAttached(new AttachedFile('9', 'a.pdf'), 'obj-1'));
	}

	public function testDeleteReportsAFileServiceThatDidNotDelete(): void {
		$this->fileService->method('getFileById')->willReturn($this->named('a.pdf', 9));
		$this->fileService->method('deleteFile')->willReturn(false);

		$this->assertSame('OpenRegister did not delete it (see the Nextcloud log)', $this->files()->deleteAttached(new AttachedFile('9', 'a.pdf'), 'obj-1'));
	}

	public function testDeleteOfAGoneFileIsFineWhenTheObjectNoLongerHasIt(): void {
		$this->fileService->method('getFileById')->willReturn(null);
		$this->fileService->method('getFiles')->willReturn([$this->named('other.pdf')]);
		$this->fileService->expects($this->never())->method('deleteFile');

		$this->assertSame('', $this->files()->deleteAttached(new AttachedFile('9', 'a.pdf'), 'obj-1'));
	}

	public function testDeleteOfAnUnfindableFileTheObjectStillHasIsRefused(): void {
		$this->fileService->method('getFileById')->willReturn(null);
		$this->fileService->method('getFiles')->willReturn([$this->named('a.pdf')]);

		$this->assertSame(
			'OpenRegister cannot find file id 9 although the object still has a.pdf',
			$this->files()->deleteAttached(new AttachedFile('9', 'a.pdf'), 'obj-1')
		);
	}

	public function testDeleteReportsAThrownMessage(): void {
		$this->fileService->method('getFileById')->willThrowException(new \RuntimeException('locked'));

		$this->assertSame('locked', $this->files()->deleteAttached(new AttachedFile('9', 'a.pdf'), 'obj-1'));
	}
	public function testTheOwnFilesAccountIsSetUpBeforeAnyOther(): void {
		if (interface_exists(\OCP\Files\ISetupManager::class) === false) {
			// NC 32/33 have no public ISetupManager: the account's folder is set up by its first use instead.
			$account = $this->createMock(\OCP\IUser::class);
			$account->method('getUID')->willReturn('owner');
			$service = $this->createMock(FileService::class);
			$service->method('getUser')->willReturn($account);
			$folder = $this->createMock(\OCP\Files\Folder::class);
			$folder->expects($this->once())->method('getStorage');
			$root = $this->createMock(\OCP\Files\IRootFolder::class);
			$root->expects($this->once())->method('getUserFolder')->with('owner')->willReturn($folder);
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnMap([
				[\OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface::class, $service],
				[\OCP\Files\IRootFolder::class, $root],
			]);

			(new ExampleSetFiles($container))->setUpOwnAccountFirst();
			return;
		}

		$account = $this->createMock(\OCP\IUser::class);
		$service = $this->createMock(FileService::class);
		$service->method('getUser')->willReturn($account);
		$setup = $this->createMock(\OCP\Files\ISetupManager::class);
		$setup->expects($this->once())->method('setupForUser')->with($account);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			[\OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface::class, $service],
			[\OCP\Files\ISetupManager::class, $setup],
		]);

		(new ExampleSetFiles($container))->setUpOwnAccountFirst();
	}

	public function testSettingUpTheOwnFilesAccountNeverThrows(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no account'));

		(new ExampleSetFiles($container))->setUpOwnAccountFirst();
		$this->addToAssertionCount(1);
	}
	public function testBeforeNextcloud34TheOwnAccountIsSetUpThroughItsUserFolder(): void {
		$account = $this->createMock(\OCP\IUser::class);
		$account->method('getUID')->willReturn('openregister');
		$service = $this->createMock(FileService::class);
		$service->method('getUser')->willReturn($account);
		$home = $this->createMock(\OCP\Files\Folder::class);
		$home->expects($this->once())->method('getStorage');
		$root = $this->createMock(\OCP\Files\IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->with('openregister')->willReturn($home);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				\OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface::class => $service,
				\OCP\Files\IRootFolder::class => $root,
				default => $this->fail('only the account and the root folder are asked for, not '.$id),
			}
		);
		FunctionShadow::override(
			'interface_exists',
			static fn (array $args, callable $real): mixed => $args[0] === \OCP\Files\ISetupManager::class ? false : $real(...$args)
		);

		try {
			(new ExampleSetFiles($container))->setUpOwnAccountFirst();
		} finally {
			FunctionShadow::reset();
		}
	}
}//end class
