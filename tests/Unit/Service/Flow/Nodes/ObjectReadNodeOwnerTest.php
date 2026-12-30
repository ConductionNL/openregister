<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Characterises the acting-identity refusals of an object read: no runAs, a
 * runAs that is no account, and a disabled account each refuse with their own
 * message, before any register is resolved; a padded uid is looked up trimmed.
 */
class ObjectReadNodeOwnerTest extends TestCase {

	/**
	 * The uids the user manager was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $lookedUp = [];

	/**
	 * A node whose user manager knows `alice` (enabled) and `bob` (disabled).
	 *
	 * @return ObjectReadNode
	 */
	private function node(): ObjectReadNode {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				$this->lookedUp[] = $uid;
				if ($uid !== 'alice' && $uid !== 'bob') {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('isEnabled')->willReturn($uid === 'alice');
				return $user;
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');

		return new ObjectReadNode(
			sources: new ObjectNodeSources(
				objects: $this->createMock(ObjectOperationsInterface::class),
				registers: $registers,
				schemas: $this->createMock(SchemaMapperInterface::class)
			),
			owner: new ObjectReadOwner(users: $users, presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class))),
			presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class))
		);
	}//end node()

	/**
	 * @return array<string, array{0: array, 1: string, 2: array<int, string>}>
	 */
	public static function refusals(): array {
		return [
			'no runAs' => [[], 'This flow run has no acting identity (runAs); an object read must be attributable.', []],
			'blank runAs' => [['runAs' => '  '], 'This flow run has no acting identity (runAs); an object read must be attributable.', []],
			'not a string' => [['runAs' => 7], 'This flow run has no acting identity (runAs); an object read must be attributable.', []],
			'no account' => [
				['runAs' => ' carol '],
				'This flow run\'s acting identity "carol" (runAs) is not a user account; an object read must be attributable.',
				['carol'],
			],
			'disabled' => [
				['runAs' => 'bob'],
				'This flow run\'s acting identity "bob" (runAs) is a disabled account; an object read is refused rather than performed on their behalf.',
				['bob'],
			],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testAnUnattributableRunIsRefused(array $context, string $message, array $lookedUp): void {
		try {
			$this->node()->execute(
				new FlowNodeCall(items: [FlowItems::item(json: [])], config: ['register' => 'r', 'schema' => 's'], context: $context)
			);
			self::fail('The read must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame($message, $e->getMessage());
		}

		self::assertSame($lookedUp, $this->lookedUp);
	}//end testAnUnattributableRunIsRefused()
}//end class
