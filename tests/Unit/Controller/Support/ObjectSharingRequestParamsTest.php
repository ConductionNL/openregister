<?php

/**
 * The sharing request parameters: read-only by default, user principal by default, blank protection ignored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectSharingRequestParams;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ObjectSharingRequestParamsTest extends TestCase {

	/**
	 * Request parameters over the given values.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ObjectSharingRequestParams
	 */
	private function params(array $params): ObjectSharingRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => $params[$name] ?? $default);

		return new ObjectSharingRequestParams($request);
	}

	/**
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function permissionValues(): array {
		return [
			'absent defaults to read'      => [null, 1],
			'numeric string is cast'       => ['15', 15],
			'integer is kept'              => [7, 7],
			'non-numeric defaults to read' => ['write', 1],
			'array defaults to read'       => [['15'], 1],
		];
	}

	#[DataProvider('permissionValues')]
	public function testPermissionsDefaultToRead(mixed $requested, int $expected): void {
		$this->assertSame($expected, $this->params(['permissions' => $requested])->permissions());
	}

	public function testGrantDefaultsToAUserWithNobodyToShareWith(): void {
		$grant = $this->params([])->grant(1);

		$this->assertSame('user', $grant->type);
		$this->assertSame('', $grant->shareWith);
		$this->assertSame(1, $grant->terms->permissions);
	}

	public function testGrantTakesThePrincipalFromTheRequestAndThePermissionsFromTheCaller(): void {
		$grant = $this->params(['type' => 'group', 'shareWith' => 'staff', 'permissions' => '31'])->grant(3);

		$this->assertSame('group', $grant->type);
		$this->assertSame('staff', $grant->shareWith);
		$this->assertSame(3, $grant->terms->permissions);
	}

	public function testInvitationCarriesRecipientPermissionsPasswordAndExpiry(): void {
		$invitation = $this->params(['permissions' => '3', 'password' => 's3cret', 'expiration' => '2027-01-31'])->invitation('jan@example.test');

		$this->assertSame('jan@example.test', $invitation->recipient);
		$this->assertSame(3, $invitation->permissions);
		$this->assertSame('s3cret', $invitation->protection->password);
		$this->assertSame('2027-01-31', $invitation->protection->expiration);
	}

	public function testALinkWithBlankOrNonStringProtectionHasNone(): void {
		$invitation = $this->params(['password' => '   ', 'expiration' => 20270131])->invitation(null);

		$this->assertNull($invitation->recipient);
		$this->assertSame(1, $invitation->permissions);
		$this->assertNull($invitation->protection->password);
		$this->assertNull($invitation->protection->expiration);
	}
}
