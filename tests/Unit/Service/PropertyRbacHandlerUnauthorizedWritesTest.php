<?php

/**
 * PropertyRbacHandler::unauthorizedWrites(), the Core port's form of the write check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The port method answers exactly what getUnauthorizedProperties() answers for the same write.
 */
class PropertyRbacHandlerUnauthorizedWritesTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * A handler for a user in the given groups.
	 *
	 * @param array<int, string> $groups The user's groups.
	 *
	 * @return PropertyRbacHandler
	 */
	private function handlerFor(array $groups): PropertyRbacHandler {
		$session = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session->method('getUser')->willReturn($user);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller($session, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($session, $groupManager)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A schema with a field hidden in one state and an update rule on another.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('zaak');
		$schema->setProperties([
			'status' => ['type' => 'string', 'enum' => ['intake', 'closed']],
			'internalNote' => ['type' => 'string'],
			'decision' => ['type' => 'string', 'authorization' => ['update' => ['handlers']]],
		]);
		$schema->setConfiguration([
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'initial' => 'intake',
				'states' => [
					'intake' => ['fields' => ['hidden' => [['fields' => ['internalNote'], 'groups' => ['frontdesk']]]]],
				],
			],
		]);

		return $schema;
	}

	/**
	 * Writes to check: groups, stored object, create flag, incoming data.
	 *
	 * @return array<string, array{0: array<int, string>, 1: array<string, mixed>, 2: bool, 3: array<string, mixed>}>
	 */
	public static function writes(): array {
		return [
			'hidden field changed'    => [['frontdesk'], ['status' => 'intake', 'internalNote' => 'oud'], false, ['status' => 'intake', 'internalNote' => 'nieuw']],
			'hidden field unchanged'  => [['frontdesk'], ['status' => 'intake', 'internalNote' => 'oud'], false, ['status' => 'intake', 'internalNote' => 'oud']],
			'rule refuses an update'  => [['frontdesk'], ['status' => 'closed', 'decision' => 'a'], false, ['status' => 'closed', 'decision' => 'b']],
			'rule allows its group'   => [['handlers'], ['status' => 'closed', 'decision' => 'a'], false, ['status' => 'closed', 'decision' => 'b']],
			'create'                  => [['frontdesk'], [], true, ['status' => 'closed', 'decision' => 'b']],
			'administrator'           => [['admin'], ['status' => 'closed', 'decision' => 'a'], false, ['status' => 'closed', 'decision' => 'b']],
		];
	}

	/**
	 * The port's answer equals the handler's own answer for the same write.
	 *
	 * @param array<int, string>   $groups   The user's groups.
	 * @param array<string, mixed> $stored   The stored object.
	 * @param bool                 $isCreate Whether the write creates the object.
	 * @param array<string, mixed> $incoming The incoming data.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testThePortAnswersAsTheHandler(array $groups, array $stored, bool $isCreate, array $incoming): void {
		$handler = $this->handlerFor($groups);

		$expected = $handler->getUnauthorizedProperties(
			write: new PropertyWriteCheck(schema: $this->schema(), request: new PropertyAccessRequest(object: $stored, isCreate: $isCreate), incoming: $incoming)
		);
		$actual = $handler->unauthorizedWrites($this->schema(), new PropertyWrite(stored: $stored, isCreate: $isCreate, incoming: $incoming));

		$this->assertSame($expected, $actual);
	}

	/**
	 * A hidden field changed by its group is refused through the port.
	 *
	 * @return void
	 */
	public function testAHiddenFieldIsRefusedThroughThePort(): void {
		$port = $this->handlerFor(['frontdesk']);
		$this->assertInstanceOf(PropertyAccessInterface::class, $port);

		$refused = $port->unauthorizedWrites(
			$this->schema(),
			new PropertyWrite(stored: ['status' => 'intake', 'internalNote' => 'oud'], isCreate: false, incoming: ['status' => 'intake', 'internalNote' => 'nieuw'])
		);

		$this->assertSame(['internalNote'], $refused);
	}

	/**
	 * The value keeps what it is given.
	 *
	 * @return void
	 */
	public function testTheValueKeepsItsFields(): void {
		$write = new PropertyWrite(stored: ['a' => 1], isCreate: true, incoming: ['b' => 2]);

		$this->assertSame(['a' => 1], $write->stored);
		$this->assertTrue($write->isCreate);
		$this->assertSame(['b' => 2], $write->incoming);
	}
}//end class
