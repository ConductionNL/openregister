<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Guards the object-source snake_case filter fix in SearchQueryHandler::buildSearchQuery().
 *
 * PHP mangles dots in query-param names to underscores, and STEP 1 rebuilds the
 * nested structure (`@self.register` from `@self_register`). For a schema backed
 * by an external object-source (DBAL virtual register) whose columns are flat
 * snake_case (`product_line`, `app_slug`), that reconstruction wrongly split the
 * column into a nested array and the filter was silently dropped. The fix skips
 * the reconstruction for object-source schemas' non-`@` keys, keeping them
 * literal, while leaving the magic-table (nested-JSON) behaviour unchanged.
 */
class SearchQueryHandlerObjectSourceFilterTest extends TestCase {
	private SchemaMapper $schemaMapper;

	private function makeHandler(): SearchQueryHandler {
		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(
					schemaMapper: $this->schemaMapper
				),
				lenses: new SearchQueryLensServices(
					viewScope: $this->createMock(ViewScopeApplier::class)
				),
				terms: new SearchQueryTermServices(),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsService::class),
					searchTrailService: $this->createMock(SearchTrailService::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}

	/**
	 * A snake_case object-field filter on an object-source schema must survive
	 * as a literal top-level key, not be split into a nested array.
	 */
	public function testObjectSourceSchemaKeepsSnakeCaseColumnLiteral(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => []]]);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->schemaMapper->method('find')->willReturn($schema);

		$result = $this->makeHandler()->buildSearchQuery(
			['product_line' => 'shillinq', '_limit' => '5'],
			null,
			777
		);

		$this->assertArrayHasKey('product_line', $result, 'snake_case column must stay a literal key');
		$this->assertSame('shillinq', $result['product_line']);
		$this->assertArrayNotHasKey('product', $result, 'snake_case column must not be split into a nested array');
	}

	/**
	 * The object-source structural lookup MUST resolve the schema as a system
	 * operation — `find()` called with RBAC and multitenancy disabled — so that
	 * when saasMode is active and the schema lives in another organisation, the
	 * object-source detection still succeeds and snake_case column filters
	 * (e.g. `app_id`) are kept literal instead of being wrongly dot-un-mangled
	 * (openregister#2089 follow-on: cross-org DBAL registers were silently
	 * unfilterable).
	 */
	public function testObjectSourceLookupBypassesRbacAndMultitenancy(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => []]]);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		// A tenant-scoped find() (the default) would throw for a cross-org
		// schema; the handler MUST call it with _rbac=false, _multitenancy=false.
		$this->schemaMapper->expects($this->once())
			->method('find')
			->with(777, $this->anything(), false, false)
			->willReturn($schema);

		$result = $this->makeHandler()->buildSearchQuery(
			['app_id' => '6', '_limit' => '5'],
			null,
			777
		);

		$this->assertArrayHasKey('app_id', $result, 'snake_case column must stay literal for a cross-org object-source schema');
		$this->assertSame('6', $result['app_id']);
		$this->assertArrayNotHasKey('app', $result, 'app_id must not be split into a nested array');
	}//end testObjectSourceLookupBypassesRbacAndMultitenancy()

	/**
	 * A magic-table (non-object-source) schema must keep the historical
	 * dot-un-mangling: `person_address_street` reconstructs a nested `person`.
	 */
	public function testMagicTableSchemaStillUnmanglesUnderscores(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$result = $this->makeHandler()->buildSearchQuery(
			['person_address_street' => 'Main St'],
			null,
			null
		);

		$this->assertArrayHasKey('person', $result, 'nested reconstruction must be preserved for magic-table schemas');
		$this->assertArrayNotHasKey('person_address_street', $result);
	}
}
