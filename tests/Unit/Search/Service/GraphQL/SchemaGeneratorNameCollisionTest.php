<?php

/**
 * Two registers' schemas with one slug get register-qualified root fields (#2591).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\RegisterQualifiedNames;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A root field never silently answers from another register's schema.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
 */
class SchemaGeneratorNameCollisionTest extends TestCase {

	/**
	 * A schema with a slug and one property.
	 *
	 * @param int    $id       The id.
	 * @param string $slug     The slug.
	 * @param string $property The one property.
	 *
	 * @return Schema
	 */
	private function schema(int $id, string $slug, string $property): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setTitle(ucfirst($slug));
		$schema->setProperties([$property => ['type' => 'string']]);
		$schema->setRequired([]);

		return $schema;
	}//end schema()

	/**
	 * The query and mutation field names the generator exposes.
	 *
	 * @param array<int, Schema>           $schemas  The schemas loaded.
	 * @param RegisterMapperInterface|null $registers The register mapper, or none.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>}
	 */
	private function fieldNames(array $schemas, ?RegisterMapperInterface $registers): array {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willReturn($schemas);
		$generated = (new SchemaGenerator($mapper, $this->createMock(IUserSession::class), \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class)), new RegisterQualifiedNames(registerMapper: $registers)))->generate();

		return [
			array_keys($generated->getQueryType()->getFields()),
			array_keys($generated->getMutationType()->getFields()),
		];
	}//end fieldNames()

	/**
	 * Two `documents` schemas in two registers are each reachable by register, and the bare name is gone.
	 *
	 * @return void
	 */
	public function testCollidingSlugsAreQualifiedByTheirRegister(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getFirstRegisterWithSchema')->willReturnMap([[1080, 505], [5050, 7]]);
		$registers->method('getIdToSlugMap')->willReturn(['505' => 'hrmq', '7' => 'other-app']);

		[$query, $mutation] = $this->fieldNames(
			schemas: [$this->schema(1080, 'documents', 'startDate'), $this->schema(5050, 'documents', 'employeeNumber'), $this->schema(9, 'tags', 'text')],
			registers: $registers
		);

		foreach (['hrmq_document', 'hrmq_documents', 'otherApp_document', 'otherApp_documents', 'tag', 'tags'] as $name) {
			$this->assertContains($name, $query);
		}

		$this->assertNotContains('document', $query);
		$this->assertNotContains('documents', $query);
		$this->assertContains('createHrmq_document', $mutation);
		$this->assertNotContains('createDocument', $mutation);
		$this->assertContains('createTag', $mutation);
	}//end testCollidingSlugsAreQualifiedByTheirRegister()

	/**
	 * Without a register to name, the schema id tells the two apart.
	 *
	 * @return void
	 */
	public function testWithoutARegisterTheSchemaIdQualifies(): void {
		[$query] = $this->fieldNames(
			schemas: [$this->schema(1080, 'documents', 'startDate'), $this->schema(5050, 'documents', 'employeeNumber')],
			registers: null
		);

		$this->assertContains('schema1080_documents', $query);
		$this->assertContains('schema5050_documents', $query);
		$this->assertNotContains('documents', $query);
	}//end testWithoutARegisterTheSchemaIdQualifies()

	/**
	 * Two colliding schemas in the same register fall back to their schema ids.
	 *
	 * @return void
	 */
	public function testCollidingSlugsInOneRegisterFallBackToTheSchemaId(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getFirstRegisterWithSchema')->willReturn(505);
		$registers->method('getIdToSlugMap')->willReturn(['505' => 'hrmq']);

		[$query] = $this->fieldNames(
			schemas: [$this->schema(1080, 'documents', 'startDate'), $this->schema(5050, 'documents', 'employeeNumber')],
			registers: $registers
		);

		$this->assertContains('hrmq_documents', $query);
		$this->assertContains('schema5050_documents', $query);
	}//end testCollidingSlugsInOneRegisterFallBackToTheSchemaId()
}//end class
