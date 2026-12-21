<?php

/**
 * An action a register declares is listed on the objects of every schema in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionCatalogue;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinitions;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationEntries;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevator;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionGate;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionInputs;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionList;
use OCA\OpenRegister\Tests\Unit\Service\Object\PermissionAskArgs;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Lists the actions on objects of two schemas that declare none, in a register that declares `publish`.
 */
class ObjectActionListInheritedTest extends TestCase {

	/**
	 * Per schema slug, whether the caller holds `publish` there.
	 *
	 * @var array<string, bool>
	 */
	private array $publishRight = [];

	/**
	 * The list, over a register mapper that knows register 5 only.
	 *
	 * @return ObjectActionList
	 */
	private function list(): ObjectActionList {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(
			function ($id): Register {
				if ((string)$id === '5') {
					return $this->register();
				}

				throw new DoesNotExistException('gone');
			}
		);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			fn ($schema, string $action): bool => $action !== 'publish' || ($this->publishRight[$schema->getSlug()] ?? false)
		));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('getLanguageCode')->willReturn('en');
		$transitions = $this->createMock(TransitionEngine::class);
		$transitions->method('availableActions')->willReturn([]);

		return new ObjectActionList(
			new ObjectActionCatalogue(new ObjectActionDefinitions($registers), new ObjectActionInputs(new OasRequestValidator())),
			new ObjectActionGate($permissions, $session, $l10n, new ObjectActionElevator($this->createMock(ObjectActionElevationEntries::class), $session)),
			$transitions,
			$l10n
		);
	}//end list()

	/**
	 * A register declaring a one-step `publish`.
	 *
	 * @return Register
	 */
	private function register(): Register {
		$register = new Register();
		$register->setConfiguration(
			[
				'x-openregister-action' => [
					'publish' => [
						'name' => 'Publish',
						'description' => 'Make it public.',
						'steps' => [['id' => 'one', 'type' => 'openregister.set-fields', 'config' => ['set' => ['public' => true]]]],
					],
				],
			]
		);
		return $register;
	}//end register()

	/**
	 * A schema that declares no actions.
	 *
	 * @param string $slug The slug.
	 *
	 * @return Schema
	 */
	private function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setConfiguration([]);
		return $schema;
	}//end schema()

	/**
	 * An object in register 5.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('5');
		$object->setOwner('bob');
		$object->setObject(['status' => 'draft']);
		return $object;
	}//end object()

	/**
	 * The keys of the listed actions.
	 *
	 * @param list<array<string, mixed>> $entries The list.
	 *
	 * @return list<string>
	 */
	private function keys(array $entries): array {
		return array_values(array_column($entries, 'key'));
	}//end keys()

	/**
	 * Both schemas declare nothing; a caller each schema authorises for
	 * `publish` sees the register's `publish` on an object of either.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#scenario-a-register-wide-publish-reaches-every-schema
	 *
	 * @return void
	 */
	public function testARegisterWidePublishIsListedOnBothSchemas(): void {
		$this->publishRight = ['besluit' => true, 'zaak' => true];
		$list = $this->list();

		$this->assertContains('publish', $this->keys($list->forObject($this->object('b-1'), $this->schema('besluit'))));
		$this->assertContains('publish', $this->keys($list->forObject($this->object('z-1'), $this->schema('zaak'))));
	}//end testARegisterWidePublishIsListedOnBothSchemas()

	/**
	 * The inherited action is listed only under the schema's own rules: where
	 * the schema does not authorise the caller for `publish`, it is absent.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#scenario-a-register-wide-publish-reaches-every-schema
	 *
	 * @return void
	 */
	public function testTheInheritedPublishFollowsEachSchemasOwnRule(): void {
		$this->publishRight = ['besluit' => true, 'zaak' => false];
		$list = $this->list();

		$this->assertContains('publish', $this->keys($list->forObject($this->object('b-1'), $this->schema('besluit'))));
		$this->assertNotContains('publish', $this->keys($list->forObject($this->object('z-1'), $this->schema('zaak'))));
	}//end testTheInheritedPublishFollowsEachSchemasOwnRule()
}//end class
