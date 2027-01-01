<?php

/**
 * Tests for ObjectShareLookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Service\Sharing\ObjectShareLookup;
use OCP\Files\Folder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The container lookups behind the share listing degrade to null.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sharing\ObjectShareLookup::class)]
class ObjectShareLookupTest extends TestCase {
	/**
	 * A container that resolves the given services and throws for any other id.
	 *
	 * @param array<string,object> $services Services by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException('unknown ' . $id);
				}

				return $services[$id];
			}
		);
		return $container;
	}//end container()

	public function testLookupReturnsNullWhenTheContainerThrows(): void {
		$lookup = new ObjectShareLookup(container: $this->container(services: []));

		$this->assertNull($lookup->lookup(serviceName: 'OCP\\Share\\IManager'));
		$this->assertNull($lookup->currentUserId());
		$this->assertNull($lookup->objectEntity(objectUuid: 'abc'));
		$this->assertNull($lookup->objectFolder(objectUuid: 'abc'));
	}//end testLookupReturnsNullWhenTheContainerThrows()

	public function testCurrentUserIdReadsTheSessionUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$lookup = new ObjectShareLookup(container: $this->container(services: ['OCP\\IUserSession' => $session]));

		$this->assertSame('alice', $lookup->currentUserId());
	}//end testCurrentUserIdReadsTheSessionUser()

	public function testCurrentUserIdIsNullWithoutASessionUser(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$lookup = new ObjectShareLookup(container: $this->container(services: ['OCP\\IUserSession' => $session]));

		$this->assertNull($lookup->currentUserId());
	}//end testCurrentUserIdIsNullWithoutASessionUser()

	public function testCurrentUserIdIsNullWhenTheSessionFails(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willThrowException(new RuntimeException('session storage unavailable'));

		$lookup = new ObjectShareLookup(container: $this->container(services: ['OCP\\IUserSession' => $session]));

		$this->assertNull($lookup->currentUserId());
	}//end testCurrentUserIdIsNullWhenTheSessionFails()

	public function testObjectFolderPassesTheResolvedEntity(): void {
		$entity = new \stdClass();
		$folder = $this->createMock(Folder::class);
		$mapper = new class($entity) {
			public function __construct(private object $entity) {
			}

			public function find(string $uuid): object {
				return $this->entity;
			}
		};
		$files = new class($folder) {
			public mixed $received = null;

			public function __construct(private Folder $folder) {
			}

			public function getObjectFolder(mixed $input): Folder {
				$this->received = $input;
				return $this->folder;
			}
		};

		$lookup = new ObjectShareLookup(container: $this->container(services: [
			'OCA\\OpenRegister\\Db\\MagicMapper' => $mapper,
			'OCA\\OpenRegister\\Service\\FileService' => $files,
		]));

		$this->assertSame($folder, $lookup->objectFolder(objectUuid: 'abc'));
		$this->assertSame($entity, $files->received);
	}//end testObjectFolderPassesTheResolvedEntity()

	/**
	 * Without a FileService there is no folder, and the entity is not looked up.
	 *
	 * @return void
	 */
	public function testObjectFolderIsNullWithoutAFileService(): void {
		$mapper = new class {
			public int $calls = 0;

			public function find(string $uuid): object {
				$this->calls++;
				return new \stdClass();
			}
		};

		$lookup = new ObjectShareLookup(container: $this->container(services: [
			'OCA\\OpenRegister\\Db\\MagicMapper' => $mapper,
		]));

		$this->assertNull($lookup->objectFolder(objectUuid: 'abc'));
		$this->assertSame(0, $mapper->calls);
	}//end testObjectFolderIsNullWithoutAFileService()

	/**
	 * Without a mapper the uuid itself goes to the FileService, and a non-folder answer is null.
	 *
	 * @return void
	 */
	public function testObjectFolderFallsBackToTheUuidAndRefusesANonFolder(): void {
		$files = new class {
			public mixed $received = null;

			public function getObjectFolder(mixed $input): string {
				$this->received = $input;
				return 'not a folder';
			}
		};

		$lookup = new ObjectShareLookup(container: $this->container(services: [
			'OCA\\OpenRegister\\Service\\FileService' => $files,
		]));

		$this->assertNull($lookup->objectFolder(objectUuid: 'abc'));
		$this->assertSame('abc', $files->received);
	}//end testObjectFolderFallsBackToTheUuidAndRefusesANonFolder()

	/**
	 * A FileService that throws gives no folder.
	 *
	 * @return void
	 */
	public function testObjectFolderIsNullWhenTheFileServiceThrows(): void {
		$files = new class {
			public function getObjectFolder(mixed $input): never {
				throw new RuntimeException('no folder');
			}
		};

		$lookup = new ObjectShareLookup(container: $this->container(services: [
			'OCA\\OpenRegister\\Service\\FileService' => $files,
		]));

		$this->assertNull($lookup->objectFolder(objectUuid: 'abc'));
	}//end testObjectFolderIsNullWhenTheFileServiceThrows()

	/**
	 * The entity is null without a mapper, when the mapper finds no object, and when it throws.
	 *
	 * @return void
	 */
	public function testObjectEntityIsNullOnEveryFailure(): void {
		$this->assertNull((new ObjectShareLookup(container: $this->container(services: [])))->objectEntity(objectUuid: 'abc'));

		$empty = new class {
			public function find(string $uuid): ?object {
				return null;
			}
		};
		$lookup = new ObjectShareLookup(container: $this->container(services: ['OCA\\OpenRegister\\Db\\MagicMapper' => $empty]));
		$this->assertNull($lookup->objectEntity(objectUuid: 'abc'));

		$failing = new class {
			public function find(string $uuid): never {
				throw new RuntimeException('gone');
			}
		};
		$lookup = new ObjectShareLookup(container: $this->container(services: ['OCA\\OpenRegister\\Db\\MagicMapper' => $failing]));
		$this->assertNull($lookup->objectEntity(objectUuid: 'abc'));
	}//end testObjectEntityIsNullOnEveryFailure()
}//end class
