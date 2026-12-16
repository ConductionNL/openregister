<?php

/**
 * The concept repository when the vocabulary register is not there, and when
 * the object search answers a count instead of rows: both read as no data.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vocabulary
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Vocabulary;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Vocabulary\ConceptRepository;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConceptRepository::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Register::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(SchemaCatalog::class)]
final class ConceptRepositoryUnreadableTest extends TestCase {

	public function testWithoutTheVocabularyRegisterASchemeHasNoConcepts(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new DoesNotExistException('no vocabulary register'));
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		$repository = new ConceptRepository(
			new SchemaCatalog(registers: $registers, schemas: $this->createMock(SchemaMapperInterface::class), tables: $this->createMock(MagicMapperInterface::class)),
			$objects
		);

		$this->assertSame([], $repository->conceptsOf(schemeUri: 'https://x/s'));
	}//end testWithoutTheVocabularyRegisterASchemeHasNoConcepts()

	public function testASearchAnsweringACountFindsNoScheme(): void {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(8);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('searchObjects')->willReturn(3);

		$repository = new ConceptRepository(new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)), $objects);

		$this->assertNull($repository->scheme(schemeUri: 'https://x/s'));
	}//end testASearchAnsweringACountFindsNoScheme()
}//end class
