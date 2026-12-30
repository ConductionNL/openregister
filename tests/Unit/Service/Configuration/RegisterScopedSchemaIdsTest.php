<?php

/**
 * Unit tests for RegisterScopedSchemaIds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Configuration\RegisterScopedSchemaIds;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which schema ids each declared schema slug may resolve to, per register.
 */
class RegisterScopedSchemaIdsTest extends TestCase {

	/** @var array<int, string> Every register lookup, in order. */
	private array $lookups = [];

	/**
	 * The ids, keyed by register slug, built from answers.
	 *
	 * @param array<string, array|\Throwable> $registers Slug => current schema ids, or what the lookup throws.
	 * @param array                           $data      The configuration payload.
	 *
	 * @return array<string, int[]> The result.
	 */
	private function idsOf(array $registers, array $data): array {
		$mapper = $this->createMock(RegisterMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			function ($id, ...$rest) use ($registers): Register {
				$this->lookups[] = $id . ' ' . json_encode($rest);
				$answer = ($registers[$id] ?? new RuntimeException('not found'));
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				$register = new Register();
				$register->setSchemas($answer);
				return $register;
			}
		);

		return (new RegisterScopedSchemaIds(registerMapper: $mapper))->of(data: $data);
	}//end idsOf()

	public function testAPayloadWithoutRegistersGivesNothingAndLooksNothingUp(): void {
		$this->assertSame([], $this->idsOf([], []));
		$this->assertSame([], $this->idsOf([], ['components' => ['registers' => 'x']]));
		$this->assertSame([], $this->idsOf([], ['components' => ['schemas' => ['a' => []]]]));
		$this->assertSame([], $this->lookups);
	}//end testAPayloadWithoutRegistersGivesNothingAndLooksNothingUp()

	public function testUnusableSchemaSlugListsGiveNothing(): void {
		$data = ['components' => ['registers' => [
			'a' => 'not-an-array',
			'b' => ['title' => 'no schemas'],
			'c' => ['schemas' => 'not-a-list'],
			'd' => ['schemas' => ['', 5, null]],
		]]];

		$this->assertSame([], $this->idsOf(['d' => [1]], $data));
		$this->assertSame([], $this->lookups);
	}//end testUnusableSchemaSlugListsGiveNothing()

	public function testEachSlugGetsTheUnionOfItsRegistersCurrentIds(): void {
		$data = ['components' => ['registers' => [
			'PUB' => ['schemas' => ['Page', 'menu', 'page', '']],
			'cat' => ['schemas' => ['page', 'Item']],
			'new' => ['schemas' => ['item']],
		]]];

		$this->assertSame(
			['page' => [3, 4, 9], 'menu' => [3, 4], 'item' => [4, 9]],
			$this->idsOf(['pub' => [3, '4', 'x'], 'cat' => [4, 9]], $data)
		);
		// Each register is looked up once, lower-cased, without RBAC or multitenancy.
		$this->assertSame(['pub [false,false]', 'cat [false,false]', 'new [false,false]'], $this->lookups);
	}//end testEachSlugGetsTheUnionOfItsRegistersCurrentIds()

	public function testAFailingLookupCountsAsARegisterWithoutSchemas(): void {
		$data = ['components' => ['registers' => [
			'broken' => ['schemas' => ['menu']],
			'pub' => ['schemas' => ['menu', 'page']],
		]]];

		$this->assertSame(
			['menu' => [7], 'page' => [7]],
			$this->idsOf(['broken' => new RuntimeException('boom'), 'pub' => [7]], $data)
		);
	}//end testAFailingLookupCountsAsARegisterWithoutSchemas()

	public function testASlugOnlyNewRegistersDeclareHasNoCandidates(): void {
		$data = ['components' => ['registers' => ['fresh' => ['schemas' => ['thing']]]]];

		$this->assertSame(['thing' => []], $this->idsOf([], $data));
	}//end testASlugOnlyNewRegistersDeclareHasNoCandidates()
}//end class
