<?php

/**
 * Unit tests for the flow run's acting account.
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

use OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * FlowRunActor resolves who a run acts as, and refuses nobody or a disabled account.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
#[CoversClass(FlowRunActor::class)]
final class FlowRunActorTest extends TestCase
{

    /**
     * The accounts the directory knows, by id.
     *
     * @var array<string, IUser>
     */
    private array $accounts = [];

    /**
     * The ids the directory was asked for, in order.
     *
     * @var array<int, string>
     */
    private array $asked = [];

    /**
     * The translator: fills the parameters in, so the refusal text can be read.
     *
     * @var IL10N
     */
    private IL10N $l10n;

    /**
     * Prepare a translator that substitutes its parameters.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->l10n = $this->createMock(originalClassName: IL10N::class);
        $this->l10n->method('t')->willReturnCallback(
            static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters)
        );

    }//end setUp()

    /**
     * An account with this id and enabled state.
     *
     * @param string $uid     The id.
     * @param bool   $enabled Whether it is enabled.
     *
     * @return IUser The account.
     */
    private function account(string $uid, bool $enabled=true): IUser
    {
        $user = $this->createMock(originalClassName: IUser::class);
        $user->method('getUID')->willReturn($uid);
        $user->method('isEnabled')->willReturn($enabled);
        $this->accounts[$uid] = $user;

        return $user;

    }//end account()

    /**
     * The actor over the known accounts, with these administrators.
     *
     * @param array<int, string> $admins The administrator ids.
     *
     * @return FlowRunActor The actor.
     */
    private function actor(array $admins=[]): FlowRunActor
    {
        $users = $this->createMock(originalClassName: IUserManager::class);
        $users->method('get')->willReturnCallback(
            function (string $uid): ?IUser {
                $this->asked[] = $uid;
                return ($this->accounts[$uid] ?? null);
            }
        );

        $groups = $this->createMock(originalClassName: IGroupManager::class);
        $groups->method('isAdmin')->willReturnCallback(
            static fn (string $uid): bool => in_array(needle: $uid, haystack: $admins, strict: true)
        );

        return new FlowRunActor(users: $users, groups: $groups);

    }//end actor()

    /**
     * RunAs wins over the person who triggered the run.
     *
     * @return void
     */
    public function testUserIsTheRunAsAccountFirst(): void
    {
        $service = $this->account(uid: 'service');
        $this->account(uid: 'alice');

        $user = $this->actor()->user(context: ['runAs' => ' service ', 'triggeredBy' => 'alice'], l10n: $this->l10n);

        $this->assertSame(expected: $service, actual: $user);
        $this->assertSame(expected: ['service'], actual: $this->asked);

    }//end testUserIsTheRunAsAccountFirst()

    /**
     * A blank runAs falls back to the person who triggered the run.
     *
     * @return void
     */
    public function testUserFallsBackToTheTrigger(): void
    {
        $alice = $this->account(uid: 'alice');

        $this->assertSame(
            expected: $alice,
            actual: $this->actor()->user(context: ['runAs' => '  ', 'triggeredBy' => 'alice'], l10n: $this->l10n)
        );
        $this->assertSame(expected: $alice, actual: $this->actor()->user(context: ['triggeredBy' => 'alice'], l10n: $this->l10n));

    }//end testUserFallsBackToTheTrigger()

    /**
     * A run that names nobody is refused before the directory is asked.
     *
     * @return void
     */
    public function testUserRefusesARunThatActsAsNobody(): void
    {
        try {
            $this->actor()->user(context: ['runAs' => '', 'triggeredBy' => ' '], l10n: $this->l10n);
            $this->fail(message: 'A run that acts as nobody must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(needle: 'acts as nobody', haystack: $e->getMessage());
        }

        $this->assertSame(expected: [], actual: $this->asked);

    }//end testUserRefusesARunThatActsAsNobody()

    /**
     * An unknown or disabled account is refused, naming the id.
     *
     * @return void
     */
    public function testUserRefusesAnUnknownOrDisabledAccount(): void
    {
        $this->account(uid: 'gone', enabled: false);

        foreach (['ghost', 'gone'] as $uid) {
            try {
                $this->actor()->user(context: ['runAs' => $uid], l10n: $this->l10n);
                $this->fail(message: 'An unusable account must be refused.');
            } catch (RuntimeException $e) {
                $this->assertSame(
                    expected: 'This flow run acts as "'.$uid.'", which is not an enabled user account.',
                    actual: $e->getMessage()
                );
            }
        }

    }//end testUserRefusesAnUnknownOrDisabledAccount()

    /**
     * Enabled returns an enabled account, trimming the id, and null for unknown or disabled ones.
     *
     * @return void
     */
    public function testEnabledFindsOnlyEnabledAccounts(): void
    {
        $bob = $this->account(uid: 'bob');
        $this->account(uid: 'carol', enabled: false);
        $actor = $this->actor();

        $this->assertSame(expected: $bob, actual: $actor->enabled(uid: ' bob '));
        $this->assertNull(actual: $actor->enabled(uid: 'carol'));
        $this->assertNull(actual: $actor->enabled(uid: 'nobody'));
        $this->assertSame(expected: ['bob', 'carol', 'nobody'], actual: $this->asked);

    }//end testEnabledFindsOnlyEnabledAccounts()

    /**
     * IsAdmin asks the group manager about the account's id.
     *
     * @return void
     */
    public function testIsAdminAsksAboutTheAccountsId(): void
    {
        $actor = $this->actor(admins: ['root']);

        $this->assertTrue(condition: $actor->isAdmin(user: $this->account(uid: 'root')));
        $this->assertFalse(condition: $actor->isAdmin(user: $this->account(uid: 'bob')));

    }//end testIsAdminAsksAboutTheAccountsId()
}//end class
