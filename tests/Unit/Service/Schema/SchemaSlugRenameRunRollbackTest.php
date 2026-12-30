<?php

/**
 * Unit test for the rename of a schema slug, run and rolled back.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaReferencePaths;
use OCA\OpenRegister\Service\Schema\SchemaSlugMove;
use OCA\OpenRegister\Service\Schema\SchemaSlugRename;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that a rename carries the links of other schemas along, and that rolling it back restores them.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
#[CoversClass(SchemaSlugRename::class)]
#[UsesClass(SchemaPopulationRuns::class)]
#[UsesClass(SchemaReferencePaths::class)]
#[UsesClass(SchemaSlugMove::class)]
#[UsesClass(MigrationRequest::class)]
#[UsesClass(Schema::class)]
#[UsesClass(SchemaRun::class)]
class SchemaSlugRenameRunRollbackTest extends TestCase {

	/**
	 * The renamed schema, `melding`.
	 *
	 * @var Schema
	 */
	private Schema $melding;

	/**
	 * The schema `document`, whose properties link to `melding`.
	 *
	 * @var Schema
	 */
	private Schema $document;

	/**
	 * The rename service over an in-memory schema mapper holding both schemas.
	 *
	 * @return SchemaSlugRename
	 */
	private function rename(): SchemaSlugRename {
		$this->melding = new Schema();
		$this->melding->setId(1);
		$this->melding->setSlug('melding');
		$this->document = new Schema();
		$this->document->setId(2);
		$this->document->setSlug('document');
		$this->document->setProperties(
			[
				'incident' => ['type' => 'object', '$ref' => 'melding'],
				'incidents' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/melding']],
				'title' => ['type' => 'string'],
			]
		);

		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function (string|int $id): Schema {
				if ((int)$id === 1) {
					return $this->melding;
				}

				return $this->document;
			}
		);
		$schemas->method('findAll')->willReturn([$this->melding, $this->document]);
		$schemas->method('countBySlug')->willReturn(0);
		$schemas->method('update')->willReturnArgument(0);

		$runs = $this->createMock(originalClassName: SchemaRunMapperInterface::class);
		$runs->method('findActiveForSchema')->willReturn(null);
		$runs->method('createFromArray')->willReturnCallback(
			static function (array $data): SchemaRun {
				$run = new SchemaRun();
				$run->setSchemaId((int)$data['schemaId']);
				$run->setReport($data['report']);
				return $run;
			}
		);

		$population = new SchemaPopulationRuns(
			runMapper: $runs,
			runEntryMapper: $this->createMock(originalClassName: SchemaRunEntryMapperInterface::class),
			schemaMapper: $schemas,
			objectSource: $this->createMock(originalClassName: ObjectOperationsInterface::class)
		);

		return new SchemaSlugRename(runs: $population);
	}//end rename()

	/**
	 * Renaming `melding` to `signaal` makes the links of `document` name `signaal`; rolling back restores both.
	 *
	 * @return void
	 */
	public function testLinksFromOtherSchemasFollowTheRenameAndComeBackOnRollback(): void {
		$rename  = $this->rename();
		$request = new MigrationRequest(
			schemaId: 1,
			registerId: 1,
			plan: [['op' => 'renameSchema', 'from' => 'melding', 'to' => 'signaal']]
		);

		$run = $rename->run(request: $request, startedBy: 'admin');

		$this->assertSame(expected: 'signaal', actual: $this->melding->getSlug());
		$this->assertSame(expected: 'signaal', actual: $this->document->getProperties()['incident']['$ref']);
		$this->assertSame(expected: '#/components/schemas/signaal', actual: $this->document->getProperties()['incidents']['items']['$ref']);
		$this->assertSame(expected: ['melding'], actual: $this->melding->getFormerSlugs());

		$tally = $rename->rollback(run: $run);

		$this->assertSame(expected: 'melding', actual: $this->melding->getSlug());
		$this->assertSame(expected: 'melding', actual: $this->document->getProperties()['incident']['$ref']);
		$this->assertSame(expected: '#/components/schemas/melding', actual: $this->document->getProperties()['incidents']['items']['$ref']);
		$this->assertSame(expected: ['restored' => 3, 'conflicts' => 0], actual: $tally);
	}//end testLinksFromOtherSchemasFollowTheRenameAndComeBackOnRollback()
}//end class
