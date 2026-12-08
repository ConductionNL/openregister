<?php

/**
 * A dbal-source single-object read with an id that cannot fit an
 * integer-typed key column answers "not found" without querying (#2157).
 *
 * PostgreSQL refuses `WHERE id = 'abc'` on an integer column, which surfaced
 * as a 502 for a plain miss. The provider now finds nothing before it opens a
 * connection at all, so the source is never even resolved.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Integer key columns and ids that cannot fit them.
 */
class DbalObjectSourceProviderIntegerIdTest extends TestCase {
	/**
	 * A provider whose source must never be resolved.
	 *
	 * @return DbalObjectSourceProvider The provider under test.
	 */
	private function providerThatMustNotQuery(): DbalObjectSourceProvider {
		$sourceMapper = $this->createMock(SourceMapper::class);
		$sourceMapper->expects($this->never())->method('findForSystem');
		$sourceMapper->expects($this->never())->method('find');

		return new DbalObjectSourceProvider(
			sourceMapper: $sourceMapper,
			connectionFactory: $this->createMock(DbalConnectionFactory::class),
			logger: new NullLogger()
		);
	}//end providerThatMustNotQuery()

	/**
	 * A sourced table over a schema with the given property types.
	 *
	 * @param array<string, array<string, mixed>> $properties The schema properties.
	 * @param array<string, mixed>                $config     The object-source config.
	 *
	 * @return SourcedTable The sourced table.
	 */
	private function table(array $properties, array $config): SourcedTable {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(11);
		$schema->setSlug('people');
		$schema->setProperties($properties);

		return new SourcedTable(new RegisterSchema($register, $schema), array_merge(['sourceId' => '9', 'table' => 'people'], $config));
	}//end table()

	/**
	 * A slug against an integer primary key finds nothing and opens no connection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function testNonIntegerIdOnIntegerKeyIsNotFound(): void {
		$table = $this->table(['id' => ['type' => 'integer'], 'name' => ['type' => 'string']], ['idColumn' => 'id']);
		$provider = $this->providerThatMustNotQuery();

		$this->assertNull($provider->find(source: $table, id: 'abc'));
		$this->assertNull($provider->find(source: $table, id: '7a'));
		$this->assertNull($provider->find(source: $table, id: '1.5'));
	}//end testNonIntegerIdOnIntegerKeyIsNotFound()

	/**
	 * A composite key with an integer part refuses a non-integer part.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function testCompositeIdWithNonIntegerPartIsNotFound(): void {
		$table = $this->table(
			['tenant_id' => ['type' => 'integer'], 'code' => ['type' => 'string']],
			['idColumn' => null, 'idColumns' => ['tenant_id', 'code']]
		);

		$this->assertNull($this->providerThatMustNotQuery()->find(source: $table, id: 'x::A'));
	}//end testCompositeIdWithNonIntegerPartIsNotFound()

	/**
	 * An integer id, or any id on a string key, still goes to the database.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function testFittingIdsStillQuery(): void {
		foreach ([
			[['id' => ['type' => 'integer']], '7'],
			[['id' => ['type' => 'integer']], '-3'],
			[['id' => ['type' => 'string']], 'abc'],
			[['id' => []], 'abc'],
		] as [$properties, $id]) {
			$sourceMapper = $this->createMock(SourceMapper::class);
			// Reaching the source lookup proves the read went on to the database.
			$sourceMapper->expects($this->once())->method('findForSystem')->willReturn(null);
			$provider = new DbalObjectSourceProvider(
				sourceMapper: $sourceMapper,
				connectionFactory: $this->createMock(DbalConnectionFactory::class),
				logger: new NullLogger()
			);

			$this->assertNull($provider->find(source: $this->table($properties, ['idColumn' => 'id']), id: $id));
		}
	}//end testFittingIdsStillQuery()
}//end class
