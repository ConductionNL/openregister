<?php

/**
 * Unit tests for DecisionVisibility: who may see a decision taken under a hide-others review policy.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Decision
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

use OCA\OpenRegister\Db\Decision;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Event\DecisionVisibilityRequestedEvent;
use OCA\OpenRegister\Service\Decision\DecisionService;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityPlatform;
use OCA\OpenRegister\Service\Decision\ReviewPolicy;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Decision\DecisionVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\DecisionVisibilityPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Event\DecisionVisibilityRequestedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractDecisionRequestEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Decision::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\DecisionQuestion::class)]
class DecisionVisibilityTest extends TestCase
{
    /** @var ReviewPolicyResolver&MockObject */
    private ReviewPolicyResolver $resolver;

    /** @var DecisionService&MockObject */
    private DecisionService $decisions;

    /** @var IGroupManager&MockObject */
    private IGroupManager $groups;

    /** @var IEventDispatcher&MockObject */
    private IEventDispatcher $dispatcher;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var list<DecisionVisibilityRequestedEvent> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->resolver   = $this->createMock(ReviewPolicyResolver::class);
        $this->decisions  = $this->createMock(DecisionService::class);
        $this->groups     = $this->createMock(IGroupManager::class);
        $this->dispatcher = $this->createMock(IEventDispatcher::class);
        $this->logger     = $this->createMock(LoggerInterface::class);
    }//end setUp()

    private function visibility(): DecisionVisibility
    {
        return new DecisionVisibility(
            $this->resolver,
            $this->decisions,
            $this->groups,
            new DecisionVisibilityPlatform($this->dispatcher, $this->logger)
        );
    }//end visibility()

    private function relation(?string $decisionUuid): EntityRelation
    {
        $relation = new EntityRelation();
        $relation->setDecisionUuid($decisionUuid);
        return $relation;
    }//end relation()

    private function decidedBy(string $userId): Decision
    {
        $decision = new Decision();
        $decision->setUuid('dec-1');
        $decision->setDecidedBy($userId);
        return $decision;
    }//end decidedBy()

    /**
     * @param array<string, mixed> $declaration
     */
    private function policy(array $declaration): void
    {
        $this->resolver->method('forRelation')->willReturn(
            ['policy' => ReviewPolicy::fromDeclaration(declaration: $declaration), 'subject' => ['subjectId' => '7']]
        );
    }//end policy()

    private function hiding(array $supervisors = []): void
    {
        $this->policy(['ownership' => 'decider', 'hideOthers' => true, 'supervisors' => $supervisors]);
    }//end hiding()

    private function listenerAnswers(bool $allow): void
    {
        $this->dispatcher->method('dispatchTyped')->willReturnCallback(
            function (DecisionVisibilityRequestedEvent $event) use ($allow): void {
                $this->events[] = $event;
                if ($allow === true) {
                    $event->allow();
                }
            }
        );
    }//end listenerAnswers()

    public function testARelationWithoutADecisionIsNeverHiddenAndNoPolicyIsRead(): void
    {
        $this->resolver->expects($this->never())->method('forRelation');

        $this->assertFalse($this->visibility()->isHidden($this->relation(null), 'bob'));
        $this->assertFalse($this->visibility()->isHidden($this->relation(''), 'bob'));
    }//end testARelationWithoutADecisionIsNeverHiddenAndNoPolicyIsRead()

    public function testAPolicyThatDoesNotHideOthersShowsTheDecision(): void
    {
        $this->policy(['ownership' => 'decider', 'hideOthers' => false]);
        $this->decisions->expects($this->never())->method('find');

        $this->assertFalse($this->visibility()->isHidden($this->relation('dec-1'), 'bob'));
    }//end testAPolicyThatDoesNotHideOthersShowsTheDecision()

    public function testAnAnonymousCallerIsHiddenFromWithoutAsking(): void
    {
        $this->hiding();
        $this->decisions->expects($this->never())->method('find');
        $this->dispatcher->expects($this->never())->method('dispatchTyped');

        $this->assertTrue($this->visibility()->isHidden($this->relation('dec-1'), ''));
    }//end testAnAnonymousCallerIsHiddenFromWithoutAsking()

    public function testTheDeciderSeesTheirOwnDecision(): void
    {
        $this->hiding();
        $this->decisions->method('find')->with('dec-1')->willReturn($this->decidedBy('alice'));
        $this->groups->expects($this->never())->method('isAdmin');

        $this->assertFalse($this->visibility()->isHidden($this->relation('dec-1'), 'alice'));
    }//end testTheDeciderSeesTheirOwnDecision()

    public function testAnAdminSeesAnotherReviewersDecision(): void
    {
        $this->hiding();
        $this->decisions->method('find')->willReturn($this->decidedBy('alice'));
        $this->groups->method('isAdmin')->with('root')->willReturn(true);
        $this->dispatcher->expects($this->never())->method('dispatchTyped');

        $this->assertFalse($this->visibility()->isHidden($this->relation('dec-1'), 'root'));
    }//end testAnAdminSeesAnotherReviewersDecision()

    public function testAMemberOfASupervisorGroupSeesTheDecision(): void
    {
        $this->hiding(['privacy-officers', 'legal']);
        $this->decisions->method('find')->willReturn($this->decidedBy('alice'));
        $this->groups->method('isAdmin')->willReturn(false);
        $this->groups->method('isInGroup')->willReturnCallback(
            static fn(string $user, string $group): bool => $user === 'carol' && $group === 'legal'
        );
        $this->dispatcher->expects($this->never())->method('dispatchTyped');

        $this->assertFalse($this->visibility()->isHidden($this->relation('dec-1'), 'carol'));
    }//end testAMemberOfASupervisorGroupSeesTheDecision()

    public function testAnotherReviewerIsHiddenFromWhenNoListenerAllows(): void
    {
        $this->hiding(['legal']);
        $decision = $this->decidedBy('alice');
        $this->decisions->method('find')->willReturn($decision);
        $this->groups->method('isAdmin')->willReturn(false);
        $this->groups->method('isInGroup')->willReturn(false);
        $this->listenerAnswers(allow: false);

        $this->assertTrue($this->visibility()->isHidden($this->relation('dec-1'), 'bob'));
        $this->assertCount(1, $this->events);
        $this->assertSame('bob', $this->events[0]->getActorId());
        $this->assertSame(['subjectId' => '7'], $this->events[0]->getSubject());
        $this->assertSame($decision, $this->events[0]->getDecision());
    }//end testAnotherReviewerIsHiddenFromWhenNoListenerAllows()

    public function testAListenerMayShowTheDecisionEvenWhenItIsNoLongerFound(): void
    {
        $this->hiding();
        $this->decisions->method('find')->willReturn(null);
        $this->groups->method('isAdmin')->willReturn(false);
        $this->listenerAnswers(allow: true);

        $this->assertFalse($this->visibility()->isHidden($this->relation('dec-1'), 'bob'));
        $this->assertNull($this->events[0]->getDecision());
    }//end testAListenerMayShowTheDecisionEvenWhenItIsNoLongerFound()

    public function testAFailingListenerKeepsTheDecisionHiddenAndIsLogged(): void
    {
        $this->hiding();
        $this->decisions->method('find')->willReturn($this->decidedBy('alice'));
        $this->groups->method('isAdmin')->willReturn(false);
        $this->dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));
        $this->logger->expects($this->once())
            ->method('warning')
            ->with(
                '[DecisionVisibility] A listener failed; the decision stays hidden.',
                ['decision' => 'dec-1', 'actor' => 'bob', 'error' => 'listener broke']
            );

        $this->assertTrue($this->visibility()->isHidden($this->relation('dec-1'), 'bob'));
    }//end testAFailingListenerKeepsTheDecisionHiddenAndIsLogged()

    public function testPresentMasksOnlyTheDecisionFieldsThatArePresent(): void
    {
        $this->hiding();
        $this->decisions->method('find')->willReturn($this->decidedBy('alice'));
        $this->groups->method('isAdmin')->willReturn(false);
        $this->listenerAnswers(allow: false);

        $presented = $this->visibility()->present(
            $this->relation('dec-1'),
            'bob',
            ['id' => 3, 'decision' => 'dec-1', 'bases' => ['art6'], 'skipAnonymization' => true, 'anonymized' => false, 'role' => 'name']
        );

        $this->assertSame(
            ['id' => 3, 'decision' => DecisionVisibility::HIDDEN, 'bases' => null, 'skipAnonymization' => null, 'anonymized' => null, 'role' => 'name'],
            $presented
        );
    }//end testPresentMasksOnlyTheDecisionFieldsThatArePresent()

    public function testPresentLeavesAVisibleRelationUntouched(): void
    {
        $this->policy([]);
        $given = ['decision' => 'dec-1', 'bases' => ['art6']];

        $this->assertSame($given, $this->visibility()->present($this->relation('dec-1'), 'bob', $given));
    }//end testPresentLeavesAVisibleRelationUntouched()

    public function testPresentAllSerialisesEachRelationAndMasksOnlyTheHiddenOnes(): void
    {
        $this->hiding();
        $this->decisions->method('find')->willReturn($this->decidedBy('alice'));
        $this->groups->method('isAdmin')->willReturn(false);
        $this->listenerAnswers(allow: false);
        $open   = $this->relation(null);
        $hidden = $this->relation('dec-1');
        $hidden->setBases(['art9']);

        $presented = $this->visibility()->presentAll([$open, $hidden], 'bob');

        $this->assertCount(2, $presented);
        $this->assertNull($presented[0]['decision']);
        $this->assertSame(DecisionVisibility::HIDDEN, $presented[1]['decision']);
        $this->assertNull($presented[1]['bases']);
        $this->assertSame([], $this->visibility()->presentAll([], 'bob'));
    }//end testPresentAllSerialisesEachRelationAndMasksOnlyTheHiddenOnes()
    /**
     * A blind second review: ten occurrences, four decided by j.devries. p.bakker sees all ten
     * with their type and position; the four show as decided without the decision, who took it,
     * when, its ground or the verdict, and the other six are open.
     *
     * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-schema-can-hide-one-reviewers-decisions-from-another-req-rod-002
     */
    public function testABlindSecondReviewListsAllTenAndHidesTheFourDecidedByAnother(): void
    {
        $this->hiding(['woo-coordinator']);
        $decision = $this->decidedBy('j.devries');
        $this->decisions->method('find')->willReturn($decision);
        $this->groups->method('isAdmin')->willReturn(false);
        $this->groups->method('isInGroup')->willReturn(false);
        $this->listenerAnswers(allow: false);

        $relations = [];
        for ($i = 1; $i <= 10; $i++) {
            $relation = $this->relation($i <= 4 ? 'dec-1' : null);
            $relation->setId($i);
            $relation->setRole('name');
            $relation->setPositionStart($i * 100);
            if ($i <= 4) {
                // The row as an earlier decision left it: verdict, ground and who/when stamped.
                $relation->setBases(['5.1.2e']);
                $relation->setAnonymized(true);
                $relation->setAnonymizedValue('[PERSON: 1]');
                $relation->setRedactionDecision(EntityRelation::DECISION_REDACT);
                $relation->setDecidedBy('j.devries');
                $relation->setDecidedAt(new \DateTime('2026-12-08 10:00:00'));
            }

            $relations[] = $relation;
        }

        $presented = $this->visibility()->presentAll($relations, 'p.bakker');

        $this->assertCount(10, $presented);
        foreach ($presented as $index => $row) {
            $this->assertSame('name', $row['role']);
            $this->assertSame(($index + 1) * 100, $row['positionStart']);
            if ($index < 4) {
                $this->assertSame(DecisionVisibility::HIDDEN, $row['decision']);
                foreach (['decidedBy', 'decidedAt', 'bases', 'skipAnonymization', 'anonymized', 'anonymizedValue', 'redactionDecision'] as $field) {
                    $this->assertNull($row[$field] ?? null, $field.' of a hidden decision');
                }

                $this->assertStringNotContainsString('j.devries', (string)json_encode($row));
                $this->assertStringNotContainsString('5.1.2e', (string)json_encode($row));
                continue;
            }

            $this->assertNull($row['decision']);
        }
    }//end testABlindSecondReviewListsAllTenAndHidesTheFourDecidedByAnother()
}//end class
