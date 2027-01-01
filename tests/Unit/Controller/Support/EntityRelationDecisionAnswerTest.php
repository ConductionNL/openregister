<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;
use OCA\OpenRegister\Controller\Support\EntityRelationDecisionAnswer;
use OCA\OpenRegister\Controller\Support\EntityRelationPatch;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Service\Decision\DecisionOwnedException;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCA\OpenRegister\Service\Decision\RelationDecisionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The answer to an entity-relations PATCH: the masked relation, or the refusal.
 */
final class EntityRelationDecisionAnswerTest extends TestCase {

	private RelationDecisionServiceInterface&MockObject $decisions;

	private DecisionVisibilityInterface&MockObject $visibility;

	private LoggerInterface&MockObject $logger;

	private EntityRelationPatch $patch;

	protected function setUp(): void {
		$this->decisions = $this->createMock(RelationDecisionServiceInterface::class);
		$this->visibility = $this->createMock(DecisionVisibilityInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->patch = new EntityRelationPatch(id: 42, relation: new EntityRelation(), user: $user);
	}//end setUp()

	private function answer(): EntityRelationDecisionAnswer {
		return new EntityRelationDecisionAnswer(
			relationDecisions: $this->decisions,
			decisionVisibility: $this->visibility,
			logger: $this->logger,
		);
	}//end answer()

	public function testATakenDecisionAnswersTheMaskedRelation(): void {
		$relation = new EntityRelation();
		$this->decisions->expects($this->once())->method('decide')
			->with($this->patch->relation, ['bases' => ['art. 5']], $this->patch->user)
			->willReturn(['relation' => $relation, 'decision' => null]);
		$this->visibility->expects($this->once())->method('present')
			->with($relation, 'alice', $this->callback(static fn (array $data): bool => array_key_exists('decisionRecord', $data) && $data['decisionRecord'] === null))
			->willReturn(['masked' => true]);

		$response = $this->answer()->answer(patch: $this->patch, body: ['bases' => ['art. 5']]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['masked' => true], $response->getData());
	}//end testATakenDecisionAnswersTheMaskedRelation()

	public function testADecisionSomeoneElseOwnsAnswers403WithTheRefusal(): void {
		$refusal = ['error' => 'decision-owned', 'decidedBy' => 'bob'];
		$this->decisions->method('decide')->willThrowException(new DecisionOwnedException(refusal: $refusal));

		$response = $this->answer()->answer(patch: $this->patch, body: []);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame($refusal, $response->getData());
	}//end testADecisionSomeoneElseOwnsAnswers403WithTheRefusal()

	public function testInvalidInputAnswers400WithTheDetails(): void {
		$this->decisions->method('decide')->willThrowException(new CustomValidationException(message: 'bad', errors: ['bases' => 'not a list']));

		$response = $this->answer()->answer(patch: $this->patch, body: []);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'bad', 'details' => ['bases' => 'not a list']], $response->getData());
	}//end testInvalidInputAnswers400WithTheDetails()

	public function testAnythingElseIsLoggedAndAnswers500(): void {
		$this->decisions->method('decide')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with('[EntityRelationsController] PATCH failed: db down', $this->callback(static fn (array $context): bool => $context['relation_id'] === 42));

		$response = $this->answer()->answer(patch: $this->patch, body: []);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'internal_error'], $response->getData());
	}//end testAnythingElseIsLoggedAndAnswers500()
}//end class
