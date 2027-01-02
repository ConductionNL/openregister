<?php

/**
 * The save-time declaration steps run in slot order and take contributed checks only in free slots of their section.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use LogicException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationSteps;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSaveCheckState;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(SchemaDeclarationSteps::class)]
class SchemaDeclarationStepsTest extends TestCase {

	/**
	 * Steps with the given contributed checks already collected in the save-check state.
	 *
	 * @param array<int, SchemaDeclarationCheckInterface> $contributed The contributed checks.
	 * @param array<int, string>                          $calls       Collects the authorization check's calls.
	 *
	 * @return SchemaDeclarationSteps
	 */
	private function steps(array $contributed, array &$calls=[]): SchemaDeclarationSteps {
		$state = new SchemaSaveCheckState();
		$state->contributed = $contributed;

		return new SchemaDeclarationSteps(
			logger: new NullLogger(),
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			authorizationCheck: static function (Schema $schema) use (&$calls): void {
				$calls[] = 'authorization';
			},
			state: $state,
			findSchema: static fn (string $id): Schema => new Schema()
		);
	}//end steps()

	/**
	 * A contributed check at the given slot that records its run.
	 *
	 * @param int                $slot  The slot.
	 * @param array<int, string> $order Collects the runs.
	 *
	 * @return SchemaDeclarationCheckInterface
	 */
	private function check(int $slot, array &$order): SchemaDeclarationCheckInterface {
		$check = $this->createMock(SchemaDeclarationCheckInterface::class);
		$check->method('position')->willReturn($slot);
		$check->method('check')->willReturnCallback(static function () use (&$order, $slot): void {
			$order[] = 'contributed '.$slot;
		});
		return $check;
	}//end check()

	/**
	 * The own steps and a contributed check in the same section run together, in slot order.
	 *
	 * @return void
	 */
	public function testStepsRunInSlotOrder(): void {
		$order = [];
		$steps = $this->steps(contributed: [$this->check(slot: SchemaDeclarationOrder::CONSENT + 1, order: $order)]);
		$own   = [
			SchemaDeclarationOrder::RELATIONS => static function () use (&$order): void {
				$order[] = 'relations';
			},
			SchemaDeclarationOrder::CONSENT => static function () use (&$order): void {
				$order[] = 'consent';
			},
		];

		$steps->run(steps: $own, schema: new Schema());

		$this->assertSame(['consent', 'contributed '.(SchemaDeclarationOrder::CONSENT + 1), 'relations'], $order);
	}//end testStepsRunInSlotOrder()

	/**
	 * A contributed check whose slot lies in another section is left for that section.
	 *
	 * @return void
	 */
	public function testAContributedCheckOfAnotherSectionDoesNotRun(): void {
		$order = [];
		$steps = $this->steps(contributed: [$this->check(slot: SchemaDeclarationOrder::REGISTRY, order: $order)]);

		$steps->run(steps: [SchemaDeclarationOrder::CONSENT => static fn () => null], schema: new Schema());

		$this->assertSame([], $order);
	}//end testAContributedCheckOfAnotherSectionDoesNotRun()

	/**
	 * A contributed check on a slot the section fills itself is a programming error.
	 *
	 * @return void
	 */
	public function testAContributedCheckOnAnOwnSlotIsRefused(): void {
		$order = [];
		$steps = $this->steps(contributed: [$this->check(slot: SchemaDeclarationOrder::CONSENT, order: $order)]);

		$this->expectException(LogicException::class);
		$steps->run(steps: [SchemaDeclarationOrder::CONSENT => static fn () => null], schema: new Schema());
	}//end testAContributedCheckOnAnOwnSlotIsRefused()

	/**
	 * The access section's authorization slot calls the mapper's own authorization check.
	 *
	 * @return void
	 */
	public function testTheAuthorizationSlotCallsTheMappersCheck(): void {
		$calls  = [];
		$steps  = $this->steps(contributed: [], calls: $calls);
		$access = $steps->accessSteps(schema: new Schema());

		$access[SchemaDeclarationOrder::AUTHORIZATION]();

		$this->assertSame(['authorization'], $calls);
		$this->assertSame([SchemaDeclarationOrder::CONSENT, SchemaDeclarationOrder::RELATIONS], array_keys($steps->behaviourSteps(schema: new Schema())));
	}//end testTheAuthorizationSlotCallsTheMappersCheck()
}//end class
