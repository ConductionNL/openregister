<?php

/**
 * ObjectSharingRequestParams reads a share request's parameters into grant and invitation values.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectSharingRequestParams;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Missing or odd request parameters fall back to the safe defaults.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
#[CoversClass(ObjectSharingRequestParams::class)]
class ObjectSharingRequestParamsTest extends TestCase
{
    /**
     * A request that answers each parameter name from the given map, and null otherwise.
     *
     * @param array<string, mixed> $params The request parameters.
     *
     * @return ObjectSharingRequestParams
     */
    private function paramsOf(array $params): ObjectSharingRequestParams
    {
        $request = $this->createMock(originalClassName: IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, $default=null): mixed => ($params[$name] ?? $default)
        );

        return new ObjectSharingRequestParams(request: $request);
    }//end paramsOf()

    /**
     * A numeric permissions value, also as a string, is used as an integer.
     *
     * @return void
     */
    public function testNumericPermissionsAreRead(): void
    {
        $this->assertSame(expected: 5, actual: $this->paramsOf(params: ['permissions' => '5'])->permissions());
        $this->assertSame(expected: 3, actual: $this->paramsOf(params: ['permissions' => 3])->permissions());
    }//end testNumericPermissionsAreRead()

    /**
     * Without a usable permissions value the share is read-only (1).
     *
     * @return void
     */
    public function testPermissionsDefaultToReadOnly(): void
    {
        $this->assertSame(expected: 1, actual: $this->paramsOf(params: [])->permissions());
        $this->assertSame(expected: 1, actual: $this->paramsOf(params: ['permissions' => 'all'])->permissions());
    }//end testPermissionsDefaultToReadOnly()

    /**
     * A grant carries the type, the recipient and the permissions it is given.
     *
     * @return void
     */
    public function testGrantCarriesTypeRecipientAndPermissions(): void
    {
        $grant = $this->paramsOf(params: ['type' => 'group', 'shareWith' => 'finance'])->grant(permissions: 3);

        $this->assertSame(expected: 'group', actual: $grant->type);
        $this->assertSame(expected: 'finance', actual: $grant->shareWith);
        $this->assertSame(expected: 3, actual: $grant->terms->permissions);
    }//end testGrantCarriesTypeRecipientAndPermissions()

    /**
     * Without a type the grant is for a user, and without a recipient it names nobody.
     *
     * @return void
     */
    public function testGrantDefaultsToAUserWithNoRecipient(): void
    {
        $grant = $this->paramsOf(params: [])->grant(permissions: 1);

        $this->assertSame(expected: 'user', actual: $grant->type);
        $this->assertSame(expected: '', actual: $grant->shareWith);
    }//end testGrantDefaultsToAUserWithNoRecipient()

    /**
     * An invitation takes the recipient, the permissions and the link protection from the request.
     *
     * @return void
     */
    public function testInvitationCarriesRecipientPermissionsAndProtection(): void
    {
        $invitation = $this->paramsOf(
            params: ['permissions' => '3', 'password' => 'secret', 'expiration' => '2027-01-31']
        )->invitation(recipient: 'a@example.nl');

        $this->assertSame(expected: 'a@example.nl', actual: $invitation->recipient);
        $this->assertSame(expected: 3, actual: $invitation->permissions);
        $this->assertSame(expected: 'secret', actual: $invitation->protection->password);
        $this->assertSame(expected: '2027-01-31', actual: $invitation->protection->expiration);
    }//end testInvitationCarriesRecipientPermissionsAndProtection()

    /**
     * A blank, whitespace-only or non-string password or expiry means none.
     *
     * @return void
     */
    public function testBlankOrOddProtectionValuesMeanNone(): void
    {
        $invitation = $this->paramsOf(params: ['password' => '   ', 'expiration' => 20270131])->invitation(recipient: null);

        $this->assertNull(actual: $invitation->recipient);
        $this->assertNull(actual: $invitation->protection->password);
        $this->assertNull(actual: $invitation->protection->expiration);
    }//end testBlankOrOddProtectionValuesMeanNone()
}//end class
