<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * The lookups of ImportHandler that answer "none" instead of failing the
 * import: a seed reference to a schema the instance lacks, an own-schema
 * search the mapper cannot run, and a definition that does not encode.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportHandlerLookupFallbacksDirectTest extends TestCase {

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * The handler, built without its collaborators.
	 *
	 * @var ImportHandler
	 */
	private ImportHandler $handler;

	/**
	 * The handler's class, to reach its private lookups.
	 *
	 * @var ReflectionClass
	 */
	private ReflectionClass $class;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->class   = new ReflectionClass(ImportHandler::class);
		$this->handler = $this->class->newInstanceWithoutConstructor();
		$this->class->getProperty('schemaMapper')->setValue($this->handler, $this->schemas);
		$this->class->getProperty('schemasMap')->setValue($this->handler, []);
	}

	private function call(string $method, mixed ...$arguments): mixed {
		return $this->class->getMethod($method)->invoke($this->handler, ...$arguments);
	}

	public function testASeedReferenceToASchemaNowhereOnTheInstanceIsNone(): void {
		$register = new Register();
		$register->setSchemas([36]);
		$this->schemas->method('findBySlugInIds')->willReturn(null);
		$this->schemas->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('no schema "ghost"'));

		$this->assertNull($this->call('seedReferenceSchema', 'ghost', $register));
	}

	public function testAnOwnSchemaSearchTheMapperCannotRunFindsNone(): void {
		$this->schemas->expects($this->once())->method('findBySlug')->willThrowException(new RuntimeException('database gone'));

		$this->assertNull($this->call('findOwnUnlinkedSchema', 'case', 'dossiq'));
	}

	public function testAnOwnSchemaSearchWithoutAnAppOrSlugIsNotRun(): void {
		$this->schemas->expects($this->never())->method('findBySlug');

		$this->assertNull($this->call('findOwnUnlinkedSchema', 'case', null));
		$this->assertNull($this->call('findOwnUnlinkedSchema', 'case', ''));
		$this->assertNull($this->call('findOwnUnlinkedSchema', '', 'dossiq'));
	}

	public function testADefinitionThatDoesNotEncodeHashesAsTheEmptyDefinition(): void {
		$broken = $this->call('computeDefinitionHash', ['components' => ['title' => "\xB1\x31"]]);
		$other  = $this->call('computeDefinitionHash', ['components' => ['title' => "\xC3\x28"]]);
		$valid  = $this->call('computeDefinitionHash', ['components' => ['title' => 'Zaak']]);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $broken);
		$this->assertSame($broken, $other, 'Every unencodable definition falls back to the same empty payload.');
		$this->assertNotSame($broken, $valid);
	}
}
