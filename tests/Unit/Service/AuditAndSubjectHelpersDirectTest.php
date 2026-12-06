<?php

/**
 * Audit, authorization and small carrier helpers that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCA\OpenRegister\Service\Audit\AuditSinkStatus;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceItem;
use OCA\OpenRegister\Service\Integration\Providers\ActivityRowFilter;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Service\View\ViewAlert;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ReadRuleCaller::isAdministrator, AuditSinkStatus::recordSuccess, PermissionMatrixSubject::principals/isAdministrator,
 * EvidenceItem getters, ExampleSetPathValue::below, ActivityRowFilter::isEmpty, UpstreamRequest::describe
 * and ViewAlert::declaredIn.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
class AuditAndSubjectHelpersDirectTest extends TestCase {
	public function testACallerIsAdministratorAsToldOrByTheAdminGroup(): void {
		$this->assertTrue((new ReadRuleCaller('anna', ['staff', 'admin']))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller('anna', ['staff']))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller(null))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller('anna', ['Admin']))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller('anna', ['admin'], false))->isAdministrator());
		$this->assertTrue((new ReadRuleCaller('anna', [], true))->isAdministrator());
	}

	/**
	 * @param array<string, mixed>|null $stored
	 */
	private function sink(?array $stored, ?string &$written, bool $writeFails = false): AuditSinkStatus {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($stored === null ? '' : (string)json_encode($stored));
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value) use (&$written, $writeFails): bool {
			if ($writeFails === true) {
				throw new RuntimeException('config down');
			}

			$this->assertSame(['openregister', 'audit_sink_status'], [$app, $key]);
			$written = $value;
			return true;
		});
		return new AuditSinkStatus($config);
	}

	public function testASuccessWithNothingUnshippedIsHealthyAgain(): void {
		$written = null;
		$this->sink(['healthy' => false, 'lastError' => 'timeout', 'unshipped' => 0, 'lastFailureAt' => '2027-01-01T00:00:00+00:00'], $written)->recordSuccess();

		$status = json_decode((string)$written, true);
		$this->assertTrue($status['healthy']);
		$this->assertNull($status['lastError']);
		$this->assertSame('2027-01-01T00:00:00+00:00', $status['lastFailureAt']);
		$this->assertNotFalse(\DateTime::createFromFormat(\DateTimeInterface::ATOM, (string)$status['lastSuccessAt']));
	}

	public function testASuccessWithEntriesStillUnshippedStaysUnhealthy(): void {
		$written = null;
		$this->sink(['healthy' => false, 'lastError' => 'timeout', 'unshipped' => 3], $written)->recordSuccess();

		$status = json_decode((string)$written, true);
		$this->assertFalse($status['healthy']);
		$this->assertSame('timeout', $status['lastError']);
		$this->assertSame(3, $status['unshipped']);
		$this->assertNotNull($status['lastSuccessAt']);
	}

	public function testAFirstSuccessOnANewInstanceIsHealthy(): void {
		$written = null;
		$this->sink(null, $written)->recordSuccess();

		$status = json_decode((string)$written, true);
		$this->assertSame([true, 0, null, null], [$status['healthy'], $status['unshipped'], $status['lastError'], $status['acknowledgedAt']]);
	}

	public function testASuccessIsNeverBroughtDownByItsOwnBookkeeping(): void {
		$written = null;
		$this->sink(null, $written, true)->recordSuccess();

		$this->assertNull($written);
	}

	public function testAUserSubjectIsReachedThroughItselfItsGroupsAndTheOpenPrincipals(): void {
		$subject = PermissionMatrixSubject::user('anna', ['staff', 'admin', 'staff']);

		$this->assertSame(['anna', 'staff', 'admin', 'authenticated', 'public'], $subject->principals());
		$this->assertTrue($subject->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::user('anna', ['staff'])->isAdministrator());
	}

	public function testAGroupSubjectIsAdministratorOnlyAsTheAdminGroup(): void {
		$this->assertTrue(PermissionMatrixSubject::group(PermissionMatrixSubject::ADMIN_GROUP)->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::group('staff')->isAdministrator());
		$this->assertFalse((new PermissionMatrixSubject(PermissionMatrixSubject::TYPE_GROUP, 'staff', ['admin']))->isAdministrator());
		$this->assertSame(['staff', 'authenticated', 'public'], PermissionMatrixSubject::group('staff')->principals());
	}

	public function testAnEvidenceItemCarriesWhatItWasGiven(): void {
		$item = new EvidenceItem('src-1', 'sha256:ab', EvidenceItem::STATUS_FAILED, ['reason' => 'gone']);

		$this->assertSame(['src-1', 'sha256:ab', 'failed', ['reason' => 'gone']], [$item->getSourceId(), $item->getContentHash(), $item->getStatus(), $item->getPayload()]);

		$collected = new EvidenceItem('src-2', 'sha256:cd');
		$this->assertSame([EvidenceItem::STATUS_COLLECTED, []], [$collected->getStatus(), $collected->getPayload()]);
	}

	public function testBelowKeepsTheValueUnderTheRestOfThePath(): void {
		$value = new ExampleSetPathValue('a.b.c', ['x' => 1]);

		$below = $value->below('b.c');

		$this->assertSame(['b.c', ['x' => 1]], [$below->path, $below->value]);
		$this->assertSame('a.b.c', $value->path);
	}

	public function testAnActivityFilterIsEmptyOnlyWithoutTypeActorAndAfter(): void {
		$this->assertTrue((new ActivityRowFilter('', '', 0))->isEmpty());
		$this->assertTrue(ActivityRowFilter::fromFilters([])->isEmpty());
		$this->assertFalse((new ActivityRowFilter('created', '', 0))->isEmpty());
		$this->assertFalse((new ActivityRowFilter('', 'anna', 0))->isEmpty());
		$this->assertFalse((new ActivityRowFilter('', '', 1700000000))->isEmpty());
	}

	public function testAnUpstreamRequestDescribesItselfAsMethodAndPath(): void {
		$this->assertSame('GET /api/zaken?page=2', (new UpstreamRequest('GET', '/api/zaken?page=2', ['timeout' => 5]))->describe());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>|null}>
	 */
	public static function alertBodies(): array {
		$alert = ['operator' => 'gt', 'threshold' => 10];
		return [
			'no alert key'        => [['title' => 'x'], null],
			'alert null clears'   => [['alert' => null], []],
			'empty text clears'   => [['alert' => ''], []],
			'empty list clears'   => [['alert' => []], []],
			'an alert passes'     => [['alert' => $alert], $alert],
		];
	}

	/**
	 * @param array<string, mixed>      $body
	 * @param array<string, mixed>|null $expected
	 */
	#[DataProvider('alertBodies')]
	public function testDeclaredInReadsTheAlertOfARequestBody(array $body, ?array $expected): void {
		$this->assertSame($expected, ViewAlert::declaredIn($body));
	}

	public function testDeclaredInRefusesAnAlertThatIsNoObject(): void {
		$this->expectException(InvalidViewAlertException::class);
		$this->expectExceptionMessage('alert: an alert is an object with an operator and a threshold.');

		ViewAlert::declaredIn(['alert' => 'gt 10']);
	}
}
