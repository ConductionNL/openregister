<?php

/**
 * ReindexSelection::fromRequest() and its id and register readers, shape by shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\ReindexRefusedException;
use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexSelection::class)]
#[UsesClass(ReindexScope::class)]
final class ReindexSelectionFromRequestTest extends TestCase {

	/**
	 * Request parameters and the stored selection, or the refusal, each one gives.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>|string}>
	 */
	public static function requests(): array {
		$mixed = 'Send exactly one selection: a register and schema (with or without filters), or a list of object ids, not both.';
		$none  = 'Send exactly one selection: a register and schema (with or without filters), or a list of object ids.';
		$scope = 'A register selection names both the register and the schema by their numeric id.';
		$ids   = 'The ids are a non-empty list of object ids.';
		$oneId = 'Every id in the list is a non-empty object id.';

		return [
			'ids with a register'            => [['ids' => ['a'], 'register' => 1], $mixed],
			'ids with a schema'              => [['ids' => ['a'], 'schema' => 1], $mixed],
			'ids with filters'               => [['ids' => ['a'], 'filters' => ['x' => 1]], $mixed],
			'ids with empty filters'         => [['ids' => [' a ', 7, 'a']], ['kind' => 'ids', 'register' => null, 'schema' => null, 'filters' => [], 'ids' => ['a', '7']]],
			'ids with empty filters given'   => [['ids' => ['b'], 'filters' => []], ['kind' => 'ids', 'register' => null, 'schema' => null, 'filters' => [], 'ids' => ['b']]],
			'ids not a list'                 => [['ids' => 'a'], $ids],
			'ids empty'                      => [['ids' => []], $ids],
			'an empty id'                    => [['ids' => ['a', '  ']], $oneId],
			'a float id'                     => [['ids' => [1.5]], $oneId],
			'nothing'                        => [[], $none],
			'filters only'                   => [['filters' => ['x' => 1]], $none],
			'register only'                  => [['register' => 2], $scope],
			'schema zero'                    => [['register' => 2, 'schema' => 0], $scope],
			'schema negative'                => [['register' => 2, 'schema' => -3], $scope],
			'register as string zero'        => [['register' => '0', 'schema' => 3], $scope],
			'register with a sign'           => [['register' => '+2', 'schema' => 3], $scope],
			'register as float'              => [['register' => 2.0, 'schema' => 3], $scope],
			'numeric strings'                => [['register' => '2', 'schema' => '3'], ['kind' => 'schema', 'register' => 2, 'schema' => 3, 'filters' => [], 'ids' => []]],
			'filters'                        => [['register' => 2, 'schema' => 3, 'filters' => ['x' => 1]], ['kind' => 'filter', 'register' => 2, 'schema' => 3, 'filters' => ['x' => 1], 'ids' => []]],
			'filters not an object'          => [['register' => 2, 'schema' => 3, 'filters' => 'x'], 'The filters are an object of object list filters.'],
		];
	}//end requests()

	/**
	 * Each request shape gives its selection or its refusal.
	 *
	 * @param array<string, mixed>        $params   The request parameters.
	 * @param array<string, mixed>|string $expected The stored selection, or the refusal message.
	 *
	 * @return void
	 */
	#[DataProvider('requests')]
	public function testEachShapeGivesItsSelectionOrRefusal(array $params, array|string $expected): void {
		if (is_string($expected) === true) {
			$this->expectException(ReindexRefusedException::class);
			$this->expectExceptionMessage($expected);
		}

		$this->assertSame($expected, ReindexSelection::fromRequest($params)->toArray());
	}//end testEachShapeGivesItsSelectionOrRefusal()
}//end class
