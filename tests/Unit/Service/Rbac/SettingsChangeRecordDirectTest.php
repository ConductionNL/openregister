<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * SettingsChangeAuditor::recordChange (one audit row per changed key, by
 * key, the acting user named, secrets masked; nothing written when nothing
 * changed; a failing trail counts nothing) and LifecycleRuleCaller
 * ::describe (the caller's uid and groups, empty without a user).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCaller;
use OCA\OpenRegister\Service\Rbac\SettingsChange;
use OCA\OpenRegister\Service\Rbac\SettingsChangeAuditor;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class SettingsChangeRecordDirectTest extends TestCase
{
    /** @var list<AuditEntry> Rows the trail received. */
    private array $rows = [];

    /** @var int How often the trail was written to. */
    private int $writes = 0;

    private function session(?string $uid): IUserSession
    {
        $session = $this->createMock(IUserSession::class);
        if ($uid !== null) {
            $user = $this->createMock(IUser::class);
            $user->method('getUID')->willReturn($uid);
            $user->method('getDisplayName')->willReturn('Anna Beheer');
            $session->method('getUser')->willReturn($user);
        }
        return $session;
    }

    private function auditor(?string $uid, bool $failing = false): SettingsChangeAuditor
    {
        $trail = $this->createMock(AuditEntryWriterInterface::class);
        $trail->method('writeAuditEntries')->willReturnCallback(
            function (array $entries) use ($failing): void {
                $this->writes++;
                if ($failing === true) {
                    throw new RuntimeException('trail down');
                }
                $this->rows = array_merge($this->rows, $entries);
            }
        );
        return new SettingsChangeAuditor($trail, $this->session($uid), new NullLogger());
    }

    public function testOneRowPerChangedKeyWithSecretsMasked(): void
    {
        $change = new SettingsChange(
            ['zeta' => 1, 'apiKey' => 'oud', 'gelijk' => '5', 'weg' => true],
            ['zeta' => 2, 'apiKey' => 'nieuw', 'gelijk' => 5, 'nieuw' => ['a']],
            ['apiKey']
        );

        $this->assertSame(4, $this->auditor('anna')->recordChange('openregister', $change));
        $this->assertSame(
            [
                ['app' => 'openregister', 'key' => 'apiKey', 'old' => '********', 'new' => '********', 'secret' => true],
                ['app' => 'openregister', 'key' => 'nieuw', 'old' => null, 'new' => ['a'], 'secret' => false],
                ['app' => 'openregister', 'key' => 'weg', 'old' => true, 'new' => null, 'secret' => false],
                ['app' => 'openregister', 'key' => 'zeta', 'old' => 1, 'new' => 2, 'secret' => false],
            ],
            array_map(static fn (AuditEntry $row): array => $row->change->changed, $this->rows)
        );
        $this->assertSame([SettingsChangeAuditor::ACTION_UPDATED], array_values(array_unique(array_map(static fn ($r) => $r->change->action, $this->rows))));
        $this->assertSame(['anna', 'Anna Beheer'], [$this->rows[0]->actor->user, $this->rows[0]->actor->userName]);
    }

    public function testNothingChangedWritesNothingAndTheSystemActsWithoutAUser(): void
    {
        $this->assertSame(0, $this->auditor(null)->recordChange('openregister', new SettingsChange(['a' => 1], ['a' => '1'])));
        $this->assertSame([], $this->rows);
        $this->assertSame(0, $this->writes, 'the trail is not asked to write nothing');

        $this->assertSame(1, $this->auditor(null)->recordChange('openregister', new SettingsChange([], ['a' => 1])));
        $this->assertSame(['system', 'System'], [$this->rows[0]->actor->user, $this->rows[0]->actor->userName]);
    }

    public function testAFailingTrailCountsNothing(): void
    {
        $this->assertSame(0, $this->auditor('anna', true)->recordChange('openregister', new SettingsChange([], ['a' => 1])));
    }

    public function testLifecycleRuleCallerDescribesTheCaller(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroupIds')->willReturn(['redactie']);

        $this->assertSame(['uid' => 'anna', 'groups' => ['redactie']], (new LifecycleRuleCaller($this->session('anna'), $groups))->describe());
        $this->assertSame(['uid' => '', 'groups' => []], (new LifecycleRuleCaller($this->session(null), $groups))->describe());
    }
}
