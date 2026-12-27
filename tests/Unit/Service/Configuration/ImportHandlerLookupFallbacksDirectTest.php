<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Configuration\ImportComponent;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use OCA\OpenRegister\Service\Configuration\SeedDataObject;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * The lookups and steps of ImportHandler that answer "none" or log instead of
 * failing the import: a seed reference to a schema the instance lacks, the
 * own-schema search (another app's, linked, unlinked, unrunnable), a definition
 * that does not encode, pass 2 for a schema pass 1 did not map, and a seed step
 * that throws.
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

	/**
	 * What the handler logged, as [level, message].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * A log message on which the logger throws, to break a step from inside.
	 *
	 * @var string
	 */
	private string $throwOn = '';

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->class   = new ReflectionClass(ImportHandler::class);
		$this->handler = $this->class->newInstanceWithoutConstructor();
		$this->class->getProperty('schemaMapper')->setValue($this->handler, $this->schemas);
		$this->class->getProperty('schemasMap')->setValue($this->handler, []);
		$this->class->getProperty('objectEntityMapper')->setValue($this->handler, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class));
		// The catalog hands out whichever mappers the test has set on the handler.
		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturnCallback(fn () => $this->class->getProperty('schemaMapper')->getValue($this->handler));
		$catalog->method('registers')->willReturnCallback(fn () => $this->class->getProperty('registerMapper')->getValue($this->handler));
		$catalog->method('tables')->willReturnCallback(fn () => $this->class->getProperty('objectEntityMapper')->getValue($this->handler));
		$this->class->getProperty('catalog')->setValue($this->handler, $catalog);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(function (string|\Stringable $message) use ($level): void {
				if ((string) $message === $this->throwOn) {
					throw new RuntimeException('the seed step broke');
				}

				$this->logged[] = [$level, (string) $message];
			});
		}

		$this->class->getProperty('logger')->setValue($this->handler, $logger);
		$this->class->getProperty('catalog')->setValue($this->handler, $this->catalogOfTheHandlersMappers());
	}

	/**
	 * A catalog that hands out the mappers the handler holds when it is asked, so a test that swaps one sees it.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalogOfTheHandlersMappers(): RegisterSchemaCatalogInterface {
		$read = fn (string $property): mixed => $this->class->getProperty($property)->getValue($this->handler);

		return new class ($read) implements RegisterSchemaCatalogInterface {
			public function __construct(private readonly \Closure $read) {
			}

			public function registers(): RegisterMapperInterface {
				return ($this->read)('registerMapper');
			}

			public function schemas(): SchemaMapperInterface {
				return ($this->read)('schemaMapper');
			}

			public function tables(): MagicMapperInterface {
				return ($this->read)('objectEntityMapper');
			}
		};
	}

	/**
	 * Give the handler a register mapper, and the catalog its seed helpers read from.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 *
	 * @return void
	 */
	private function useRegisters(RegisterMapperInterface $registers): void {
		$this->class->getProperty('registerMapper')->setValue($this->handler, $registers);
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($this->schemas);
		$catalog->method('tables')->willReturn($this->class->getProperty('objectEntityMapper')->getValue($this->handler));
		$this->class->getProperty('catalog')->setValue($this->handler, $catalog);
	}

	/**
	 * A schema of an app, with its slug and id.
	 *
	 * @param int    $id  The id.
	 * @param string $app The application.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, string $app): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('case');
		$schema->setApplication($app);

		return $schema;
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
		$this->useRegisters($this->createMock(RegisterMapperInterface::class));
		$this->schemas->expects($this->once())->method('findBySlug')->willThrowException(new RuntimeException('database gone'));

		$this->assertNull($this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', 'dossiq'));
	}

	public function testAnOwnSchemaSearchWithoutAnAppOrSlugIsNotRun(): void {
		$this->useRegisters($this->createMock(RegisterMapperInterface::class));
		$this->schemas->expects($this->never())->method('findBySlug');

		$this->assertNull($this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', null));
		$this->assertNull($this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', ''));
		$this->assertNull($this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('', 'dossiq'));
	}

	public function testADefinitionThatDoesNotEncodeHashesAsTheEmptyDefinition(): void {
		$broken = $this->call('computeDefinitionHash', ['components' => ['title' => "\xB1\x31"]]);
		$other  = $this->call('computeDefinitionHash', ['components' => ['title' => "\xC3\x28"]]);
		$valid  = $this->call('computeDefinitionHash', ['components' => ['title' => 'Zaak']]);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $broken);
		$this->assertSame($broken, $other, 'Every unencodable definition falls back to the same empty payload.');
		$this->assertNotSame($broken, $valid);
	}

	public function testAnOwnSchemaThatAnotherAppShipsOrARegisterLinksIsNotAdopted(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnMap([[1, []], [2, [7]]]);
		$this->useRegisters($registers);
		$this->schemas->method('findBySlug')->willReturn([self::schema(1, 'pipelinq'), self::schema(2, 'dossiq')]);

		$this->assertNull($this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', 'dossiq'), 'One is pipelinq\'s, the other is in register 7.');
	}

	public function testAnOwnUnlinkedSchemaIsAdopted(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([]);
		$this->useRegisters($registers);
		$this->schemas->method('findBySlug')->willReturn([self::schema(1, 'pipelinq'), self::schema(3, 'dossiq')]);

		$this->assertSame(3, $this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', 'dossiq')?->getId());
	}

	/**
	 * Of several own unlinked rows the highest version is adopted, a tie keeps the first,
	 * and a row whose slug only resembles the asked one is never adopted.
	 *
	 * @return void
	 */
	public function testTheHighestVersionOfTheExactSlugIsAdopted(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([]);
		$this->useRegisters($registers);
		$old = self::schema(4, 'dossiq');
		$old->setVersion('1.2.0');
		$new = self::schema(5, 'dossiq');
		$new->setVersion('1.10.0');
		$tie = self::schema(6, 'dossiq');
		$tie->setVersion('1.10.0');
		$near = self::schema(7, 'dossiq');
		$near->setSlug('Case');
		$near->setVersion('9.0.0');
		$this->schemas->method('findBySlug')->willReturn([$old, $new, $near, $tie]);

		$this->assertSame(5, $this->call('ownUnlinkedSchemas')->findOwnUnlinkedSchema('case', 'dossiq')?->getId());
	}//end testTheHighestVersionOfTheExactSlugIsAdopted()

	public function testPassTwoSkipsASchemaPassOneDidNotMap(): void {
		$run = new ImportRun(data: [], configuration: new Configuration());

		$this->call('resolveSchemaComponentReferences', $run, new ImportComponent(key: 'case', data: ['title' => 'Zaak']));

		$this->assertSame([['debug', '[ImportHandler] Schema not found in map for Pass 2 - skipping cross-reference resolution']], $this->logged);
	}

	public function testAPassTwoSchemaThatFailsIsLoggedAndKeepsItsPassOneVersion(): void {
		$passOne = self::schema(5, 'dossiq');
		$this->class->getProperty('schemasMap')->setValue($this->handler, ['case' => $passOne]);
		$this->throwOn = '[ImportHandler] Resolving cross-references for schema (Pass 2)';

		$this->call('resolveSchemaComponentReferences', new ImportRun(data: [], configuration: new Configuration()), new ImportComponent(key: 'case', data: ['title' => 'Zaak']));

		$this->assertSame([['error', '[ImportHandler] Failed to resolve cross-references for schema (Pass 2)']], $this->logged);
		$this->assertSame($passOne, $this->class->getProperty('schemasMap')->getValue($this->handler)['case']);
	}

	public function testASeedImportThatThrowsKeepsWhatWasImportedAndSaysSo(): void {
		$seed          = ['seedData' => ['objects' => ['case' => [['slug' => 'x', 'title' => 'x']]]]];
		$run           = new ImportRun(data: ['x-openregister' => $seed], configuration: new Configuration());
		$this->throwOn = '[ImportHandler] Seed data import context';
		$run->appId = 'dossiq';

		$this->call('importSeedDataContained', $run);

		$warnings = array_values(array_filter($this->logged, static fn (array $line): bool => $line[0] === 'warning'));
		$this->assertSame([['warning', '[ImportHandler] Seed-data import failed - registers/schemas/objects kept: the seed step broke']], $warnings);
	}

	public function testASeedReferenceToAnUnknownSchemaHasNoUuid(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('no schema "ghost"'));
		$result = [];
		$object = new SeedDataObject(data: ['title' => 'x'], seed: new SeedImport(configData: [], result: $result));

		$this->assertNull($this->call('seedReferenceUuid', $object, 'ghost', 'some-slug'));
	}
}
