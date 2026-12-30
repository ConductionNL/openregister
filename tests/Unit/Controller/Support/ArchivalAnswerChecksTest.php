<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reading a reviewer's answer on a destruction list entry: only the four
 * answers are accepted, the new archive date and the conflict acknowledgement
 * are read from the request, and a destroy over unacknowledged link conflicts
 * is a 422 that lists them.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalAnswerChecks;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRequest;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes;
use OCA\OpenRegister\Controller\Support\ArchivalReview;
use OCA\OpenRegister\Controller\Support\ArchivalDestruction;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ArchivalAnswerChecksTest extends TestCase
{
    /** @var DestructionReviewServiceInterface&MockObject */
    private DestructionReviewServiceInterface $reviews;

    /** @var ArchivalAnswerChecks The checks under test. */
    private ArchivalAnswerChecks $checks;

    protected function setUp(): void
    {
        $this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
        $this->checks  = new ArchivalAnswerChecks(
            new ArchivalControllerServices(
                session: new ControllerSession(
                    userSession: $this->createMock(IUserSession::class),
                    groupManager: $this->createMock(IGroupManager::class),
                    logger: new NullLogger()
                ),
                mappers: new ArchivalMappers(
                    objectMapper: $this->createMock(MagicMapperInterface::class),
                    lists: $this->createMock(DestructionListRepositoryInterface::class),
                    auditMapper: $this->createMock(AuditTrailMapper::class),
                    schemaMapper: $this->createMock(SchemaMapperInterface::class)
                ),
                decisions: new ArchivalDecisions(
                    destruction: new ArchivalDestruction(
                    	destructionService: $this->createMock(DestructionServiceInterface::class),
                    	legalHoldService: $this->createMock(LegalHoldServiceInterface::class)
                    ),
                    review: new ArchivalReview(
                    	outcomes: new ArchivalReviewOutcomes(
                    		reviews: $this->reviews,
                    		outcomes: $this->createMock(ReviewOutcomeServiceInterface::class)
                    	)
                    )
                ),
                nomination: new ArchivalNomination(
                    nominations: $this->createMock(ArchivalNominationServiceInterface::class),
                    creator: $this->createMock(DestructionListCreatorInterface::class)
                )
            )
        );
    }

    private function request(array $params): IRequest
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

        return $request;
    }

    private function asked(string $answer, bool $acknowledged): ArchivalAnswerRequest
    {
        return new ArchivalAnswerRequest(
            answer: new ArchivalReviewAnswer(answer: $answer, reason: 'r', newDate: null, reviewer: 'alice'),
            acknowledged: $acknowledged
        );
    }

    private function target(): ArchivalReviewEntry
    {
        return new ArchivalReviewEntry(list: new ObjectEntity(), entryId: 'entry-3', listData: []);
    }

    public function testAValidAnswerIsReadWithItsReasonDateAndReviewer(): void
    {
        $asked = $this->checks->readAnswer('alice', $this->request([
            'answer'               => 'retain',
            'reason'               => 'still in use',
            'newArchiefactiedatum' => '2031-01-01',
            'acknowledgeConflicts' => 'true',
        ]));

        self::assertInstanceOf(ArchivalAnswerRequest::class, $asked);
        self::assertSame('retain', $asked->answer->answer);
        self::assertSame('still in use', $asked->answer->reason);
        self::assertSame('2031-01-01', $asked->answer->newDate);
        self::assertSame('alice', $asked->answer->reviewer);
        self::assertTrue($asked->acknowledged, 'the string "true" acknowledges the conflicts');
    }

    public function testWithoutDateOrAcknowledgementBothAreAbsent(): void
    {
        $asked = $this->checks->readAnswer('bob', $this->request(['answer' => 'destroy']));

        self::assertInstanceOf(ArchivalAnswerRequest::class, $asked);
        self::assertNull($asked->answer->newDate);
        self::assertSame('', $asked->answer->reason);
        self::assertFalse($asked->acknowledged);
    }

    public function testAnAcknowledgementOfFalseIsNotOne(): void
    {
        $asked = $this->checks->readAnswer('bob', $this->request(['answer' => 'destroy', 'acknowledgeConflicts' => 'false']));

        self::assertFalse($asked->acknowledged);
    }

    public function testAnUnknownAnswerIsABadRequestNamingTheAnswers(): void
    {
        $response = $this->checks->readAnswer('alice', $this->request(['answer' => 'shred']));

        self::assertInstanceOf(JSONResponse::class, $response);
        self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
        self::assertSame(
            ['error' => '"shred" is not a review answer; the answers are destroy, retain, transfer, anonymise'],
            $response->getData()
        );
    }

    public function testAcknowledgedConflictsAreThoseTheServiceReturns(): void
    {
        $conflicts = [['uuid' => 'linked-1']];
        $this->reviews->expects(self::once())->method('assertConflictsAcknowledged')
            ->with('entry-3', ['answer' => 'destroy', 'acknowledged' => true])->willReturn($conflicts);

        self::assertSame($conflicts, $this->checks->acknowledgedConflicts($this->target(), $this->asked('destroy', true)));
    }

    public function testUnacknowledgedConflictsAreA422ListingThem(): void
    {
        $this->reviews->expects(self::once())->method('assertConflictsAcknowledged')
            ->with('entry-3', ['answer' => 'destroy', 'acknowledged' => false])
            ->willThrowException(new LinkConflictsNotAcknowledgedException(conflicts: [['uuid' => 'linked-1']], truncated: true));

        $response = $this->checks->acknowledgedConflicts($this->target(), $this->asked('destroy', false));

        self::assertInstanceOf(JSONResponse::class, $response);
        self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
        self::assertSame([['uuid' => 'linked-1']], $response->getData()['linkConflicts']);
        self::assertTrue($response->getData()['linkConflictsTruncated']);
        self::assertStringContainsString('acknowledgeConflicts', $response->getData()['error']);
    }
}
