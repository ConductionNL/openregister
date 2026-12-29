<?php

/**
 * ObjectSharingRequestParams reads a sharing request's permissions, grantee and link protection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectSharingRequestParams;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantTerms;
use OCA\OpenRegister\Service\Rbac\LinkInvitation;
use OCA\OpenRegister\Service\Rbac\LinkProtection;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Permissions default to read, the grantee to a user, and blank link protection to none.
 */
#[CoversClass(ObjectSharingRequestParams::class)]
#[UsesClass(GrantRequest::class)]
#[UsesClass(GrantTerms::class)]
#[UsesClass(LinkInvitation::class)]
#[UsesClass(LinkProtection::class)]
final class ObjectSharingRequestParamsTest extends TestCase
{
    /**
     * The params of a request carrying the given parameters.
     *
     * @param array<string, mixed> $params The request parameters.
     *
     * @return ObjectSharingRequestParams
     */
    private function params(array $params): ObjectSharingRequestParams
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static function (string $key, mixed $default = null) use ($params): mixed {
                if (array_key_exists($key, $params) === true) {
                    return $params[$key];
                }

                return $default;
            }
        );

        return new ObjectSharingRequestParams(request: $request);
    }//end params()

    /**
     * A numeric permissions parameter is the permissions, also when sent as a string.
     *
     * @return void
     */
    public function testNumericPermissionsAreRead(): void
    {
        $this->assertSame(15, $this->params(params: ['permissions' => 15])->permissions());
        $this->assertSame(3, $this->params(params: ['permissions' => '3'])->permissions());
    }//end testNumericPermissionsAreRead()

    /**
     * Missing or non-numeric permissions are read only.
     *
     * @return void
     */
    public function testOtherPermissionsAreReadOnly(): void
    {
        $this->assertSame(1, $this->params(params: [])->permissions());
        $this->assertSame(1, $this->params(params: ['permissions' => 'all'])->permissions());
        $this->assertSame(1, $this->params(params: ['permissions' => ['15']])->permissions());
    }//end testOtherPermissionsAreReadOnly()

    /**
     * The grant carries the type, the grantee and the given permissions.
     *
     * @return void
     */
    public function testTheGrantCarriesTheRequestedGrantee(): void
    {
        $grant = $this->params(params: ['type' => 'group', 'shareWith' => 'editors'])->grant(permissions: 7);

        $this->assertSame('group', $grant->type);
        $this->assertSame('editors', $grant->shareWith);
        $this->assertSame(7, $grant->terms->permissions);
    }//end testTheGrantCarriesTheRequestedGrantee()

    /**
     * Without a type or a grantee the grant is to a user with no name.
     *
     * @return void
     */
    public function testTheGrantDefaultsToAnUnnamedUser(): void
    {
        $grant = $this->params(params: [])->grant(permissions: 1);

        $this->assertSame('user', $grant->type);
        $this->assertSame('', $grant->shareWith);
    }//end testTheGrantDefaultsToAnUnnamedUser()

    /**
     * The invitation carries the recipient, the permissions and the given password and expiration.
     *
     * @return void
     */
    public function testTheInvitationCarriesItsProtection(): void
    {
        $invitation = $this->params(
            params: ['permissions' => '5', 'password' => 's3cret', 'expiration' => '2027-01-31']
        )->invitation(recipient: 'guest@example.org');

        $this->assertSame('guest@example.org', $invitation->recipient);
        $this->assertSame(5, $invitation->permissions);
        $this->assertSame('s3cret', $invitation->protection->password);
        $this->assertSame('2027-01-31', $invitation->protection->expiration);
    }//end testTheInvitationCarriesItsProtection()

    /**
     * A blank, missing or non-string password or expiration is no protection.
     *
     * @return void
     */
    public function testBlankProtectionIsNone(): void
    {
        $invitation = $this->params(params: ['password' => '   ', 'expiration' => 20270131])->invitation(recipient: null);

        $this->assertNull($invitation->recipient);
        $this->assertSame(1, $invitation->permissions);
        $this->assertNull($invitation->protection->password);
        $this->assertNull($invitation->protection->expiration);
        $this->assertNull($this->params(params: [])->invitation(recipient: null)->protection->password);
    }//end testBlankProtectionIsNone()
}//end class
