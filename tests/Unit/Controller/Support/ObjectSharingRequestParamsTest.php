<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a sharing request asks for: the permission bitmask (read unless asked
 * otherwise), the principal, and a link's password and expiry.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ObjectSharingRequestParams;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantTerms;
use OCA\OpenRegister\Service\Rbac\LinkInvitation;
use OCA\OpenRegister\Service\Rbac\LinkProtection;
use OCP\IRequest;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectSharingRequestParams::class)]
#[UsesClass(GrantRequest::class)]
#[UsesClass(GrantTerms::class)]
#[UsesClass(LinkInvitation::class)]
#[UsesClass(LinkProtection::class)]
final class ObjectSharingRequestParamsTest extends TestCase {

	/**
	 * Params over a request that answers `$values` and null for the rest.
	 *
	 * @param array<string, mixed> $values The request parameters.
	 *
	 * @return ObjectSharingRequestParams
	 */
	private function params(array $values): ObjectSharingRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default=null): mixed => ($values[$name] ?? $default));

		return new ObjectSharingRequestParams($request);
	}

	/**
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function permissionValues(): array {
		return [
			'absent'            => [null, 1],
			'a number'          => [15, 15],
			'a numeric string'  => ['31', 31],
			'zero'              => [0, 0],
			'text'              => ['all', 1],
			'an empty string'   => ['', 1],
			'a list'            => [[1, 2], 1],
		];
	}

	#[DataProvider('permissionValues')]
	public function testPermissionsDefaultToReadUnlessANumberIsSent(mixed $sent, int $expected): void {
		$values = [];
		if ($sent !== null) {
			$values['permissions'] = $sent;
		}

		$this->assertSame($expected, $this->params($values)->permissions());
	}

	public function testAGrantIsForAUserUnlessATypeIsSent(): void {
		$grant = $this->params(['shareWith' => 'alice'])->grant(permissions: 3);

		$this->assertSame('user', $grant->type);
		$this->assertSame('alice', $grant->shareWith);
		$this->assertSame(3, $grant->terms->permissions);
	}

	public function testAGrantCarriesTheSentTypeAndPrincipal(): void {
		$grant = $this->params(['type' => 'group', 'shareWith' => 'staff'])->grant(permissions: 1);

		$this->assertSame('group', $grant->type);
		$this->assertSame('staff', $grant->shareWith);
		$this->assertSame(1, $grant->terms->permissions);
	}

	public function testAGrantWithoutAPrincipalNamesNoOne(): void {
		$this->assertSame('', $this->params([])->grant(permissions: 1)->shareWith);
	}

	public function testALinkInvitationHasNoRecipientAndReadsPasswordAndExpiry(): void {
		$invitation = $this->params(['permissions' => '1', 'password' => 's3cret', 'expiration' => '2031-01-01'])->invitation(recipient: null);

		$this->assertNull($invitation->recipient);
		$this->assertSame(1, $invitation->permissions);
		$this->assertSame('s3cret', $invitation->protection->password);
		$this->assertSame('2031-01-01', $invitation->protection->expiration);
		$this->assertSame(IShare::TYPE_LINK, $invitation->shareType());
	}

	public function testAnInvitationToAnAddressIsAnEmailShareWithTheRequestedPermissions(): void {
		$invitation = $this->params(['permissions' => 17])->invitation(recipient: 'bob@example.org');

		$this->assertSame('bob@example.org', $invitation->recipient);
		$this->assertSame(17, $invitation->permissions);
		$this->assertSame(IShare::TYPE_EMAIL, $invitation->shareType());
	}

	public function testABlankOrNonTextPasswordAndExpiryAreNoProtection(): void {
		$blank = $this->params(['password' => '   ', 'expiration' => ''])->invitation(recipient: null);
		$typed = $this->params(['password' => 12345, 'expiration' => ['2031-01-01']])->invitation(recipient: null);

		$this->assertNull($blank->protection->password);
		$this->assertNull($blank->protection->expiration);
		$this->assertNull($typed->protection->password);
		$this->assertNull($typed->protection->expiration);
	}

	public function testAnInvitationWithoutPermissionsIsReadOnly(): void {
		$this->assertSame(1, $this->params([])->invitation(recipient: null)->permissions);
	}
}
