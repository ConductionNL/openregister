<?php

/**
 * SubjectDraftTextIndex edge tests: unreadable schemas or registers, an
 * unsaved schema, a non-array search answer, and the id / no-key grouping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDeclaredFieldIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge tests for SubjectDraftTextIndex.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\SubjectQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SubjectDraftTextIndexEdgeTest extends TestCase {

	/**
	 * A schema with this id.
	 *
	 * @param int|null $id The id.
	 *
	 * @return Schema
	 */
	private function schema(?int $id): Schema {
		$schema = new Schema();
		if ($id !== null) {
			$schema->setId($id);
		}

		return $schema;
	}//end schema()

	/**
	 * When the schemas cannot be read, nothing is searched and a warning is logged.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasFindNothing(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willThrowException(new RuntimeException('db down'));
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('getAllRegisterIdsWithSchema');
		$objects = $this->createMock(SubjectDeclaredFieldIndex::class);
		$objects->expects($this->never())->method('searchObjects');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[DSR] Schemas for the draft pass could not be read',
			['error' => RuntimeException::class]
		);

		$index = new SubjectDraftTextIndex($schemas, $registers, $objects, $logger);
		$this->assertSame([], $index->discover(new SubjectQuery(subjectId: 'jan')));
	}//end testUnreadableSchemasFindNothing()

	/**
	 * An unsaved schema is skipped; a schema whose registers fail is skipped with a warning.
	 *
	 * @return void
	 */
	public function testUnsavedSchemaAndUnreadableRegistersAreSkipped(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$this->schema(null), $this->schema(5), $this->schema(6)]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->exactly(2))->method('getAllRegisterIdsWithSchema')->willReturnCallback(
			static function (int $schemaId): array {
				if ($schemaId === 5) {
					throw new RuntimeException('nope');
				}

				return [9];
			}
		);
		$searched = [];
		$objects  = $this->createMock(SubjectDeclaredFieldIndex::class);
		$objects->method('searchObjects')->willReturnCallback(
			static function (array $query) use (&$searched) {
				$searched[] = $query['@self'];
				return [];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[DSR] Registers of a schema could not be read',
			['schema' => 5, 'error' => RuntimeException::class]
		);

		$index = new SubjectDraftTextIndex($schemas, $registers, $objects, $logger);
		$this->assertSame([], $index->discover(new SubjectQuery(subjectId: 'jan')));
		$this->assertSame([['register' => 9, 'schema' => 6]], $searched);
	}//end testUnsavedSchemaAndUnreadableRegistersAreSkipped()

	/**
	 * A non-array search answer is no drafts; an object without uuid groups by id;
	 * one with neither uuid nor id is dropped.
	 *
	 * @return void
	 */
	public function testNonArrayAnswerAndIdAndKeylessGrouping(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$this->schema(1), $this->schema(2)]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnMap([[1, [10]], [2, [20]]]);

		$byId = new ObjectEntity();
		$byId->setId(42);
		$byId->setObject(['name' => 'jan']);
		$keyless = new ObjectEntity();
		$keyless->setObject(['name' => 'jan']);

		$objects = $this->createMock(SubjectDeclaredFieldIndex::class);
		$objects->method('searchObjects')->willReturnCallback(
			static function (array $query) use ($byId, $keyless) {
				if ($query['@self']['schema'] === 1) {
					return 'not-an-array';
				}

				return [$byId, $keyless];
			}
		);

		$index = new SubjectDraftTextIndex($schemas, $registers, $objects, $this->createMock(LoggerInterface::class));
		$found = $index->discover(new SubjectQuery(subjectId: 'jan'));

		$this->assertSame(['id:42'], array_keys($found));
		$this->assertSame(42, $found['id:42']['object_id']);
		$this->assertSame('', $found['id:42']['object_uuid']);
		$this->assertSame(['jan'], array_column($found['id:42']['gdprEntities'], 'value'));
	}//end testNonArrayAnswerAndIdAndKeylessGrouping()
}//end class
