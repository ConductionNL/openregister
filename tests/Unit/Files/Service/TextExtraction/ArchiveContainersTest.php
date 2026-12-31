<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveContainers;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Reading members of a zip and of zips nested inside it, on real archives.
 *
 * A nested zip is copied to a temporary file and opened; a member path under it reads from
 * the inner archive. Closing removes every temporary copy, and a member that cannot be opened
 * leaves none behind.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\ArchiveContainers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ArchiveContainersTest extends TestCase {

	/**
	 * Work directory for this test.
	 *
	 * @var string
	 */
	private string $dir = '';

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/ac-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		array_map('unlink', glob($this->dir . '/*'));
		rmdir($this->dir);
	}

	public function testOuterAndNestedMembersAreRead(): void {
		$containers = $this->containers();
		$containers->openNested('inner.zip');

		$this->assertSame('outer text', $containers->read('readme.txt'));
		$this->assertSame('inner text', $containers->read('inner.zip/docs/a.txt'));
		$this->assertNull($containers->read('inner.zip/missing.txt'));
		$this->assertNull($containers->read('other.zip/docs/a.txt'));
		$this->assertNull($containers->read('nothing.txt'));
		$containers->close();
	}

	public function testAPrefixMustEndAtASlash(): void {
		$containers = $this->containers();
		$containers->openNested('inner.zip');

		$this->assertNull($containers->read('inner.zipXdocs/a.txt'));
		$containers->close();
	}

	public function testAMemberThatIsNotAZipIsNotOpenedAndItsCopyIsRemoved(): void {
		$before     = $this->tempCopies();
		$containers = $this->containers();
		$containers->openNested('readme.txt');

		$this->assertNull($containers->read('readme.txt/anything'));
		$this->assertSame('outer text', $containers->read('readme.txt'));
		$containers->close();
		$this->assertSame($before, $this->tempCopies());
	}

	public function testAMissingMemberLeavesNoTemporaryFile(): void {
		$before     = $this->tempCopies();
		$containers = $this->containers();
		$containers->openNested('not-there.zip');

		$this->assertSame($before, $this->tempCopies());
		$containers->close();
	}

	public function testCloseRemovesEveryCopy(): void {
		$before     = $this->tempCopies();
		$containers = $this->containers();
		$containers->openNested('inner.zip');
		$this->assertCount(count($before) + 1, $this->tempCopies());

		$containers->close();
		$this->assertSame($before, $this->tempCopies());
	}

	/**
	 * An outer zip holding readme.txt and inner.zip (holding docs/a.txt), opened.
	 *
	 * @return ArchiveContainers
	 */
	private function containers(): ArchiveContainers {
		$inner = new ZipArchive();
		$inner->open($this->dir . '/inner.zip', ZipArchive::CREATE);
		$inner->addFromString('docs/a.txt', 'inner text');
		$inner->close();

		$outer = new ZipArchive();
		$outer->open($this->dir . '/outer.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$outer->addFromString('readme.txt', 'outer text');
		$outer->addFile($this->dir . '/inner.zip', 'inner.zip');
		$outer->close();

		$zip = new ZipArchive();
		$zip->open($this->dir . '/outer.zip', ZipArchive::RDONLY);
		return new ArchiveContainers($zip);
	}

	/**
	 * The archive copies in the temp directory now.
	 *
	 * @return array<int, string>
	 */
	private function tempCopies(): array {
		$copies = glob(sys_get_temp_dir() . '/or-archive-*');
		sort($copies);
		return $copies;
	}

	public function testANestedZipIsNotOpenedWhenNoTemporaryFileCanBeMade(): void {
		$before = $this->tempCopies();
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): bool => false);
		$closed = $this->recordClosedStreams();
		$containers = $this->containers();
		$containers->openNested('inner.zip');

		$this->assertNull($containers->read('inner.zip/docs/a.txt'));
		$this->assertSame('outer text', $containers->read('readme.txt'));
		$this->assertCount(1, $closed->streams, 'the member stream is closed');
		$this->assertFalse(is_resource($closed->streams[0]));
		$containers->close();
		$this->assertSame($before, $this->tempCopies());
	}

	public function testANestedZipIsNotOpenedWhenItsCopyCannotBeWrittenAndTheCopyIsRemovedOnClose(): void {
		$before = $this->tempCopies();
		FunctionShadow::override(
			'fopen',
			static fn (array $args, callable $real): mixed => str_contains((string) $args[0], 'or-archive-') === true ? false : $real(...$args)
		);
		$closed = $this->recordClosedStreams();
		$containers = $this->containers();
		$containers->openNested('inner.zip');

		$this->assertNull($containers->read('inner.zip/docs/a.txt'));
		$this->assertCount(1, $closed->streams, 'the member stream is closed');
		$this->assertCount(count($before) + 1, $this->tempCopies(), 'the empty copy waits for close()');
		$containers->close();
		$this->assertSame($before, $this->tempCopies());
	}

	/**
	 * Record every stream ArchiveContainers closes, closing it for real.
	 *
	 * @return object{streams: array<int, mixed>}
	 */
	private function recordClosedStreams(): object {
		$closed = new \stdClass();
		$closed->streams = [];
		FunctionShadow::override(
			'fclose',
			static function (array $args, callable $real) use ($closed): bool {
				$closed->streams[] = $args[0];
				return $real(...$args);
			}
		);
		return $closed;
	}
}
