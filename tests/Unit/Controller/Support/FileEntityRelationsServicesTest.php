<?php

/**
 * Unit tests for FileEntityRelationsServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FileEntityRelationsCaller;
use OCA\OpenRegister\Controller\Support\FileEntityRelationsServices;
use OCA\OpenRegister\Controller\Support\FileEntityRelationsStore;
use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\FileEntityRelationsCaller::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FileEntityRelationsServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FileEntityRelationsStore::class)]
class FileEntityRelationsServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$relations = $this->double(EntityMentionDecisionsInterface::class);
		$decisionVisibility = $this->double(DecisionVisibilityInterface::class);
		$userSession = $this->double(IUserSession::class);
		$fileAccess = $this->double(CallerFileRightsInterface::class);

		$services = new FileEntityRelationsServices(
			relations: new FileEntityRelationsStore(
				relations: $relations,
				decisionVisibility: $decisionVisibility
			),
			caller: new FileEntityRelationsCaller(
				userSession: $userSession,
				fileAccess: $fileAccess
			)
		);

		$this->assertSame($relations, $services->relations);
		$this->assertSame($decisionVisibility, $services->decisionVisibility);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($fileAccess, $services->fileAccess);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
