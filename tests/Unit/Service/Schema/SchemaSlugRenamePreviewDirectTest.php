<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaSlugRename;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * SchemaSlugRename::preview called directly: it names the rename, counts the schema's
 * objects and lists every other schema whose references would be rewritten, with the
 * property paths; a plan that is not a rename, a stale `from` or a taken `to` is refused.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class SchemaSlugRenamePreviewDirectTest extends TestCase {

	private static function schema(int $id, string $slug, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	private function rename(int $taken = 0, ?\Throwable $countFails = null): SchemaSlugRename {
		$self = self::schema(1, 'person', ['parent' => ['$ref' => 'person']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($self);
		$schemas->method('countBySlug')->willReturn($taken);
		$schemas->method('findAll')->willReturn([
			$self,
			self::schema(2, 'case', ['applicant' => ['$ref' => '#/components/schemas/person'], 'witnesses' => ['type' => 'array', 'items' => ['$ref' => 'person']]]),
			self::schema(3, 'note', ['author' => ['$ref' => 'employee'], 'text' => ['type' => 'string']]),
		]);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$count = $objects->method('count')->with(['filters' => ['register' => 5, 'schema' => 1]]);
		if ($countFails !== null) {
			$count->willThrowException($countFails);
		} else {
			$count->willReturn(12);
		}
		return new SchemaSlugRename(new SchemaPopulationRuns(
			$this->createMock(SchemaRunMapperInterface::class),
			$this->createMock(SchemaRunEntryMapperInterface::class),
			$schemas,
			$objects
		));
	}//end rename()

	private static function request(string $from = 'person', string $to = 'persoon'): MigrationRequest {
		return new MigrationRequest(1, 5, [['op' => 'renameSchema', 'from' => ' ' . $from, 'to' => $to . ' ']]);
	}//end request()

	public function testPreviewListsTheObjectsAndTheReferencesToRewrite(): void {
		$this->assertSame([
			'op'      => SchemaSlugRename::OP,
			'from'    => 'person',
			'to'      => 'persoon',
			'objects' => 12,
			'schemas' => [['id' => 2, 'slug' => 'case', 'paths' => ['applicant.$ref', 'witnesses.items.$ref']]],
		], $this->rename()->preview(self::request()));
	}//end testPreviewListsTheObjectsAndTheReferencesToRewrite()

	public function testAFailingCountIsZero(): void {
		$this->assertSame(0, $this->rename(0, new RuntimeException('no table'))->preview(self::request())['objects']);
	}//end testAFailingCountIsZero()

	public function testAStaleFromIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('renameSchema: "employee" is not the current slug of this schema.');
		$this->rename()->preview(self::request('employee'));
	}//end testAStaleFromIsRefused()

	public function testATakenSlugIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('renameSchema: the slug "persoon" is already taken.');
		$this->rename(1)->preview(self::request());
	}//end testATakenSlugIsRefused()

	public function testAPlanThatIsNotOneRenameIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A renameSchema transform must be the only transform in its plan.');
		$this->rename()->preview(new MigrationRequest(1, 5, []));
	}//end testAPlanThatIsNotOneRenameIsRefused()
}//end class
