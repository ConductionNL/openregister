<?php

/**
 * A request cannot set the access posture (_rbac, _multitenancy) of an
 * object search; only PHP callers can.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * `buildSearchQuery()` is the request boundary of an object search: what it
 * returns goes to the facet path and to the magic-table searches, which read
 * `_rbac`/`_multitenancy` from the query.
 *
 * @coversDefaultClass \OCA\OpenRegister\Service\Object\SearchQueryHandler
 */
class SearchQueryHandlerAccessPostureTest extends TestCase {

	/**
	 * A handler whose schema lookup answers with one declared property.
	 *
	 * @return SearchQueryHandler
	 */
	private function makeHandler(): SearchQueryHandler {
		$schema = new Schema();
		$schema->setProperties(['origin' => ['type' => 'string']]);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(
					schemaMapper: $schemaMapper
				),
				lenses: new SearchQueryLensServices(
					viewScope: $this->createMock(ViewScopeApplier::class),
					userSession: $this->createMock(IUserSession::class)
				),
				terms: new SearchQueryTermServices(),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsService::class),
					searchTrailService: $this->createMock(SearchTrailService::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}//end makeHandler()

	/**
	 * The spellings a request can carry the posture in.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function forgedPostures(): array {
		return [
			'query string'    => [['_rbac' => 'false', '_multitenancy' => 'false', '_multitenancy_explicit' => 'true']],
			'json body'       => [['_rbac' => false, '_multitenancy' => false, '_multitenancy_explicit' => true]],
			'bracket filter'  => [['filter' => ['_rbac' => 'false', '_multitenancy' => 'false']]],
		];
	}//end forgedPostures()

	/**
	 * The posture is dropped; the other underscore and filter parameters stay.
	 *
	 * @param array<string, mixed> $forged The posture keys the request carries.
	 *
	 * @return void
	 */
	#[DataProvider('forgedPostures')]
	public function testARequestCannotSetTheAccessPosture(array $forged): void {
		$query = $this->makeHandler()->buildSearchQuery(
			$forged + ['_limit' => '5', 'origin' => 'manual'],
			1,
			777
		);

		foreach (['_rbac', '_multitenancy', '_multitenancy_explicit'] as $key) {
			$this->assertArrayNotHasKey($key, $query);
		}

		$this->assertSame('5', $query['_limit']);
		$this->assertSame('manual', $query['origin']);
	}//end testARequestCannotSetTheAccessPosture()
}//end class
