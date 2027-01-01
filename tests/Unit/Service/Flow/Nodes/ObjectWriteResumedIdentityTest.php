<?php

/**
 * A resumed run re-resolves its acting identity before it writes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Scenario: a resumed unit of work re-resolves its identity.
 */
class ObjectWriteResumedIdentityTest extends TestCase {

	/**
	 * Whether the acting account is enabled at this moment.
	 *
	 * @var boolean
	 */
	private bool $enabled = true;

	/**
	 * How many writes reached the object service.
	 *
	 * @var integer
	 */
	private int $saves = 0;

	/**
	 * The rbac flag of each write.
	 *
	 * @var array<int, boolean>
	 */
	private array $rbac = [];

	/**
	 * The node under test, wired to an account whose state the test flips.
	 *
	 * @return ObjectWriteNode The node.
	 */
	private function node(): ObjectWriteNode {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('reg');
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('sch');

		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->saves++;
				$this->rbac[] = $_rbac;
				$entity = new ObjectEntity();
				$entity->setUuid('uuid-' . $this->saves);
				$entity->setObject(is_array($object) ? $object : []);

				return $entity;
			}
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($schema);
		$schemas->method('find')->willReturn($schema);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);

				return $user;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => ($parameters === []) ? $text : vsprintf($text, $parameters));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/img');

		return new ObjectWriteNode(
			new ObjectWriteStores($objects, $registers, $schemas),
			new ObjectWritePlatform($users, $appConfig),
			new FlowNodePresentation($l10n, $urls)
		);
	}

	/**
	 * A call to the node as the stored acting identity.
	 *
	 * @return FlowNodeCall The call.
	 */
	private function call(): FlowNodeCall {
		return new FlowNodeCall(
			items: [FlowItems::item(json: ['id' => 'a'])],
			config: ['register' => 'reg', 'schema' => 'sch', 'operation' => ObjectWriteNode::OP_CREATE, 'fields' => ['title' => 'literal']],
			context: ['runAs' => 'alice']
		);
	}

	/**
	 * The identity is read again at resumption: enabled before, disabled after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md#scenario-a-resumed-unit-of-work-re-resolves-its-identity
	 */
	public function testAnIdentityDisabledWhileSuspendedIsRefusedOnResume(): void {
		$node = $this->node();

		$node->execute($this->call());
		self::assertSame(1, $this->saves, 'the first leg writes while the identity is live');

		$this->enabled = false;

		try {
			$node->execute($this->call());
			self::fail('a resumed run whose identity is now disabled must be refused');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('alice', $e->getMessage());
		}

		self::assertSame(1, $this->saves, 'nothing is written after resumption');
	}

	/**
	 * Every write runs with the rights of the identity at that moment, never a bypass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md#scenario-a-resumed-unit-of-work-re-resolves-its-identity
	 */
	public function testEveryWriteAppliesTheCurrentRights(): void {
		$node = $this->node();

		$node->execute($this->call());
		$node->execute($this->call());

		self::assertSame([true, true], $this->rbac);
	}
}//end class
