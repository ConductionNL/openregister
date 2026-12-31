<?php

/**
 * An in-memory schema with one materialised calculation, for the recompute tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Command\Support\RematerialiseEvaluation;
use OCA\OpenRegister\Command\Support\RematerialisePreResolvers;
use OCA\OpenRegister\Command\Support\RematerialiseStorage;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\ReferenceResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Cases whose `label` calculation is their type's title in capitals; the save path materialises it.
 */
final class RecomputeFixture {

	/**
	 * The stored rows by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * The uuids handed to saveObject(), in order.
	 *
	 * @var array<int, string>
	 */
	public array $saved = [];

	/**
	 * The title whose calculation fails to evaluate, if any.
	 *
	 * @var string|null
	 */
	public ?string $failOn = null;

	/**
	 * The register.
	 *
	 * @var Register
	 */
	public Register $register;

	/**
	 * The schema.
	 *
	 * @var Schema
	 */
	public Schema $schema;

	/**
	 * Build the fixture with the given rows.
	 *
	 * @param array<string, array<string, mixed>> $rows The stored rows by uuid.
	 */
	public function __construct(array $rows) {
		$this->rows     = $rows;
		$this->register = new Register();
		$this->register->setId(5);
		$this->register->setSlug('cases');
		$this->schema = new Schema();
		$this->schema->setId(7);
		$this->schema->setSlug('case');
		$this->schema->setProperties(['type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'label' => ['type' => 'string', 'readOnly' => true]]);
		$this->schema->setConfiguration(['x-openregister-calculations' => ['label' => ['expression' => 'upper-title', 'materialise' => true]]]);
	}//end __construct()

	/**
	 * Rows a, b and c are stale; d already holds its value. a, b and d are type x, c is type y.
	 *
	 * @return self The fixture.
	 */
	public static function fourCases(): self {
		return new self(
			[
				'a' => ['type' => 'x', 'title' => 'alpha', 'label' => 'old'],
				'b' => ['type' => 'x', 'title' => 'beta', 'label' => null],
				'c' => ['type' => 'y', 'title' => 'gamma', 'label' => 'old'],
				'd' => ['type' => 'x', 'title' => 'delta', 'label' => 'DELTA'],
			]
		);
	}//end fourCases()

	/**
	 * The storage and evaluation the rematerialiser and the command take.
	 *
	 * @param TestCase $test The test, for its mocks.
	 *
	 * @return array{0: RematerialiseStorage, 1: RematerialiseEvaluation, 2: SchemaTypeConverter}
	 */
	public function wiring(TestCase $test): array {
		$registers = (new \PHPUnit\Framework\MockObject\MockBuilder($test, RegisterMapper::class))->disableOriginalConstructor()->getMock();
		$registers->method('find')->willReturn($this->register);
		$schemas = (new \PHPUnit\Framework\MockObject\MockBuilder($test, SchemaMapper::class))->disableOriginalConstructor()->getMock();
		$schemas->method('find')->willReturn($this->schema);
		$schemas->method('findAll')->willReturn([$this->schema]);

		$magic = (new \PHPUnit\Framework\MockObject\MockBuilder($test, MagicMapper::class))->disableOriginalConstructor()->getMock();
		$magic->method('findAllInRegisterSchemaTable')->willReturnCallback(
			fn ($table, ListQuery $listing): array => $this->list(listing: $listing)
		);
		$magic->method('find')->willReturnCallback(
			fn (string $identifier): ObjectEntity => $this->entity(uuid: $identifier)
		);

		$evaluator = (new \PHPUnit\Framework\MockObject\MockBuilder($test, CalculationEvaluator::class))->disableOriginalConstructor()->getMock();
		$evaluator->method('expressionUsesSequence')->willReturn(false);
		$evaluator->method('evaluate')->willReturnCallback(
			function (array $payload, $expression) {
				if ($this->failOn !== null && ($payload['title'] ?? null) === $this->failOn) {
					throw new \RuntimeException('cannot evaluate '.$this->failOn);
				}

				return strtoupper((string) ($payload['title'] ?? ''));
			}
		);

		$objects = (new \PHPUnit\Framework\MockObject\MockBuilder($test, ObjectService::class))->disableOriginalConstructor()->getMock();
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntity {
				$uuid               = (string) $options->uuid;
				$this->saved[]      = $uuid;
				$object['label']    = strtoupper((string) ($object['title'] ?? ''));
				$this->rows[$uuid]  = $object;
				return $this->entity(uuid: $uuid);
			}
		);

		return [
			new RematerialiseStorage($registers, $schemas, $magic, $objects),
			new RematerialiseEvaluation(
				$evaluator,
				new RematerialisePreResolvers(
					(new \PHPUnit\Framework\MockObject\MockBuilder($test, ReferenceResolver::class))->disableOriginalConstructor()->getMock(),
					(new \PHPUnit\Framework\MockObject\MockBuilder($test, AggregateReferenceResolver::class))->disableOriginalConstructor()->getMock()
				)
			),
			new SchemaTypeConverter(),
		];
	}//end wiring()

	/**
	 * One stored row as an entity.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return ObjectEntity The row.
	 *
	 * @throws DoesNotExistException When no row has the uuid.
	 */
	public function entity(string $uuid): ObjectEntity {
		if (isset($this->rows[$uuid]) === false) {
			throw new DoesNotExistException('No object ' . $uuid);
		}

		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('5');
		$entity->setSchema('7');
		$entity->setOwner('owner-' . $uuid);
		$entity->setObject($this->rows[$uuid]);
		return $entity;
	}//end entity()

	/**
	 * The rows a listing matches: equality on each filter, then the limit.
	 *
	 * @param ListQuery $listing The listing.
	 *
	 * @return ObjectEntity[] The rows.
	 */
	private function list(ListQuery $listing): array {
		$matched = [];
		foreach ($this->rows as $uuid => $row) {
			foreach ($listing->filters as $key => $value) {
				if (($row[$key] ?? null) !== $value) {
					continue 2;
				}
			}

			$matched[] = $this->entity(uuid: (string) $uuid);
		}

		$limit = $listing->limitOrNull();
		if ($limit !== null) {
			$matched = array_slice($matched, 0, $limit);
		}

		return $matched;
	}//end list()
}//end class
