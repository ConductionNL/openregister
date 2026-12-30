<?php

/**
 * GET /api/objects/shared-with-me: a failed batch lookup is a logged 500 without the data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsSharedWithMeController;
use OCA\OpenRegister\Controller\Support\ObjectsSharedWithMeServices;
use OCA\OpenRegister\Controller\Support\SharedWithMeCaller;
use OCA\OpenRegister\Controller\Support\SharedWithMeReading;
use OCA\OpenRegister\Controller\Support\SharedWithMeRows;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The listing catches a failed read, logs its class (never its message) and answers 500.
 */
final class ObjectsSharedWithMeFailedReadTest extends TestCase {

	/**
	 * A lookup across the register tables that throws answers 500 and logs the exception class once.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsALogged500(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bram');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->method('grantedObjectUuidsFor')->with('bram', 'read')->willReturn(['u-1' => 1]);

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->once())->method('findMultipleAcrossAllMagicTables')
			->with(['u-1'])
			->willThrowException(new RuntimeException('secret table detail'));
		$objects->expects($this->never())->method('findAcross');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[ObjectsSharedWithMe] listing failed',
			$this->callback(
				static fn (array $context): bool => $context['exception'] === RuntimeException::class
					&& in_array('secret table detail', $context, true) === false
			)
		);

		$controller = new ObjectsSharedWithMeController(
			request: $this->createMock(IRequest::class),
			services: new ObjectsSharedWithMeServices(
				caller: new SharedWithMeCaller(
					session: $session,
					grants: $grants
				),
				reading: new SharedWithMeReading(
					rows: new SharedWithMeRows(objects: $objects),
					logger: $logger
				)
			)
		);

		$response = $controller->index();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to list shared objects'], $response->getData());
	}//end testAFailedLookupIsALogged500()
}//end class
