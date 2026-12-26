<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of FederatedShareMapper::insert and
 * MagicRbacHandler::getCurrentUserGroups, which no test called: an inserted
 * share gets a v4 uuid unless it carries one, both timestamps and, without a
 * signed-in user, the configured default organisation; the caller's groups are
 * empty without a session user and otherwise the group manager's ids.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class SharesAndGroupsDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function shareMapper(): FederatedShareMapper
    {
        $this->queryLog = [];
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(
            function (): IQueryBuilder {
                $qb = $this->recordingBuilder();
                $qb->method('getLastInsertId')->willReturn(31);
                return $qb;
            }
        );
        $organisations = $this->createStub(OrganisationMapperInterface::class);
        $organisations->method('getDefaultOrganisationFromConfig')->willReturn('org-default');
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn(null);

        return new FederatedShareMapper(
            $db,
            new MapperTenancy($db, $organisations, $session, $this->createStub(IGroupManager::class)),
            $this->createStub(IAppConfig::class)
        );
    }

    public function testInsertStampsUuidTimesAndDefaultOrganisation(): void
    {
        $share = $this->shareMapper()->insert(new FederatedShare());

        $this->assertSame(31, $share->getId());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $share->getUuid());
        $this->assertInstanceOf(DateTime::class, $share->getCreated());
        $this->assertInstanceOf(DateTime::class, $share->getUpdated());
        $this->assertSame('org-default', $share->getOrganisation());
        $this->assertContains('#1 insert(openregister_federated_shares)', $this->queryLog);
    }

    public function testInsertKeepsAGivenUuid(): void
    {
        $share = new FederatedShare();
        $share->setUuid('given-uuid');

        $this->assertSame('given-uuid', $this->shareMapper()->insert($share)->getUuid());
    }

    private function rbac(?IUser $user, IGroupManager $groups): MagicRbacHandler
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $config = $this->createStub(IAppConfig::class);

        return new MagicRbacHandler(
            identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $this->createStub(IUserManager::class)),
            settings: new MagicRbacSettings(appConfig: $config, denyEnforcementMode: new DenyEnforcementMode($config, new NullLogger())),
            support: new MagicRbacSupport(
                conditionMatcher: $this->createStub(ConditionMatcher::class),
                container: $this->createStub(ContainerInterface::class),
                logger: new NullLogger()
            )
        );
    }

    public function testCurrentUserGroups(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $user   = $this->createStub(IUser::class);
        $groups->expects($this->once())->method('getUserGroupIds')->with($user)->willReturn(['admin', 'zaken']);

        $this->assertSame([], $this->rbac(null, $groups)->getCurrentUserGroups());
        $this->assertSame(['admin', 'zaken'], $this->rbac($user, $groups)->getCurrentUserGroups());
    }
}
