<?php

/**
 * A refused related-row filter answers 400, not 500.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RegistryLensException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * `RelatedRowFilterMiddleware` and the multi-schema facet refusal it answers.
 */
#[CoversClass(\OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegistryLensException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
class RelatedRowFilterMiddlewareTest extends TestCase {

	/**
	 * The refusal becomes a 400 carrying the exception's message in the route's error shape.
	 *
	 * @return void
	 */
	public function testTheRefusalAnswers400WithItsMessage(): void {
		$response = (new RelatedRowFilterMiddleware())->afterException(
			controller: $this->createMock(Controller::class),
			methodName: 'index',
			exception: new RelatedRowFilterNotSupportedException('\'_related\' filters are not supported')
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => '\'_related\' filters are not supported'], $response->getData());
	}//end testTheRefusalAnswers400WithItsMessage()

	/**
	 * An unreadable `_registry` lens is an actionable 400, not a 500.
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
	 *
	 * @return void
	 */
	public function testAnUnreadableRegistryLensAnswers400(): void {
		$response = (new RelatedRowFilterMiddleware())->afterException(
			controller: $this->createMock(Controller::class),
			methodName: 'index',
			exception: new RegistryLensException("'_registry[state]' takes none, requested, active, ended, failed.")
		);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => "'_registry[state]' takes none, requested, active, ended, failed."], $response->getData());
	}//end testAnUnreadableRegistryLensAnswers400()

	/**
	 * Every other exception, including a plain InvalidArgumentException, is rethrown.
	 *
	 * @return void
	 */
	public function testOtherExceptionsAreRethrown(): void {
		$this->expectException(\InvalidArgumentException::class);

		(new RelatedRowFilterMiddleware())->afterException(
			controller: $this->createMock(Controller::class),
			methodName: 'index',
			exception: new \InvalidArgumentException('something else')
		);
	}//end testOtherExceptionsAreRethrown()

	/**
	 * 🔴 THE MULTI-SCHEMA FACET ROUTE REFUSES, BEFORE ITS OWN CATCH BLOCKS CAN SWALLOW IT.
	 *
	 * The per-facet queries catch every exception and return empty buckets, so
	 * the refusal has to come first; without it the filter was dropped and the
	 * counts were wrong with only a log line to show for it.
	 *
	 * @return void
	 */
	public function testTheUnionFacetsRefuseRelatedRowFilters(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$search = new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $this->createMock(IDBConnection::class),
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
		$facets = new MagicFacetHandler(db: $this->createMock(IDBConnection::class), logger: $logger, searchHandler: $search);
		$tables = [['tableName' => 'openregister_table_1_2', 'register' => null, 'schema' => new Schema()]];

		foreach (['_related', '_referenced'] as $key) {
			try {
				$facets->getSimpleFacetsUnion(tableConfigs: $tables, query: ['_facets' => ['status'], $key => ['s' => ['case' => ['value' => 'x']]]]);
				$this->fail('Expected a refusal for ' . $key);
			} catch (RelatedRowFilterNotSupportedException $e) {
				$this->assertStringContainsString("'" . $key . "'", $e->getMessage());
			}
		}
	}//end testTheUnionFacetsRefuseRelatedRowFilters()
}//end class
