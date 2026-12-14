<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JourneyRunService::resolve called directly: a published journey with steps and a known
 * access level is answered; an unknown, unpublished or step-less journey is a 404, an
 * authenticated one refuses an anonymous submitter with 401, and minTrust refuses with 403.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class JourneyRunResolveDirectTest extends TestCase {

	private static function body(string|array|null $access = 'anonymous', array $extra = []): array {
		return $extra + ['status' => 'published', 'access' => $access, 'steps' => [['id' => 'about', 'type' => 'form', 'fields' => ['kind']]]];
	}//end body()

	private function service(array|\Throwable|null $body): JourneyRunService {
		$objects = $this->createMock(ObjectService::class);
		$find = $objects->method('find');
		if ($body instanceof \Throwable) {
			$find->willThrowException($body);
		} else {
			$find->willReturnCallback(static function () use ($body): ?ObjectEntity {
				if ($body === null) {
					return null;
				}
				$entity = new ObjectEntity();
				$entity->setObject($body);
				return $entity;
			});
		}
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return new JourneyRunService($objects, $this->createMock(FormSubmitServiceInterface::class), new LocalConditionEvaluator(), $l10n);
	}//end service()

	private function refusal(JourneyRunService $service, FormSubmitter $submitter = new FormSubmitter()): FormSubmitRefusedException {
		try {
			$service->resolve('journey-1', $submitter);
		} catch (FormSubmitRefusedException $refusal) {
			return $refusal;
		}
		$this->fail('the journey was resolved');
	}//end refusal()

	public function testAPublishedAnonymousJourneyIsResolved(): void {
		$journey = $this->service(self::body())->resolve('journey-1', new FormSubmitter());
		$this->assertSame('journey-1', $journey->id);
		$this->assertSame(['about'], $journey->stepIds());
	}//end testAPublishedAnonymousJourneyIsResolved()

	/**
	 * @return array<string, array{array|\Throwable|null}>
	 */
	public static function missing(): array {
		return [
			'no object'          => [null],
			'a failing read'     => [new RuntimeException('gone')],
			'a draft'            => [self::body('anonymous', ['status' => 'draft'])],
			'no steps'           => [['status' => 'published', 'access' => 'anonymous', 'steps' => []]],
			'an unknown access'  => [self::body('everyone')],
			'no access'          => [self::body(null)],
		];
	}//end missing()

	#[DataProvider('missing')]
	public function testAJourneyThatCannotBeRunIsNotFound(array|\Throwable|null $body): void {
		$refusal = $this->refusal($this->service($body));
		$this->assertSame(404, $refusal->getStatus());
		$this->assertSame('This journey does not exist.', $refusal->getMessage());
	}//end testAJourneyThatCannotBeRunIsNotFound()

	public function testAnAuthenticatedJourneyNeedsASignedInSubmitter(): void {
		$service = $this->service(self::body('authenticated'));

		$refusal = $this->refusal($service);
		$this->assertSame(401, $refusal->getStatus());
		$this->assertSame('Sign in to continue this journey.', $refusal->getMessage());

		$this->assertSame('journey-1', $service->resolve('journey-1', new FormSubmitter(subject: $this->createMock(IUser::class)))->id);
		$this->assertSame('journey-1', $service->resolve('journey-1', new FormSubmitter(owner: DraftOwner::portalSubject('bsn-1')))->id);
	}//end testAnAuthenticatedJourneyNeedsASignedInSubmitter()

	public function testAnAccessLevelObjectIsReadAndMinTrustIsRefused(): void {
		$refusal = $this->refusal($this->service(self::body(['level' => 'minTrust'])), new FormSubmitter(subject: $this->createMock(IUser::class)));
		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('This journey requires a verified identity.', $refusal->getMessage());
	}//end testAnAccessLevelObjectIsReadAndMinTrustIsRefused()
}//end class
