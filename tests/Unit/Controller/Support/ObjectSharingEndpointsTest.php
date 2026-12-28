<?php

/**
 * Tests for ObjectSharingEndpoints, the factory behind ObjectSharingEndpointsInterface.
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
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-star-an-object-without-changing-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectSharingEndpoint;
use OCA\OpenRegister\Controller\Support\ObjectSharingEndpoints;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSharingEndpointsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The factory hands out a working endpoint that logs under the controller's file and answers its failure message.
 */
final class ObjectSharingEndpointsTest extends TestCase {

	/**
	 * The factory is the port's implementation and builds the Core endpoint.
	 *
	 * @return void
	 */
	public function testTheFactoryHandsOutTheCoreEndpoint(): void {
		$factory = new ObjectSharingEndpoints(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertInstanceOf(ObjectSharingEndpointsInterface::class, $factory);
		$this->assertInstanceOf(ObjectSharingEndpoint::class, $factory->endpoint(file: 'Some.php', failure: 'failed'));
	}//end testTheFactoryHandsOutTheCoreEndpoint()

	/**
	 * A successful operation's result passes through unchanged.
	 *
	 * @return void
	 */
	public function testAnOperationResultPassesThrough(): void {
		$endpoint = (new ObjectSharingEndpoints(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		))->endpoint(file: 'Some.php', failure: 'failed');

		$this->assertSame(['starred' => true], $endpoint->run(operation: fn (): array => ['starred' => true], context: 'star'));
	}//end testAnOperationResultPassesThrough()

	/**
	 * An unexpected failure is logged under the given file and answered with the given message as a 500.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureAnswersTheGivenMessage(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->anything(),
			$this->callback(fn (array $context): bool => ($context['file'] ?? null) === 'Favourite.php')
		);

		$endpoint = (new ObjectSharingEndpoints(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			logger: $logger
		))->endpoint(file: 'Favourite.php', failure: 'Could not complete the favourite request');

		$answer = $endpoint->run(operation: function (): never {
			throw new RuntimeException('boom');
		}, context: 'star');

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(500, $answer->getStatus());
		$this->assertSame('Could not complete the favourite request', ($answer->getData()['message'] ?? null));
	}//end testAnUnexpectedFailureAnswersTheGivenMessage()
}//end class
