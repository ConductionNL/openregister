<?php

/**
 * SchemaSlugRename rollback: a run that renamed nothing, a slug changed since, and references that are gone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaSlugRename;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaSlugRename::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaPropertyPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaSlugRollback::class)]
#[UsesClass(SchemaPopulationRuns::class)]
#[UsesClass(Schema::class)]
#[UsesClass(SchemaRun::class)]
class SchemaSlugRenameRollbackTest extends TestCase {

	/**
	 * The rename service over a schema mapper.
	 *
	 * @param SchemaMapperInterface&MockObject $schemas The schema mapper
	 *
	 * @return SchemaSlugRename
	 */
	private function rename(SchemaMapperInterface $schemas): SchemaSlugRename {
		return new SchemaSlugRename(
			new SchemaPopulationRuns(
				$this->createMock(SchemaRunMapperInterface::class),
				$this->createMock(SchemaRunEntryMapperInterface::class),
				$schemas,
				$this->createMock(ObjectOperationsInterface::class)
			)
		);
	}//end rename()

	/**
	 * A run on schema 5 with the given report.
	 *
	 * @param array|null $report The report
	 *
	 * @return SchemaRun
	 */
	private function schemaRun(?array $report): SchemaRun {
		$run = new SchemaRun();
		$run->setSchemaId(5);
		$run->setReport($report);
		return $run;
	}//end schemaRun()

	/**
	 * A run without a rename in its report is refused.
	 *
	 * @return void
	 */
	public function testARunThatRenamedNothingIsRefused(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This run did not rename a schema.');
		$this->rename($schemas)->rollback($this->schemaRun(['other' => 1]));
	}//end testARunThatRenamedNothingIsRefused()

	/**
	 * A slug changed since the rename stays; malformed and deleted references are counted as conflicts.
	 *
	 * @return void
	 */
	public function testChangedSlugAndGoneReferencesAreConflicts(): void {
		$schema = new Schema();
		$schema->setSlug('changed-since');

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($schema): Schema {
				if ($id === 5) {
					return $schema;
				}

				throw new DoesNotExistException('deleted');
			}
		);
		$schemas->expects($this->never())->method('update');

		$tally = $this->rename($schemas)->rollback(
			$this->schemaRun(
				[
					SchemaSlugRename::REPORT_KEY => [
						'from' => 'melding',
						'to' => 'meldingen',
						'references' => ['not-an-array', ['schemaId' => 9, 'paths' => [['path' => ['a'], 'was' => 'melding', 'now' => 'meldingen']]]],
					],
				]
			)
		);

		$this->assertSame(['restored' => 0, 'conflicts' => 2], $tally);
		$this->assertSame('changed-since', $schema->getSlug());
	}//end testChangedSlugAndGoneReferencesAreConflicts()

	/**
	 * Each recorded path is restored when it still holds the new slug and counted as a conflict otherwise;
	 * a reference without a list of paths changes nothing; the slug itself is restored last.
	 *
	 * @return void
	 */
	public function testRestoredAndEditedPathsAreCountedPerPath(): void {
		$renamed = new Schema();
		$renamed->setSlug('meldingen');
		$holder = new Schema();
		$holder->setProperties(['a' => ['$ref' => 'meldingen'], 'b' => ['$ref' => 'edited']]);
		$untouched = new Schema();
		$untouched->setProperties(['c' => ['$ref' => 'meldingen']]);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static fn (string|int $id): Schema => [5 => $renamed, 9 => $holder, 10 => $untouched][$id]
		);
		$updated = [];
		$schemas->method('update')->willReturnCallback(
			static function (Schema $schema) use (&$updated): Schema {
				$updated[] = $schema;
				return $schema;
			}
		);

		$tally = $this->rename($schemas)->rollback(
			$this->schemaRun(
				[
					SchemaSlugRename::REPORT_KEY => [
						'from' => 'melding',
						'to' => 'meldingen',
						'formerSlugs' => ['oud'],
						'references' => [
							[
								'schemaId' => 9,
								'paths' => [
									['path' => ['a', '$ref'], 'was' => 'melding', 'now' => 'meldingen'],
									['path' => ['b', '$ref'], 'was' => 'melding', 'now' => 'meldingen'],
								],
							],
							['schemaId' => 10, 'paths' => 'not-a-list'],
						],
					],
				]
			)
		);

		$this->assertSame(['restored' => 2, 'conflicts' => 1], $tally);
		$this->assertSame(['a' => ['$ref' => 'melding'], 'b' => ['$ref' => 'edited']], $holder->getProperties());
		$this->assertSame(['c' => ['$ref' => 'meldingen']], $untouched->getProperties());
		$this->assertSame('melding', $renamed->getSlug());
		$this->assertSame(['oud'], $renamed->getFormerSlugs());
		$this->assertSame([$holder, $renamed], $updated);
	}//end testRestoredAndEditedPathsAreCountedPerPath()
}//end class
