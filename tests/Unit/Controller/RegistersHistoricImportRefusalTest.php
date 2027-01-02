<?php

/**
 * RegistersController refuses a historic import for anybody but an administrator,
 * and refuses @self.history on an import that is not historic.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers and reflection use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCA\OpenRegister\Tests\Unit\Controller\Support\RegistersControllerFactory;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Controller\RegistersController
 */
final class RegistersHistoricImportRefusalTest extends TestCase {

	/**
	 * A historic import by a user who is not an administrator is refused with 403 before any row is read.
	 *
	 * @return void
	 */
	public function testAHistoricImportByANonAdministratorIsForbidden(): void {
		$response = $this->call(controller: $this->controller(admin: false), method: 'runImport', args: [['historic' => true]]);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Only an administrator can import historic data.'], $response->getData());
	}//end testAHistoricImportByANonAdministratorIsForbidden()

	/**
	 * A row carrying @self.history on an import without historic=true is refused with 400 naming the field.
	 *
	 * @return void
	 */
	public function testAHistoryOnAnOrdinaryImportIsABadRequest(): void {
		$rows = [['title' => 'Case', '@self' => ['history' => [['action' => 'update', 'at' => '2024-01-02T03:04:05Z']]]]];

		$response = $this->call(controller: $this->controller(admin: true), method: 'historyImportRefusal', args: [['historic' => false], $rows]);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('@self.history', $response->getData()['error']);
	}//end testAHistoryOnAnOrdinaryImportIsABadRequest()

	/**
	 * The same rows on a historic import pass the history check.
	 *
	 * @return void
	 */
	public function testAHistoryOnAHistoricImportIsNotRefused(): void {
		$rows = [['title' => 'Case', '@self' => ['history' => [['action' => 'update', 'at' => '2024-01-02T03:04:05Z']]]]];

		$this->assertNull($this->call(controller: $this->controller(admin: true), method: 'historyImportRefusal', args: [['historic' => true], $rows]));
	}//end testAHistoryOnAHistoricImportIsNotRefused()

	/**
	 * A history in a list held by an envelope is found too; rows without one pass.
	 *
	 * @return void
	 */
	public function testAHistoryInsideAnEnvelopeIsFound(): void {
		$controller = $this->controller(admin: true);
		$envelope   = ['results' => [['title' => 'Case', '@self' => ['history' => []]]], 'total' => 1];
		$plain      = ['results' => [['title' => 'Case', '@self' => ['schema' => 'x']]], 'total' => 1];

		$this->assertSame(400, $this->call(controller: $controller, method: 'historyImportRefusal', args: [['historic' => false], $envelope])->getStatus());
		$this->assertNull($this->call(controller: $controller, method: 'historyImportRefusal', args: [['historic' => false], $plain]));
		$this->assertNull($this->call(controller: $controller, method: 'historyImportRefusal', args: [['historic' => false], 'not json']));
	}//end testAHistoryInsideAnEnvelopeIsFound()

	/**
	 * A controller whose signed-in user is, or is not, an administrator.
	 *
	 * @param bool $admin Whether the user is an administrator.
	 *
	 * @return RegistersController
	 */
	private function controller(bool $admin): RegistersController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$args = [];
		foreach ((new ReflectionMethod(RegistersControllerFactory::class, 'args'))->getParameters() as $parameter) {
			$type = $parameter->getType()->getName();
			if ((new \ReflectionClass($type))->isFinal() === false) {
				$args[$parameter->getName()] = $this->createMock($type);
			}
		}

		$args['userSession'] = $session;
		$args['groupManager'] = $groups;
		$args['registerSerializer'] = new RegisterSerializer($args['schemaMapper'], $args['logger']);

		return RegistersControllerFactory::create(...$args);
	}//end controller()

	/**
	 * Call a private method of the controller.
	 *
	 * @param RegistersController $controller The controller.
	 * @param string              $method     The method name.
	 * @param array<int, mixed>   $args       The positional arguments.
	 *
	 * @return mixed
	 */
	private function call(RegistersController $controller, string $method, array $args): mixed {
		$reflection = new ReflectionMethod($controller, $method);

		return $reflection->invoke($controller, ...$args);
	}//end call()
}//end class
