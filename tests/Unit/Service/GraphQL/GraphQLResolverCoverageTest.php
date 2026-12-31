<?php
/**
 * GraphQLResolver: a relation resolved by an earlier flush, and a register lookup that fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use GraphQL\Executor\Promise\Adapter\SyncPromiseQueue;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverObjects;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverRights;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping;
use OCA\OpenRegister\Service\GraphQL\ListAggregations;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationScope;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\ListAggregations::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectFindRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\ListConnection::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\ListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLObjectArray::class)]
class GraphQLResolverCoverageTest extends TestCase {

	/**
	 * The resolver over doubles.
	 *
	 * @param RelationHandler    $relations    The relation handler.
	 * @param RegisterMapper     $registers    The register mapper.
	 * @param GetObject          $getObject    The record lookup.
	 * @param TranslationHandler $translations The translation handler.
	 * @param LoggerInterface    $logger       The logger.
	 * @param ObjectService|null $objectService The object service.
	 *
	 * @return GraphQLResolver
	 */
	private function resolver(
		RelationHandler $relations,
		RegisterMapper $registers,
		GetObject $getObject,
		TranslationHandler $translations,
		LoggerInterface $logger,
		?ObjectService $objectService = null
	): GraphQLResolver {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('filterReadableProperties')->willReturnArgument(1);

		return new GraphQLResolver(
			new GraphQLResolverObjects($getObject, ($objectService ?? $this->createMock(ObjectService::class)), $relations, $registers),
			new GraphQLResolverRights($this->createMock(PermissionHandler::class), $rbac, new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()),
			new GraphQLResolverShaping(
				$translations,
				new ListAggregations(runner: $this->createMock(AggregationRunner::class), validator: new TimeseriesRequestValidator())
			),
			$logger
		);
	}//end resolver()

	/**
	 * A relation the batch did not return flushes again with an empty buffer and loads nothing more.
	 *
	 * @return void
	 */
	public function testASecondFlushWithAnEmptyBufferLoadsNothing(): void {
		$found = new ObjectEntity();
		$found->setUuid('uuid-a');
		$found->setObject(['name' => 'A']);

		$relations = $this->createMock(RelationHandler::class);
		$relations->expects($this->once())->method('bulkLoadRelationshipsBatched')
			->with(['uuid-a', 'uuid-b'])
			->willReturn(['uuid-a' => $found]);

		$resolver = $this->resolver(
			$relations,
			$this->createMock(RegisterMapper::class),
			$this->createMock(GetObject::class),
			$this->createMock(TranslationHandler::class),
			$this->createMock(LoggerInterface::class)
		);

		$a = $resolver->resolveRelation('uuid-a');
		$b = $resolver->resolveRelation('uuid-b');
		SyncPromiseQueue::run();

		$this->assertSame('A', $a->result['name']);
		$this->assertNull($b->result);
	}//end testASecondFlushWithAnEmptyBufferLoadsNothing()

	/**
	 * A register list that fails is logged as a warning; an error from it during shaping is logged at debug.
	 *
	 * @return void
	 */
	public function testAFailingRegisterLookupIsLoggedAndTheRecordStillRenders(): void {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('zaak');

		$calls     = 0;
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->exactly(2))->method('findAll')->willReturnCallback(
			static function () use (&$calls): array {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('database gone');
				}

				throw new \Error('mapper broken');
			}
		);

		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setObject(['title' => 'Eerste']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('setRegister');
		$objectService->method('buildSearchQuery')->willReturn([]);
		$objectService->method('searchObjectsPaginated')->willReturn(['results' => [$object], 'total' => 1]);

		$translations = $this->createMock(TranslationHandler::class);
		$translations->expects($this->once())->method('resolveTranslationsForRender')
			->with(
				$this->callback(static fn (array $data): bool => $data['title'] === 'Eerste' && $data['_uuid'] === 'obj-1'),
				$this->callback(static fn (TranslationScope $scope): bool => $scope->register === null && $scope->schema === $schema)
			)
			->willReturn(['title' => 'First']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Could not find register for schema 9: database gone');
		$logger->expects($this->once())->method('debug')
			->with('[GraphQLResolver] register lookup for translation context failed: mapper broken');

		$result = $this->resolver(
			$this->createMock(RelationHandler::class),
			$registers,
			$this->createMock(GetObject::class),
			$translations,
			$logger,
			$objectService
		)->resolveList($schema, ['first' => 5]);

		$this->assertSame(['title' => 'First'], $result['edges'][0]['node']);
		$this->assertSame(1, $result['totalCount']);
	}//end testAFailingRegisterLookupIsLoggedAndTheRecordStillRenders()
}//end class
