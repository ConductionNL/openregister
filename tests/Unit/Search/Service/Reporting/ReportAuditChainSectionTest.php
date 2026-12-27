<?php

/**
 * Tests for ReportAuditChainSection: the chain check over a report section's objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\AuditTrailIdRange;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainCheck;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportAuditChainSection::class)]
#[CoversClass(ReportAuditChainObjects::class)]
#[CoversClass(ReportAuditChainCheck::class)]
#[CoversClass(ReportAuditUser::class)]
#[CoversClass(AuditTrailReaders::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionSource::class)]
final class ReportAuditChainSectionTest extends TestCase {

	/**
	 * The filters the row reader was asked for.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $filters = [];

	/**
	 * The section under test over the given rows, id range and chain result.
	 *
	 * @param list<array<string, mixed>>      $rows    The objects the row reader yields.
	 * @param array{from: int, to: int}|null  $range   The id range of their audit-trail rows.
	 * @param array<string, mixed>|null       $verdict The chain result; null when verifyChain must not be called.
	 * @param string                          $role    `admin`, `auditor`, `user` or `anonymous`.
	 * @param list<string>                    $seen    Receives the uuids the range was asked for.
	 *
	 * @return ReportAuditChainSection
	 */
	private function section(array $rows, ?array $range, ?array $verdict, string $role='admin', array &$seen=[]): ReportAuditChainSection {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(function ($register, $schema, array $filter, array $fields) use ($rows): \Generator {
			$this->filters[] = $filter;
			yield from $rows;
		});

		$idRange = $this->createMock(AuditTrailIdRange::class);
		$idRange->method('of')->willReturnCallback(static function (array $objectUuids) use ($range, &$seen): ?array {
			$seen = $objectUuids;
			return $range;
		});

		$chain = $this->createMock(AuditHashServiceInterface::class);
		if ($verdict === null) {
			$chain->expects($this->never())->method('verifyChain');
		} else {
			$chain->expects($this->once())->method('verifyChain')->with($range['from'], $range['to'])->willReturn($verdict);
		}

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($role !== 'anonymous') {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($role);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$auditors = $this->createMock(AuditorGroupInterface::class);
		$auditors->method('admits')->willReturnCallback(static fn (string $uid): bool => $uid === 'auditor');

		return new ReportAuditChainSection(
			new ReportAuditChainObjects($reader, new ReportAuditUser($session, new AuditTrailReaders($groups, $auditors))),
			new ReportAuditChainCheck($idRange, $chain)
		);
	}//end section()

	/**
	 * A source over one payroll run's objects.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(
			['dataSource' => ['register' => 'payroll', 'schema' => 'payslip']],
			['type' => 'audit-chain', 'filters' => ['run' => 'run-7']]
		);
	}//end source()

	/**
	 * The period of the report.
	 *
	 * @return ReportPeriod
	 */
	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-12-01', '2026-12-31');
	}//end period()

	public function testTheChainOfTheObjectsInScopeIsVerifiedOverTheirIdRange(): void {
		$seen = [];
		$rows = [['@self' => ['id' => 'a-1']], ['id' => 'b-2'], ['@self' => []]];
		$verdict = ['valid' => true, 'entriesVerified' => 31, 'brokenAt' => null, 'skippedNullHashes' => 0];
		$data = $this->section($rows, ['from' => 10, 'to' => 40], $verdict, 'admin', $seen)->data(self::source(), self::period());

		$this->assertSame(['a-1', 'b-2'], $seen);
		$this->assertSame(['valid' => true, 'entriesVerified' => 31, 'brokenAt' => null, 'range' => ['from' => 10, 'to' => 40]], $data['auditChain']);
		$this->assertSame(['Check', 'Result'], $data['table']['columns']);
		$this->assertSame(
			[['Chain intact', 'yes'], ['Entries verified', '31'], ['Broken at entry', 'none'], ['Entries', '10 to 40']],
			$data['table']['rows']
		);
		$this->assertSame('run-7', $this->filters[0]['run']);
	}//end testTheChainOfTheObjectsInScopeIsVerifiedOverTheirIdRange()

	public function testABrokenChainIsReportedWithTheRowItBreaksAt(): void {
		$verdict = ['valid' => false, 'entriesVerified' => 12, 'brokenAt' => 22];
		$data = $this->section([['id' => 'a-1']], ['from' => 10, 'to' => 40], $verdict)->data(self::source(), self::period());

		$this->assertFalse($data['auditChain']['valid']);
		$this->assertSame(22, $data['auditChain']['brokenAt']);
		$this->assertContains(['Chain intact', 'no'], $data['table']['rows']);
		$this->assertContains(['Broken at entry', '22'], $data['table']['rows']);
	}//end testABrokenChainIsReportedWithTheRowItBreaksAt()

	public function testNoObjectsVerifiesNothingInsteadOfTheWholeChain(): void {
		$data = $this->section([], null, null)->data(self::source(), self::period());

		$this->assertNull($data['auditChain']['valid']);
		$this->assertSame(0, $data['auditChain']['entriesVerified']);
		$this->assertNull($data['auditChain']['range']);
		$this->assertSame(ReportAuditChainSection::NOTHING_VERIFIED, $data['auditChain']['note']);
		$this->assertSame([['Entries verified', '0'], ['Result', ReportAuditChainSection::NOTHING_VERIFIED]], $data['table']['rows']);
	}//end testNoObjectsVerifiesNothingInsteadOfTheWholeChain()

	public function testObjectsWithoutAuditTrailRowsVerifyNothing(): void {
		$data = $this->section([['id' => 'a-1']], null, null)->data(self::source(), self::period());

		$this->assertSame(0, $data['auditChain']['entriesVerified']);
		$this->assertNull($data['auditChain']['range']);
	}//end testObjectsWithoutAuditTrailRowsVerifyNothing()

	public function testAnAuditorMayRenderTheSection(): void {
		$data = $this->section([['id' => 'a-1']], ['from' => 5, 'to' => 5], ['valid' => true, 'entriesVerified' => 1, 'brokenAt' => null], 'auditor')
			->data(self::source(), self::period());

		$this->assertTrue($data['auditChain']['valid']);
	}//end testAnAuditorMayRenderTheSection()

	public function testAUserWhoMayNotReadTheAuditTrailIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->section([['id' => 'a-1']], ['from' => 5, 'to' => 5], null, 'user')->data(self::source(), self::period());
	}//end testAUserWhoMayNotReadTheAuditTrailIsRefused()

	public function testAnAnonymousCallerIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->section([['id' => 'a-1']], ['from' => 5, 'to' => 5], null, 'anonymous')->data(self::source(), self::period());
	}//end testAnAnonymousCallerIsRefused()

	public function testWithoutAnAuditorGroupOnlyAnAdministratorReadsTheTrail(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->expects($this->never())->method('rows');
		$session = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('auditor');
		$session->method('getUser')->willReturn($user);
		$section = new ReportAuditChainSection(
			new ReportAuditChainObjects($reader, new ReportAuditUser($session, new AuditTrailReaders($this->createMock(IGroupManager::class)))),
			new ReportAuditChainCheck($this->createMock(AuditTrailIdRange::class), $this->createMock(AuditHashServiceInterface::class))
		);

		$this->expectException(NotAuthorizedException::class);
		$section->data(self::source(), self::period());
	}//end testWithoutAnAuditorGroupOnlyAnAdministratorReadsTheTrail()
}//end class
