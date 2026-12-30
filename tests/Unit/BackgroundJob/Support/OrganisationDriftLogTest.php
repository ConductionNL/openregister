<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\OrganisationDriftLog;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The drift line a forwarded job writes when its user changed active organisation since capture.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-listeners-must-forward-the-acting-context-to-their-background-jobs
 */
final class OrganisationDriftLogTest extends TestCase {
	private OrganisationServiceInterface&MockObject $organisation;

	private LoggerInterface&MockObject $logger;

	private OrganisationDriftLog $drift;

	protected function setUp(): void {
		parent::setUp();
		$this->organisation = $this->createMock(OrganisationServiceInterface::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->drift        = new OrganisationDriftLog(organisation: $this->organisation, logger: $this->logger);
	}

	private function activeOrganisation(string $uuid): void {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$this->organisation->method('getActiveOrganisation')->willReturn($organisation);
	}

	private function context(?string $userId, ?string $orgUuid): DeferredListenerContext {
		return new DeferredListenerContext(userId: $userId, orgUuid: $orgUuid, entries: [['uuid' => 'u1']]);
	}

	public function testADriftIsLoggedWithTheJobAndBothOrganisations(): void {
		$this->activeOrganisation(uuid: 'org-NEW');
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains('drifted'),
			$this->callback(static fn (array $context): bool => $context['job'] === 'SomeJob'
				&& $context['captured'] === 'org-OLD'
				&& $context['current'] === 'org-NEW')
		);

		$this->drift->check(context: $this->context(userId: 'alice', orgUuid: 'org-OLD'), job: 'SomeJob');
	}

	public function testTheSameOrganisationLogsNothing(): void {
		$this->activeOrganisation(uuid: 'org-OLD');
		$this->logger->expects($this->never())->method('info');

		$this->drift->check(context: $this->context(userId: 'alice', orgUuid: 'org-OLD'), job: 'SomeJob');
	}

	public function testNoActiveOrganisationNowIsADrift(): void {
		$this->organisation->method('getActiveOrganisation')->willReturn(null);
		$this->logger->expects($this->once())->method('info')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['current'] === null)
		);

		$this->drift->check(context: $this->context(userId: 'alice', orgUuid: 'org-OLD'), job: 'SomeJob');
	}

	public function testWorkCapturedWithoutAnOrganisationIsNotChecked(): void {
		$this->organisation->expects($this->never())->method('getActiveOrganisation');
		$this->logger->expects($this->never())->method('info');

		$this->drift->check(context: $this->context(userId: 'alice', orgUuid: null), job: 'SomeJob');
	}

	public function testWorkCapturedWithoutAUserIsNotChecked(): void {
		$this->organisation->expects($this->never())->method('getActiveOrganisation');
		$this->logger->expects($this->never())->method('info');

		$this->drift->check(context: $this->context(userId: null, orgUuid: 'org-OLD'), job: 'SomeJob');
	}

	public function testAnUnreadableActiveOrganisationLogsNothing(): void {
		$this->organisation->method('getActiveOrganisation')->willThrowException(new RuntimeException('no organisation store'));
		$this->logger->expects($this->never())->method('info');

		$this->drift->check(context: $this->context(userId: 'alice', orgUuid: 'org-OLD'), job: 'SomeJob');
	}
}
