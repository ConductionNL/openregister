<?php

/**
 * Scenario: Deactivate a processing activity (avg-verwerkingsregister).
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
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\VerwerkingsactiviteitenControllerServices;
use OCA\OpenRegister\Controller\VerwerkingsactiviteitenController;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An activity that is no longer performed is archived, never removed.
 */
final class VerwerkingsactiviteitenDeactivateScenarioTest extends TestCase {
	use AdminFollowsGroups;

	private function activity(): Verwerkingsactiviteit {
		$activity = new Verwerkingsactiviteit();
		$activity->setId(7);
		$activity->setUuid('va-papier');
		$activity->setCode('VA-7');
		$activity->setName('Papieren correspondentie archivering');
		$activity->setStatus('published');

		return $activity;
	}//end activity()

	private function controller(Verwerkingsactiviteit $activity, VerwerkingsactiviteitMapper $mapper, array $params): VerwerkingsactiviteitenController {
		$mapper->method('find')->willReturn($activity);
		$mapper->method('resolveReference')->willReturn($activity);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groups);
		$groups->method('getUserGroupIds')->willReturn(['admin']);
		$groups->method('isAdmin')->willReturn(false);

		return new VerwerkingsactiviteitenController(
			$request,
			new VerwerkingsactiviteitenControllerServices(
				$mapper,
				new ControllerSession($session, $groups, $this->createMock(LoggerInterface::class)),
				$this->createMock(IDBConnection::class),
				$this->createMock(OrganisationService::class),
			)
		);
	}//end controller()

	/**
	 * Setting the status to archived keeps the activity in the register and saves the change.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-deactivate-a-processing-activity
	 */
	public function testSettingTheStatusToArchivedKeepsTheActivity(): void {
		$activity = $this->activity();
		$mapper = $this->createMock(VerwerkingsactiviteitMapper::class);
		$mapper->expects($this->once())->method('update')->with($activity)->willReturnArgument(0);
		$mapper->expects($this->never())->method('delete');

		$response = $this->controller($activity, $mapper, ['status' => 'archived'])->update('va-papier');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('archived', $response->getData()['status']);
		$this->assertSame('archived', $activity->getStatus());
	}//end testSettingTheStatusToArchivedKeepsTheActivity()

	/**
	 * A delete request archives the activity instead of deleting the row.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-deactivate-a-processing-activity
	 */
	public function testADeleteRequestArchivesInsteadOfDeleting(): void {
		$activity = $this->activity();
		$mapper = $this->createMock(VerwerkingsactiviteitMapper::class);
		$mapper->expects($this->once())->method('update')->with($activity)->willReturnArgument(0);
		$mapper->expects($this->never())->method('delete');

		$response = $this->controller($activity, $mapper, [])->destroy('va-papier');

		$this->assertSame(204, $response->getStatus());
		$this->assertSame('archived', $activity->getStatus());
	}//end testADeleteRequestArchivesInsteadOfDeleting()
}//end class
