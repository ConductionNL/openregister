<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dismissing a pair of suspected duplicates: only a member of one of the
 * schema's dismiss groups may, the dismissal is stored under the fingerprint
 * of both objects' current data with the reviewer's uid, and a pair whose
 * objects cannot be read is a 404.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices;
use OCA\OpenRegister\Search\Controller\Support\DuplicateDetection;
use OCA\OpenRegister\Search\Controller\Support\DuplicatePairDismissals;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCA\OpenRegister\Search\Service\Quality\PairDismissal;
use OCA\OpenRegister\Search\Service\Quality\ReviewedPair;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class DuplicatePairDismissalsTest extends TestCase
{
    /** @var DuplicateDetectionServiceInterface&MockObject */
    private DuplicateDetectionServiceInterface $duplicates;

    /** @var DismissedPairStore&MockObject */
    private DismissedPairStore $store;

    /** @var ObjectOperationsInterface&MockObject */
    private ObjectOperationsInterface $objects;

    /** @var IUserSession&MockObject */
    private IUserSession $session;

    /** @var IGroupManager&MockObject */
    private IGroupManager $groups;

    protected function setUp(): void
    {
        $this->duplicates = $this->createMock(DuplicateDetectionServiceInterface::class);
        $this->store      = $this->createMock(DismissedPairStore::class);
        $this->objects    = $this->createMock(ObjectOperationsInterface::class);
        $this->session    = $this->createMock(IUserSession::class);
        $this->groups     = $this->createMock(IGroupManager::class);
    }

    private function dismissals(): DuplicatePairDismissals
    {
        return new DuplicatePairDismissals(
            new DuplicateControllerServices(
                detection: new DuplicateDetection(duplicates: $this->duplicates),
                dismissals: $this->store,
                objectService: $this->objects,
                session: new ControllerSession(userSession: $this->session, groupManager: $this->groups, logger: new NullLogger())
            )
        );
    }

    private function signedIn(string $uid): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn($uid);
        $this->session->method('getUser')->willReturn($user);
    }

    private function object(array $data): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setObject($data);

        return $object;
    }

    private function pair(): ReviewedPair
    {
        return new ReviewedPair(first: 'a-1', second: 'b-2', registerSlug: 'klanten', schemaSlug: 'persoon');
    }

    public function testAMemberOfADismissGroupMayDismiss(): void
    {
        $this->duplicates->method('dedupAnnotation')->with('klanten', 'persoon')
            ->willReturn(['dismissGroups' => [5, '', 'kcc', 'admin']]);
        $this->signedIn('alice');
        $asked = [];
        $this->groups->method('isInGroup')->willReturnCallback(
            static function (string $uid, string $group) use (&$asked): bool {
                $asked[] = $uid.'@'.$group;
                return $group === 'admin';
            }
        );

        self::assertTrue($this->dismissals()->mayDismiss('klanten', 'persoon'));
        self::assertSame(['alice@kcc', 'alice@admin'], $asked, 'a group that is not a non-empty string is skipped');
    }

    public function testNobodyMayDismissWithoutAMatchingGroup(): void
    {
        $this->signedIn('alice');
        $this->groups->method('isInGroup')->willReturn(false);
        $this->duplicates->method('dedupAnnotation')->willReturn(['dismissGroups' => ['kcc']]);

        self::assertFalse($this->dismissals()->mayDismiss('klanten', 'persoon'));
    }

    public function testWithoutDismissGroupsOrASignedInUserNobodyMayDismiss(): void
    {
        $this->groups->expects(self::never())->method('isInGroup');
        $this->duplicates->method('dedupAnnotation')->willReturnOnConsecutiveCalls([], ['dismissGroups' => 'kcc'], ['dismissGroups' => ['kcc']]);
        $this->session->method('getUser')->willReturn(null);

        self::assertFalse($this->dismissals()->mayDismiss('klanten', 'persoon'), 'no dismiss groups declared');
        self::assertFalse($this->dismissals()->mayDismiss('klanten', 'persoon'), 'dismiss groups that are not a list');
        self::assertFalse($this->dismissals()->mayDismiss('klanten', 'persoon'), 'nobody signed in');
    }

    public function testADismissalIsStoredUnderThePairsFingerprintByTheReviewer(): void
    {
        $this->signedIn('alice');
        $this->objects->method('find')->willReturnCallback(
            fn (string $id): ObjectEntity => $this->object(['id' => $id])
        );
        $this->duplicates->method('effectiveRules')->with('klanten', 'persoon')->willReturn(['rule']);
        $this->duplicates->expects(self::once())->method('pairFingerprint')
            ->with([['id' => 'a-1'], ['id' => 'b-2']], ['rule'])->willReturn('fp-123');
        $stored = null;
        $this->store->expects(self::once())->method('dismiss')->willReturnCallback(
            static function (ReviewedPair $pair, PairDismissal $dismissal) use (&$stored): array {
                $stored = $dismissal;
                return ['id' => 9, 'fingerprint' => $dismissal->fingerprint];
            }
        );

        $response = $this->dismissals()->store($this->pair(), 'not the same person');

        self::assertSame(Http::STATUS_OK, $response->getStatus());
        self::assertSame(['id' => 9, 'fingerprint' => 'fp-123'], $response->getData());
        self::assertSame('fp-123', $stored->fingerprint);
        self::assertSame('not the same person', $stored->reason);
        self::assertSame('alice', $stored->dismissedBy);
    }

    public function testWithoutASignedInUserTheDismissalNamesNoReviewer(): void
    {
        $this->session->method('getUser')->willReturn(null);
        $this->objects->method('find')->willReturn($this->object(['id' => 'x']));
        $this->duplicates->method('pairFingerprint')->willReturn('fp-1');
        $this->store->expects(self::once())->method('dismiss')->with(
            $this->pair(),
            self::callback(static fn (PairDismissal $dismissal): bool => $dismissal->dismissedBy === '')
        )->willReturn([]);

        self::assertSame(Http::STATUS_OK, $this->dismissals()->store($this->pair(), 'r')->getStatus());
    }

    public function testAPairWithAnUnreadableObjectIsNotFoundAndNothingIsStored(): void
    {
        $this->store->expects(self::never())->method('dismiss');
        $this->objects->method('find')->willReturnOnConsecutiveCalls($this->object([]), null, null);

        $missing = $this->dismissals()->store($this->pair(), 'r');

        self::assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
        self::assertSame(['error' => 'One of the objects could not be read.'], $missing->getData());

        $this->objects = $this->createMock(ObjectOperationsInterface::class);
        $this->objects->method('find')->willThrowException(new RuntimeException('no access'));
        self::assertSame(Http::STATUS_NOT_FOUND, $this->dismissals()->store($this->pair(), 'r')->getStatus());
    }
}
