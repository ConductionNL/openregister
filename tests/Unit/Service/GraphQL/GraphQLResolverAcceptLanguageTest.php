<?php

/**
 * A GraphQL list answers translatable properties in the language the request asks for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverObjects;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverRights;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping;
use OCA\OpenRegister\Service\GraphQL\ListAggregations;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Runs a real TranslationHandler behind the resolver, so the language the request asks for
 * decides which stored value a list node carries.
 */
final class GraphQLResolverAcceptLanguageTest extends TestCase {

	/**
	 * Build a resolver whose list answers one stored row, under the given Accept-Language header.
	 *
	 * @param string $header The Accept-Language header of the request.
	 *
	 * @return GraphQLResolver The resolver.
	 */
	private function resolver(string $header): GraphQLResolver {
		$row = [
			'_uuid'        => 'row-1',
			'naam'         => ['nl' => 'Ding', 'en' => 'Widget'],
			'omschrijving' => ['nl' => 'Een ding'],
		];

		$objects = $this->createMock(ObjectService::class);
		$objects->method('setRegister')->willReturn($objects);
		$objects->method('setSchema')->willReturn($objects);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['results' => [$row], 'total' => 1, 'limit' => 10, 'offset' => 0]);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('producten');
		$register->setSchemas([1]);
		$register->setLanguages(['nl', 'en']);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);

		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('filterReadableProperties')->willReturnCallback(
			static fn (Schema $schema, array $probe): array => $probe
		);

		$languages = new LanguageService();
		$languages->setAcceptedLanguages(LanguageService::parseAcceptLanguageHeader($header));

		return new GraphQLResolver(
			new GraphQLResolverObjects($this->createMock(GetObject::class), $objects, $this->createMock(RelationHandler::class), $registers),
			new GraphQLResolverRights(
				$this->createMock(PermissionHandler::class),
				$rbac,
				new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			new GraphQLResolverShaping(
				new TranslationHandler($languages, $this->createMock(LoggerInterface::class)),
				new ListAggregations(runner: $this->createMock(AggregationRunner::class), validator: new TimeseriesRequestValidator())
			),
			$this->createMock(LoggerInterface::class)
		);
	}//end resolver()

	/**
	 * The schema `producten` with two translatable properties.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('producten');
		$schema->setProperties(
			[
				'naam'         => ['type' => 'string', 'translatable' => true],
				'omschrijving' => ['type' => 'string', 'translatable' => true],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * With `Accept-Language: en` the node carries the English value, and the property that has
	 * no English value falls back.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-graphql-query-with-accept-language-header
	 *
	 * @return void
	 */
	public function testEnglishHeaderResolvesEnglishValuesOrFallsBack(): void {
		$connection = $this->resolver('en')->resolveList($this->schema(), ['first' => 10]);
		$node       = $connection['edges'][0]['node'];

		$this->assertSame('Widget', $node['naam']);
		$this->assertSame('Een ding', $node['omschrijving']);
	}//end testEnglishHeaderResolvesEnglishValuesOrFallsBack()

	/**
	 * A different header gives the other stored value, so the language really decides.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-graphql-query-with-accept-language-header
	 *
	 * @return void
	 */
	public function testDutchHeaderResolvesDutchValues(): void {
		$connection = $this->resolver('nl')->resolveList($this->schema(), ['first' => 10]);

		$this->assertSame('Ding', $connection['edges'][0]['node']['naam']);
	}//end testDutchHeaderResolvesDutchValues()
}//end class
