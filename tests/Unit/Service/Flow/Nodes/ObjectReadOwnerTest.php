<?php

/**
 * Unit tests for ObjectReadOwner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The acting identity is an enabled account, or the read is refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
final class ObjectReadOwnerTest extends TestCase {

	private function owner(?IUser $user): ObjectReadOwner {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('anna')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args=[]): string => vsprintf($text, $args));

		return new ObjectReadOwner(users: $users, presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)));
	}//end owner()

	private function user(bool $enabled): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}//end user()

	public function testTheRunAsUserIsReturned(): void {
		$user = $this->user(enabled: true);

		$this->assertSame($user, $this->owner($user)->resolve(context: [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => ' anna ']));
	}//end testTheRunAsUserIsReturned()

	public function testARunWithoutRunAsIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no acting identity');
		$this->owner(null)->resolve(context: []);
	}//end testARunWithoutRunAsIsRefused()

	public function testAnUnknownAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is not a user account');
		$this->owner(null)->resolve(context: [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'anna']);
	}//end testAnUnknownAccountIsRefused()

	public function testADisabledAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is a disabled account');
		$this->owner($this->user(enabled: false))->resolve(context: [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'anna']);
	}//end testADisabledAccountIsRefused()
}//end class
