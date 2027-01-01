<?php

/**
 * HeldGrantAnswerTest: an update whose grant reaches too far is answered 202 and held.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\HeldGrantAnswer;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\GrantHoldInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Controller\Support\HeldGrantAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class HeldGrantAnswerTest extends TestCase {

	/**
	 * A container that answers the given service for the grant hold contract, or throws.
	 *
	 * @param mixed $service The service, or a Throwable to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $service): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$get       = $container->method('get')->with(GrantHoldInterface::class);
		if ($service instanceof \Throwable) {
			$get->willThrowException($service);
			return $container;
		}

		$get->willReturn($service);

		return $container;
	}//end container()

	/**
	 * A held grant is answered 202 with the share, the threshold and the held grant itself.
	 *
	 * @return void
	 */
	public function testHeldGrantIsAnswered202(): void {
		$schema   = new Schema();
		$document = ['authorization' => ['read' => ['iedereen']]];
		$held     = ['id' => 'h-1', 'share' => 87.5, 'threshold' => 50];
		$hold     = $this->createMock(GrantHoldInterface::class);
		$hold->expects($this->once())->method('hold')->with($schema, $document, 'admin')->willReturn($held);

		$response = HeldGrantAnswer::for($this->container($hold), $schema, $document, 'admin');

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$data = $response->getData();
		$this->assertTrue($data['held']);
		$this->assertSame('grant_held', $data['reason']);
		$this->assertSame(
			'This grant reaches 87.5% of the register, above the 50% threshold. It waits for a second administrator; nothing of this update was saved.',
			$data['message']
		);
		$this->assertSame($held, $data['heldGrant']);
	}//end testHeldGrantIsAnswered202()

	/**
	 * A grant the hold lets through answers null, so the update goes on.
	 *
	 * @return void
	 */
	public function testGrantNotHeldAnswersNull(): void {
		$hold = $this->createMock(GrantHoldInterface::class);
		$hold->method('hold')->willReturn(null);

		$this->assertNull(HeldGrantAnswer::for($this->container($hold), new Register(), ['title' => 'x'], 'admin'));
	}//end testGrantNotHeldAnswersNull()

	/**
	 * A container that cannot build the hold, or builds something else, leaves the update as it was.
	 *
	 * @return void
	 */
	public function testUnresolvableOrWrongServiceAnswersNull(): void {
		$this->assertNull(HeldGrantAnswer::for($this->container(new RuntimeException('no hold')), new Register(), [], 'admin'));
		$this->assertNull(HeldGrantAnswer::for($this->container(new stdClass()), new Register(), [], 'admin'));
	}//end testUnresolvableOrWrongServiceAnswersNull()
}//end class
