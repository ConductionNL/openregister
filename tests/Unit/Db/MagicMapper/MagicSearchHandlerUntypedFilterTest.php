<?php

/**
 * Magic Search Handler Untyped Filter Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * A filter on an untyped property compares the JSON text of its column, so `lts=true` finds the cycle whose `lts` is `true`.
 */
class MagicSearchHandlerUntypedFilterTest extends TestCase {
	private MagicSearchHandler $handler;

	protected function setUp(): void {
		$logger        = $this->createMock(LoggerInterface::class);
		$this->handler = new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $this->createMock(IDBConnection::class),
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
	}//end setUp()

	/**
	 * The conditions the raw object-filter path writes for one filter.
	 *
	 * @param array<string, mixed> $query      The search query.
	 * @param array<string, mixed> $properties The schema properties.
	 * @param bool                 $isPostgres The platform.
	 *
	 * @return string[]
	 */
	private function conditions(array $query, array $properties, bool $isPostgres): array {
		$schema = new Schema();
		$schema->setProperties($properties);
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value) => "'{$value}'");

		$method = new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql');
		$method->setAccessible(true);

		return $method->invoke($this->handler, new ConditionSqlRun(query: $query, table: new MagicReadTable(schema: $schema), connection: $connection, isPostgres: $isPostgres));
	}//end conditions()

	public static function equalities(): array {
		return [
			'true'        => ['true', "'true'"],
			'false'       => ['false', "'false'"],
			'a date text' => ['2024-11-01', "'\"2024-11-01\"'"],
		];
	}//end equalities()

	#[DataProvider('equalities')]
	public function testEqualityOnAnUntypedPropertyComparesTheJsonTextOnPostgres(string $value, string $literal): void {
		$conditions = $this->conditions(query: ['lts' => $value], properties: ['lts' => ['title' => 'LTS']], isPostgres: true);

		$this->assertCount(1, $conditions);
		$this->assertStringContainsString('::text', (string) $conditions[0]);
		$this->assertStringEndsWith('= '.$literal, (string) $conditions[0]);
	}//end testEqualityOnAnUntypedPropertyComparesTheJsonTextOnPostgres()

	public function testEqualityOnAnUntypedPropertyCastsTheColumnOnTheOtherPlatforms(): void {
		$conditions = $this->conditions(query: ['lts' => 'true'], properties: ['lts' => ['title' => 'LTS']], isPostgres: false);

		$this->assertStringContainsString('CAST(', (string) $conditions[0]);
		$this->assertStringContainsString('AS CHAR)', (string) $conditions[0]);
	}//end testEqualityOnAnUntypedPropertyCastsTheColumnOnTheOtherPlatforms()

	public function testATypedStringPropertyIsNotCast(): void {
		$conditions = $this->conditions(query: ['lts' => 'true'], properties: ['lts' => ['type' => 'string']], isPostgres: true);

		$this->assertStringNotContainsString('::text', (string) $conditions[0]);
		$this->assertStringEndsWith("= 'true'", (string) $conditions[0]);
	}//end testATypedStringPropertyIsNotCast()
}//end class
