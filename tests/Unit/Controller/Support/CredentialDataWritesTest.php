<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a credential's data is written back: the share list is stored with the
 * principals derived from it, saved into the credential-broker register under
 * the credential's own uuid, and a failed save is a 500 that names no detail.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialDataWrites;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CredentialDataWritesTest extends TestCase
{
    /** @var ObjectOperationsInterface&MockObject */
    private ObjectOperationsInterface $objects;

    /** @var SharePrincipalsInterface&MockObject */
    private SharePrincipalsInterface $deriver;

    /** @var CredentialDataWrites The writer under test. */
    private CredentialDataWrites $writes;

    protected function setUp(): void
    {
        $this->objects = $this->createMock(ObjectOperationsInterface::class);
        $this->deriver = $this->createMock(SharePrincipalsInterface::class);
        $services      = new CredentialControllerServices(
            session: new ControllerSession(
                userSession: $this->createMock(IUserSession::class),
                groupManager: $this->createMock(IGroupManager::class),
                logger: $this->createMock(LoggerInterface::class)
            ),
            vault: new CredentialVault(
                objectService: $this->objects,
                credentialStore: $this->createMock(CredentialStore::class),
                catalogue: $this->createMock(ProviderCatalogueInterface::class),
                broker: $this->createMock(CredentialBrokerService::class)
            ),
            tokens: new CredentialTokens(
                tokenService: $this->createMock(CredentialAppTokenServiceInterface::class),
                organisationService: $this->createMock(TenancyInterface::class),
                shareDeriver: $this->deriver
            ),
            platform: new CredentialPlatform()
        );
        $this->writes = new CredentialDataWrites(services: $services, request: $this->createMock(IRequest::class));
    }

    private function credential(array $data): ObjectEntity
    {
        $entity = new ObjectEntity();
        $entity->setUuid('cred-1');
        $entity->setObject($data);

        return $entity;
    }

    public function testSaveSharesStoresTheDerivedPrincipalsAndAnswersWithThem(): void
    {
        $this->deriver->expects(self::once())->method('apply')->willReturnCallback(
            static fn (array $object): array => $object + ['sharedUsers' => ['bob'], 'sharedGroups' => ['finance']]
        );
        $saved = null;
        $this->objects->expects(self::once())->method('saveObject')->willReturnCallback(
            function (array $object, $options) use (&$saved): ObjectEntity {
                $saved = ['object' => $object, 'options' => $options];
                return $this->credential($object);
            }
        );

        $response = $this->writes->saveShares($this->credential(['name' => 'GitHub', 'sharedWith' => ['old']]), ['user:bob', 'group:finance']);

        self::assertSame(Http::STATUS_OK, $response->getStatus());
        self::assertSame(
            ['sharedWith' => ['user:bob', 'group:finance'], 'sharedUsers' => ['bob'], 'sharedGroups' => ['finance']],
            $response->getData()
        );
        self::assertSame('GitHub', $saved['object']['name'], 'the rest of the credential is kept');
        self::assertSame(['user:bob', 'group:finance'], $saved['object']['sharedWith'], 'the new share list replaces the old one');
        self::assertSame('cred-1', $saved['options']->uuid);
    }

    public function testAFailedSaveIsA500WithoutDetail(): void
    {
        $this->deriver->method('apply')->willReturnArgument(0);
        $this->objects->method('saveObject')->willThrowException(new RuntimeException('database password in here'));

        $response = $this->writes->saveShares($this->credential(['name' => 'GitHub']), ['user:bob']);

        self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
        self::assertSame(['message' => 'Unable to update shares'], $response->getData());
    }

    public function testASavedCredentialWithoutPrincipalsAnswersEmptyLists(): void
    {
        $this->deriver->method('apply')->willReturnArgument(0);
        $this->objects->method('saveObject')->willReturn($this->credential(['name' => 'GitHub']));

        $response = $this->writes->saveShares($this->credential(['name' => 'GitHub']), ['user:bob']);

        self::assertSame(
            ['sharedWith' => [], 'sharedUsers' => [], 'sharedGroups' => []],
            $response->getData(),
            'the answer reads what was saved, not what was asked'
        );
    }

    public function testSaveCredentialDataWritesIntoTheBrokerRegisterUnderTheUuid(): void
    {
        $result = $this->credential(['name' => 'x']);
        $this->objects->expects(self::once())->method('saveObject')->with(
            ['name' => 'x'],
            self::callback(
                static fn ($options): bool => $options->uuid === 'cred-9'
                    && $options->target->register === CredentialBrokerService::REGISTER
                    && $options->target->schema === CredentialBrokerService::SCHEMA
            )
        )->willReturn($result);

        self::assertSame($result, $this->writes->saveCredentialData(['name' => 'x'], 'cred-9'));
    }
}
