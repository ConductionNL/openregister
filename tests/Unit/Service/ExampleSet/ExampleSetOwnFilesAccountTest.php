<?php

/**
 * Tests for setting up OpenRegister's own files account first.
 *
 * Pins `ExampleSetOwnFilesAccount::setUp()`: on a Nextcloud with the setup
 * manager it sets up exactly the account OpenRegister files under, and it
 * never throws, whether the files account, the setup manager or the setup
 * itself fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount;
use OCP\Files\IRootFolder;
use OCP\Files\ISetupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for setUp().
 */
#[CoversClass(ExampleSetOwnFilesAccount::class)]
class ExampleSetOwnFilesAccountTest extends TestCase {

	/**
	 * A container that hands out the given services by id.
	 *
	 * @param array<string, object> $services The services by id.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createStub(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException(message: 'No service ' . $id);
				}

				return $services[$id];
			}
		);

		return $container;
	}//end container()

	/**
	 * The files account OpenRegister writes under, returning the given user.
	 *
	 * @param IUser $user The account's user.
	 *
	 * @return FileAccountInterface The files account.
	 */
	private function filesAccount(IUser $user): FileAccountInterface {
		$account = $this->createStub(originalClassName: FileAccountInterface::class);
		$account->method('getUser')->willReturn($user);

		return $account;
	}//end filesAccount()

	/**
	 * With the setup manager present, exactly OpenRegister's own account is set up,
	 * and the root folder is not touched.
	 *
	 * @return void
	 */
	public function testTheOwnAccountIsSetUpThroughTheSetupManager(): void {
		$user    = $this->createStub(originalClassName: IUser::class);
		$manager = $this->createMock(originalClassName: ISetupManager::class);
		$manager->expects($this->once())->method('setupForUser')->with($user);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');

		$service = new ExampleSetOwnFilesAccount(
			container: $this->container(
				services: [
					FileAccountInterface::class => $this->filesAccount(user: $user),
					ISetupManager::class        => $manager,
					IRootFolder::class          => $root,
				]
			)
		);
		$service->setUp();
	}//end testTheOwnAccountIsSetUpThroughTheSetupManager()

	/**
	 * A failing setup is swallowed: the caller goes on without an error.
	 *
	 * @return void
	 */
	public function testAFailingSetupDoesNotThrow(): void {
		$user    = $this->createStub(originalClassName: IUser::class);
		$manager = $this->createMock(originalClassName: ISetupManager::class);
		$manager->expects($this->once())->method('setupForUser')->willThrowException(new RuntimeException(message: 'storage offline'));

		$service = new ExampleSetOwnFilesAccount(
			container: $this->container(
				services: [
					FileAccountInterface::class => $this->filesAccount(user: $user),
					ISetupManager::class        => $manager,
				]
			)
		);
		$service->setUp();
	}//end testAFailingSetupDoesNotThrow()

	/**
	 * When the files account cannot be resolved, nothing is set up and nothing throws.
	 *
	 * @return void
	 */
	public function testAnUnresolvableFilesAccountSetsUpNothing(): void {
		$manager = $this->createMock(originalClassName: ISetupManager::class);
		$manager->expects($this->never())->method('setupForUser');

		$service = new ExampleSetOwnFilesAccount(container: $this->container(services: [ISetupManager::class => $manager]));
		$service->setUp();
	}//end testAnUnresolvableFilesAccountSetsUpNothing()
}//end class
