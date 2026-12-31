<?php

/**
 * Tests for the source lookup of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-source-resolution-system-context/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Only a database source loaded in system context resolves, paired with the schema's scalar columns.
 */
final class DbalSourceResolverTest extends TestCase {

	/**
	 * A source of the given type.
	 *
	 * @param string $type The source type.
	 *
	 * @return Source
	 */
	private function source(string $type): Source {
		$source = new Source();
		$source->setType($type);
		return $source;
	}//end source()

	/**
	 * A resolver over the given sources lookup.
	 *
	 * @param ConnectedSourcesInterface $sources The lookup.
	 * @param LoggerInterface|null      $logger  The logger.
	 *
	 * @return DbalSourceResolver
	 */
	private function resolver(ConnectedSourcesInterface $sources, ?LoggerInterface $logger = null): DbalSourceResolver {
		return new DbalSourceResolver(
			sources: $sources,
			config: new DbalSourceConfig(),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end resolver()

	/**
	 * A database source is loaded in system context and paired with the scalar columns only.
	 *
	 * @return void
	 */
	public function testDatabaseSourceResolvesWithScalarColumns(): void {
		$database = $this->source(type: 'database');
		$sources  = $this->createMock(ConnectedSourcesInterface::class);
		$sources->expects($this->once())->method('forSystem')->with('12')->willReturn($database);

		$schema = new Schema();
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'age'  => ['type' => 'integer'],
			'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
		]);

		$context = $this->resolver(sources: $sources)->resolveContext(config: ['sourceId' => 12], schema: $schema);

		$this->assertSame($database, $context[0]);
		$this->assertSame(['name', 'age'], $context[1]);
	}//end testDatabaseSourceResolvesWithScalarColumns()

	/**
	 * A config without a sourceId never looks a source up.
	 *
	 * @return void
	 */
	public function testMissingSourceIdResolvesNothing(): void {
		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->expects($this->never())->method('forSystem');

		$this->assertNull($this->resolver(sources: $sources)->resolveSource(config: []));
	}//end testMissingSourceIdResolvesNothing()

	/**
	 * A source of another type does not resolve, and the context reports it.
	 *
	 * @return void
	 */
	public function testNonDatabaseSourceDoesNotResolve(): void {
		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->method('forSystem')->willReturn($this->source(type: 'api'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('no source resolved'));

		$resolver = $this->resolver(sources: $sources, logger: $logger);
		$this->assertNull($resolver->resolveContext(config: ['sourceId' => 'x'], schema: new Schema()));
	}//end testNonDatabaseSourceDoesNotResolve()

	/**
	 * A lookup that throws is logged and resolves nothing.
	 *
	 * @return void
	 */
	public function testFailingLookupResolvesNothing(): void {
		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->method('forSystem')->willThrowException(new RuntimeException('gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not load source "9"'));

		$this->assertNull($this->resolver(sources: $sources, logger: $logger)->resolveSource(config: ['sourceId' => '9']));
	}//end testFailingLookupResolvesNothing()
}//end class
