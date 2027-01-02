<?php

/**
 * Tests for AccessLinkFileFinder: a link reaches only the files its object carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FileRestrictionStore;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkFileFinder;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkSubjectInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkFileFinder::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AccessLinkFileFinderTest extends TestCase {

	private const RESTRICTED = 41;

	/**
	 * The nodes the object's folder holds; an exception makes the listing fail.
	 *
	 * @var array<int, mixed>|RuntimeException
	 */
	private array|RuntimeException $folder = [];

	private function finder(bool $withFiles = true): AccessLinkFileFinder {
		$files = null;
		if ($withFiles === true) {
			$files = $this->createMock(FileServiceInterface::class);
			$files->method('getFiles')->willReturnCallback(
				function (): array {
					if ($this->folder instanceof RuntimeException) {
						throw $this->folder;
					}

					return $this->folder;
				}
			);
			$files->method('formatFile')->willReturnCallback(static fn (File $file): array => ['id' => $file->getId(), 'title' => $file->getName()]);
		}

		$restrictions = $this->createMock(FileRestrictionStore::class);
		$restrictions->method('find')->willReturnCallback(static fn (int $id): ?array => $id === self::RESTRICTED ? ['fileId' => $id] : null);

		return new AccessLinkFileFinder(
			sources: new AccessLinkReaderSources(
				objects: $this->createMock(ObjectOperationsInterface::class),
				subjects: $this->createMock(AccessLinkSubjectInterface::class),
				restrictions: $restrictions,
				files: $files
			),
			logger: new NullLogger()
		);
	}

	private function node(int $id, string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);

		return $file;
	}

	public function testARecordedFileIsFoundByItsIdFileIdOrUuid(): void {
		$object = new ObjectEntity();
		$object->setFiles([['fileId' => 7, 'title' => 'a.pdf'], ['uuid' => 'f-uuid', 'title' => 'b.pdf'], 'not-a-file']);

		$this->assertSame(['fileId' => 7, 'title' => 'a.pdf'], $this->finder()->fileDescriptor(object: $object, fileId: ' 7 '));
		$this->assertSame(['uuid' => 'f-uuid', 'title' => 'b.pdf'], $this->finder()->fileDescriptor(object: $object, fileId: 'f-uuid'));
	}

	public function testAnAttachedFileIsDescribedFromTheObjectsFolder(): void {
		$this->folder = [$this->createMock(Folder::class), $this->node(id: 9, name: 'c.pdf')];

		$this->assertSame(['id' => 9, 'title' => 'c.pdf'], $this->finder()->fileDescriptor(object: new ObjectEntity(), fileId: '9'));
		$this->assertNull($this->finder()->fileDescriptor(object: new ObjectEntity(), fileId: '10'), 'a file of another object is not there');
	}

	public function testARestrictedOrEmptyFileIdIsNeverDescribedOrServed(): void {
		$object = new ObjectEntity();
		$object->setFiles([['id' => (string)self::RESTRICTED]]);
		$this->folder = [$this->node(id: self::RESTRICTED, name: 'secret.pdf')];

		$this->assertNull($this->finder()->fileDescriptor(object: $object, fileId: (string)self::RESTRICTED));
		$this->assertNull($this->finder()->linkedFile(object: $object, fileId: (string)self::RESTRICTED));
		$this->assertNull($this->finder()->fileDescriptor(object: $object, fileId: '  '));
	}

	public function testALinkedFileIsServedOnlyFromTheObjectsFolder(): void {
		$open = $this->node(id: 12, name: 'open.pdf');
		$this->folder = [$open];
		$object = new ObjectEntity();
		$object->setFiles([['id' => '13']]);

		$this->assertSame($open, $this->finder()->linkedFile(object: $object, fileId: ' 12 '));
		$this->assertNull($this->finder()->linkedFile(object: $object, fileId: '13'), 'a recorded file that is not in the folder has no download');
	}

	public function testWithoutAFileServiceOrWhenListingFailsNothingIsServed(): void {
		$this->folder = [$this->node(id: 12, name: 'open.pdf')];
		$this->assertNull($this->finder(withFiles: false)->linkedFile(object: new ObjectEntity(), fileId: '12'));
		$this->assertNull($this->finder(withFiles: false)->fileDescriptor(object: new ObjectEntity(), fileId: '12'));

		$this->folder = new RuntimeException('storage down');
		$this->assertNull($this->finder()->linkedFile(object: new ObjectEntity(), fileId: '12'));
	}

}//end class
