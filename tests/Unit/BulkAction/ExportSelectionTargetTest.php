<?php

/**
 * ExportSelectionTarget writes a row to the file under the job name, creating it once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\BulkAction\ExportSelectionFile;
use OCA\OpenRegister\BulkAction\ExportSelectionTarget;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\Schema;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;


#[CoversClass(ExportSelectionTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\BulkAction\ExportSelectionFile::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ExportSelectionTargetTest extends TestCase {

	/**
	 * A target named `selection.csv` in anna's export folder.
	 *
	 * @param Folder $exports The actor's `Exports/` folder.
	 *
	 * @return ExportSelectionTarget The target.
	 */
	private function target(Folder $exports): ExportSelectionTarget {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with(ExportSelectionAction::FOLDER)->willReturn(true);
		$userFolder->method('get')->with(ExportSelectionAction::FOLDER)->willReturn($exports);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('anna')->willReturn($userFolder);

		return new ExportSelectionTarget(new ExportSelectionFile($root, $user), 'selection.csv');
	}

	/**
	 * A file whose append stream writes to the given path.
	 *
	 * @param string $path The temporary file behind it.
	 *
	 * @return File The file double.
	 */
	private function fileAt(string $path): File {
		$file = $this->createMock(File::class);
		$file->method('fopen')->with('a')->willReturnCallback(static fn () => fopen($path, 'a'));

		return $file;
	}

	public function testItKeepsTheJobFileNameAndNamesTheActorAsOwner(): void {
		$target = $this->target($this->createMock(Folder::class));

		$this->assertSame('selection.csv', $target->filename);
		$this->assertSame('anna', $target->owner());
	}

	public function testTheFirstRowCreatesTheFileUnderItsOpeningAndEveryRowIsAppended(): void {
		$path = (string) tempnam(sys_get_temp_dir(), 'or-export-');
		$file = $this->fileAt($path);
		$exports = $this->createMock(Folder::class);
		$exports->method('get')->with('selection.csv')->willReturn($file);
		$exports->method('nodeExists')->with('selection.csv')->willReturnOnConsecutiveCalls(false, true);
		$exports->expects($this->once())->method('newFile')->with('selection.csv', "id,name\n")
			->willReturnCallback(static function () use ($path, $file): File {
				file_put_contents($path, "id,name\n");

				return $file;
			});
		$target = $this->target($exports);

		$target->writeRow("id,name\n", "1,Anna\n");
		$target->writeRow("id,name\n", "2,Bram\n");

		$this->assertSame("id,name\n1,Anna\n2,Bram\n", file_get_contents($path));
		unlink($path);
	}

	public function testTheProjectionIsNamedAfterTheFileWithTheUuidAndEverySchemaProperty(): void {
		$schema = new Schema();
		$schema->setProperties(['zaaknummer' => ['type' => 'string'], 'prioriteit' => ['type' => 'string']]);

		$projection = $this->target($this->createMock(Folder::class))->projectionFor($schema);

		$this->assertSame($schema, $projection->schema);
		$this->assertSame('selection', $projection->profile->getName());
		$this->assertSame(['@self.uuid', 'zaaknummer', 'prioriteit'], json_decode((string) $projection->profile->getFields(), true));
		$this->assertSame(ExportProfile::MODE_STORED, $projection->profile->getValueMode());
		$this->assertNull($projection->profile->getId(), 'the profile is never persisted');
	}

	public function testWithoutASchemaOnlyTheUuidIsExported(): void {
		$projection = $this->target($this->createMock(Folder::class))->projectionFor(null);

		$this->assertNull($projection->schema);
		$this->assertSame(['@self.uuid'], json_decode((string) $projection->profile->getFields(), true));
	}
}
