<?php

/**
 * GenericInitializeActionsTest: a seeded action reaches an instance that already has a matrix.
 *
 * The repair step used to write the seed only into an EMPTY matrix. Every
 * instance that ran it once kept that first matrix forever, so an action added
 * to the seed later (`flow.read`) never arrived: an unlisted action is
 * admin-only, and every non-admin flow author got 403 on the version history.
 *
 * These tests pin the merge: a seeded action the stored matrix lacks is added,
 * and an entry the stored matrix already has is never touched, because that
 * entry may be an admin's narrowing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-creating-editing-and-running-a-flow-are-named-rights
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Repair;

use OCA\OpenRegister\AppHost\Repair\GenericInitializeActions;
use OCA\OpenRegister\AppHost\Service\GenericActionAuthService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\AppHost\Repair\GenericInitializeActions::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Service\GenericActionAuthService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class GenericInitializeActionsTest extends TestCase {

	/**
	 * The in-memory app config store, keyed "app/key".
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	/**
	 * A temporary app directory holding a hand-written seed, or '' when unused.
	 *
	 * @var string
	 */
	private string $appDir = '';

	/**
	 * Remove the temporary seed directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		if ($this->appDir !== '' && is_dir($this->appDir) === true) {
			@unlink($this->appDir . '/lib/actions.seed.json');
			@rmdir($this->appDir . '/lib');
			@rmdir($this->appDir);
		}

	}//end tearDown()

	/**
	 * A REAL action-auth service over an in-memory app config.
	 *
	 * @param bool $admin Whether the user the service judges is an admin.
	 *
	 * @return GenericActionAuthService
	 */
	private function actionAuth(bool $admin=false): GenericActionAuthService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$app . '/' . $key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->store[$app . '/' . $key] = $value;
				return true;
			}
		);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($admin);
		$groupManager->method('getUserGroupIds')->willReturn([]);

		return new GenericActionAuthService('openregister', $appConfig, $groupManager);

	}//end actionAuth()

	/**
	 * The repair step, reading its seed from the given app directory.
	 *
	 * @param GenericActionAuthService $actionAuth The action-auth service.
	 * @param string $appPath The app directory holding lib/actions.seed.json.
	 *
	 * @return GenericInitializeActions
	 */
	private function repair(GenericActionAuthService $actionAuth, string $appPath): GenericInitializeActions {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($appPath);

		return new GenericInitializeActions(
			'openregister',
			$actionAuth,
			$appManager,
			$this->createMock(LoggerInterface::class)
		);

	}//end repair()

	/**
	 * Write a seed file into a fresh temporary app directory.
	 *
	 * @param array<string, array<int, string>> $actions The seeded actions.
	 *
	 * @return string The app directory.
	 */
	private function seedDir(array $actions): string {
		$this->appDir = sys_get_temp_dir() . '/or-seed-test-' . bin2hex(random_bytes(6));
		mkdir($this->appDir . '/lib', 0777, true);
		file_put_contents($this->appDir . '/lib/actions.seed.json', json_encode(['actions' => $actions]));

		return $this->appDir;

	}//end seedDir()

	/**
	 * A signed-in non-admin.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		return $user;

	}//end user()

	/**
	 * Control: an empty matrix is seeded from the file, as it always was.
	 *
	 * @return void
	 */
	public function testAnEmptyMatrixIsSeededFromTheFile(): void {
		$actionAuth = $this->actionAuth();
		$dir        = $this->seedDir(['item.publish' => ['@authenticated'], 'item.purge' => ['admin']]);

		$this->repair($actionAuth, $dir)->run($this->createMock(IOutput::class));

		$this->assertSame(
			['item.publish' => ['@authenticated'], 'item.purge' => ['admin']],
			$actionAuth->getMatrix()
		);

	}//end testAnEmptyMatrixIsSeededFromTheFile()

	/**
	 * A seed file that exists but cannot be read leaves the matrix as it is,
	 * with a warning saying so.
	 *
	 * @return void
	 */
	public function testAnUnreadableSeedLeavesTheMatrixUnchanged(): void {
		$actionAuth = $this->actionAuth();
		$actionAuth->setMatrix(['item.publish' => ['@authenticated']]);
		$dir = $this->seedDir(['item.publish' => ['@authenticated'], 'item.read' => ['@authenticated']]);
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => str_ends_with((string)$args[0], '/actions.seed.json') ? false : $real(...$args)
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Could not read actions.seed.json — matrix left unchanged (default-deny).');
		$output->expects($this->never())->method('info');

		$this->repair($actionAuth, $dir)->run($output);

		$this->assertSame(['item.publish' => ['@authenticated']], $actionAuth->getMatrix());

	}//end testAnUnreadableSeedLeavesTheMatrixUnchanged()

	/**
	 * THE DEFECT: an action added to the seed after the first run never arrived.
	 *
	 * @return void
	 */
	public function testAnExistingMatrixGainsASeededActionItLacks(): void {
		$actionAuth = $this->actionAuth();
		$actionAuth->setMatrix(['item.publish' => ['@authenticated']]);
		$dir = $this->seedDir(['item.publish' => ['@authenticated'], 'item.read' => ['@authenticated']]);

		$this->repair($actionAuth, $dir)->run($this->createMock(IOutput::class));

		$this->assertSame(['@authenticated'], ($actionAuth->getMatrix()['item.read'] ?? null));

	}//end testAnExistingMatrixGainsASeededActionItLacks()

	/**
	 * An entry the stored matrix already has is never overwritten by the seed.
	 *
	 * An admin who narrowed a right to a group, or to admin-only, keeps that.
	 *
	 * @return void
	 */
	public function testAnEntryAlreadyStoredIsNeverOverwritten(): void {
		$actionAuth = $this->actionAuth();
		$actionAuth->setMatrix(['item.publish' => ['editors'], 'item.purge' => ['admin']]);
		$dir = $this->seedDir(
			[
				'item.publish' => ['@authenticated'],
				'item.purge'   => ['@authenticated'],
				'item.read'    => ['@authenticated'],
			]
		);

		$this->repair($actionAuth, $dir)->run($this->createMock(IOutput::class));

		$matrix = $actionAuth->getMatrix();
		$this->assertSame(['editors'], $matrix['item.publish']);
		$this->assertSame(['admin'], $matrix['item.purge']);
		$this->assertSame(['@authenticated'], $matrix['item.read']);

	}//end testAnEntryAlreadyStoredIsNeverOverwritten()

	/**
	 * The shipped seed gives an instance that predates `flow.read` the right.
	 *
	 * The stored matrix is exactly what the first seeding wrote: the four flow
	 * rights and `object.correct`. After the repair a non-admin flow author may
	 * read a flow's versions, as the flow-engine spec promises.
	 *
	 * @return void
	 */
	public function testTheShippedSeedGrantsFlowReadToAnInstanceThatPredatesIt(): void {
		$actionAuth = $this->actionAuth();
		$actionAuth->setMatrix(
			[
				'flow.create'    => ['@authenticated'],
				'flow.update'    => ['@authenticated'],
				'flow.delete'    => ['@authenticated'],
				'flow.run'       => ['@authenticated'],
				'object.correct' => ['admin'],
			]
		);

		$this->repair($actionAuth, dirname(__DIR__, 4))->run($this->createMock(IOutput::class));

		$this->assertTrue(
			$actionAuth->can(user: $this->user(), action: 'flow.read'),
			'a non-admin flow author must be able to read a flow\'s versions after the upgrade'
		);
		$this->assertSame(['admin'], $actionAuth->getMatrix()['object.correct']);

	}//end testTheShippedSeedGrantsFlowReadToAnInstanceThatPredatesIt()

	/**
	 * An instance whose administrator customised the matrix gains
	 * `webhook.own`, granted to administrators only, and keeps every entry it
	 * had (webhooks-for-owners, task 1.2).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function testAnExistingCustomisedMatrixGainsWebhookOwnForAdministratorsOnly(): void {
		$customised = [
			'flow.create'    => ['planners'],
			'flow.update'    => ['planners'],
			'flow.delete'    => ['admin'],
			'flow.run'       => ['@authenticated'],
			'flow.read'      => ['@authenticated'],
			'object.correct' => ['admin', 'beheer'],
		];
		$actionAuth = $this->actionAuth();
		$actionAuth->setMatrix($customised);

		$this->repair($actionAuth, dirname(__DIR__, 4))->run($this->createMock(IOutput::class));

		$this->assertSame(
			$customised + [
				'webhook.own'                 => ['admin'],
				'flow.node.send-email'        => ['admin'],
				'flow.node.send-notification' => ['admin'],
				'flow.node.send-talk-message' => ['admin'],
				'flow.node.object-delete'     => ['admin'],
				'flow.code'                   => ['admin'],
			],
			$actionAuth->getMatrix()
		);
		$this->assertFalse(
			$actionAuth->can(user: $this->user(), action: 'webhook.own'),
			'nobody but an administrator may own a webhook until an administrator grants it'
		);

	}//end testAnExistingCustomisedMatrixGainsWebhookOwnForAdministratorsOnly()

	/**
	 * The repair step names the app whose matrix it initialises.
	 *
	 * @return void
	 */
	public function testTheStepIsNamedAfterItsApp(): void {
		$this->assertSame(
			'Initialize openregister action-authorization matrix (ADR-023)',
			$this->repair(actionAuth: $this->actionAuth(), appPath: '/nonexistent')->getName()
		);
	}//end testTheStepIsNamedAfterItsApp()
}//end class
