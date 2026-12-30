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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Audit\AuditTrailIdRange;
use OCA\OpenRegister\Service\Audit\ObjectAuditChain;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportAuditChainSection::class)]
#[CoversClass(ReportAuditChainObjects::class)]
#[CoversClass(ObjectAuditChain::class)]
#[CoversClass(ReportAuditUser::class)]
#[CoversClass(AuditTrailReaders::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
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
	 * @param list<array<string, mixed>> $rows The objects the row reader yields.
	 * @param array{from: int, to: int}|null $range The id range of their audit-trail rows.
	 * @param array<string, mixed>|null $verdict The chain result; null when verifyChain must not be called.
	 * @param string $role `admin`, `auditor`, `user` or `anonymous`.
	 * @param list<string> $seen Receives the uuids the range was asked for.
	 *
	 * @return ReportAuditChainSection
	 */
	private function section(array $rows, ?array $range, ?array $verdict, string $role = 'admin', array &$seen = []): ReportAuditChainSection {
		$reader = $this->createMock(originalClassName: ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(function ($register, $schema, array $filter, array $fields) use ($rows): \Generator {
			$this->filters[] = $filter;
			yield from $rows;
		});

		$idRange = $this->createMock(originalClassName: AuditTrailIdRange::class);
		$idRange->method('of')->willReturnCallback(static function (array $objectUuids) use ($range, &$seen): ?array {
			$seen = $objectUuids;
			return $range;
		});

		$chain = $this->createMock(originalClassName: AuditHashServiceInterface::class);
		if ($verdict === null) {
			$chain->expects($this->never())->method('verifyChain');
		} else {
			$chain->expects($this->once())->method('verifyChain')->with($range['from'], $range['to'])->willReturn($verdict);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($role !== 'anonymous') {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($role);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$auditors = $this->createMock(originalClassName: AuditorGroupInterface::class);
		$auditors->method('admits')->willReturnCallback(static fn (string $uid): bool => $uid === 'auditor');

		return new ReportAuditChainSection(
			objects: new ReportAuditChainObjects(rows: $reader, reader: new ReportAuditUser(userSession: $session, readers: new AuditTrailReaders(groups: $groups, auditors: $auditors))),
			check: new ObjectAuditChain(range: $idRange, chain: $chain)
		);
	}//end section()

	/**
	 * A source over one payroll run's objects.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'payroll', 'schema' => 'payslip']],
			section: ['type' => 'audit-chain', 'filters' => ['run' => 'run-7']]
		);
	}//end source()

	/**
	 * The period of the report.
	 *
	 * @return ReportPeriod
	 */
	private static function period(): ReportPeriod {
		return new ReportPeriod(from: '2026-12-01', to: '2026-12-31');
	}//end period()

	public function testTheChainOfTheObjectsInScopeIsVerifiedOverTheirIdRange(): void {
		$seen = [];
		$rows = [['@self' => ['id' => 'a-1']], ['id' => 'b-2'], ['@self' => []]];
		$verdict = ['valid' => true, 'entriesVerified' => 31, 'brokenAt' => null, 'skippedNullHashes' => 0];
		$data = $this->section(rows: $rows, range: ['from' => 10, 'to' => 40], verdict: $verdict, role: 'admin', seen: $seen)->data(self::source(), self::period());

		$this->assertSame(expected: ['a-1', 'b-2'], actual: $seen);
		$this->assertSame(expected: ['valid' => true, 'entriesVerified' => 31, 'brokenAt' => null, 'range' => ['from' => 10, 'to' => 40]], actual: $data['auditChain']);
		$this->assertSame(expected: ['Check', 'Result'], actual: $data['table']['columns']);
		$this->assertSame(
			expected: [['Chain intact', 'yes'], ['Entries verified', '31'], ['Broken at entry', 'none'], ['Entries', '10 to 40']],
			actual: $data['table']['rows']
		);
		$this->assertSame(expected: 'run-7', actual: $this->filters[0]['run']);
	}//end testTheChainOfTheObjectsInScopeIsVerifiedOverTheirIdRange()

	public function testABrokenChainIsReportedWithTheRowItBreaksAt(): void {
		$verdict = ['valid' => false, 'entriesVerified' => 12, 'brokenAt' => 22];
		$data = $this->section(rows: [['id' => 'a-1']], range: ['from' => 10, 'to' => 40], verdict: $verdict)->data(self::source(), self::period());

		$this->assertFalse(condition: $data['auditChain']['valid']);
		$this->assertSame(expected: 22, actual: $data['auditChain']['brokenAt']);
		$this->assertContains(needle: ['Chain intact', 'no'], haystack: $data['table']['rows']);
		$this->assertContains(needle: ['Broken at entry', '22'], haystack: $data['table']['rows']);
	}//end testABrokenChainIsReportedWithTheRowItBreaksAt()

	public function testNoObjectsVerifiesNothingInsteadOfTheWholeChain(): void {
		$data = $this->section(rows: [], range: null, verdict: null)->data(self::source(), self::period());

		$this->assertNull(actual: $data['auditChain']['valid']);
		$this->assertSame(expected: 0, actual: $data['auditChain']['entriesVerified']);
		$this->assertNull(actual: $data['auditChain']['range']);
		$this->assertSame(expected: ReportAuditChainSection::NOTHING_VERIFIED, actual: $data['auditChain']['note']);
		$this->assertSame(expected: [['Entries verified', '0'], ['Result', ReportAuditChainSection::NOTHING_VERIFIED]], actual: $data['table']['rows']);
	}//end testNoObjectsVerifiesNothingInsteadOfTheWholeChain()

	public function testObjectsWithoutAuditTrailRowsVerifyNothing(): void {
		$data = $this->section(rows: [['id' => 'a-1']], range: null, verdict: null)->data(self::source(), self::period());

		$this->assertSame(expected: 0, actual: $data['auditChain']['entriesVerified']);
		$this->assertNull(actual: $data['auditChain']['range']);
	}//end testObjectsWithoutAuditTrailRowsVerifyNothing()

	public function testAnAuditorMayRenderTheSection(): void {
		$data = $this->section(rows: [['id' => 'a-1']], range: ['from' => 5, 'to' => 5], verdict: ['valid' => true, 'entriesVerified' => 1, 'brokenAt' => null], role: 'auditor')
			->data(self::source(), self::period());

		$this->assertTrue(condition: $data['auditChain']['valid']);
	}//end testAnAuditorMayRenderTheSection()

	public function testAUserWhoMayNotReadTheAuditTrailIsRefused(): void {
		$this->expectException(exception: NotAuthorizedException::class);
		$this->section(rows: [['id' => 'a-1']], range: ['from' => 5, 'to' => 5], verdict: null, role: 'user')->data(self::source(), self::period());
	}//end testAUserWhoMayNotReadTheAuditTrailIsRefused()

	public function testAnAnonymousCallerIsRefused(): void {
		$this->expectException(exception: NotAuthorizedException::class);
		$this->section(rows: [['id' => 'a-1']], range: ['from' => 5, 'to' => 5], verdict: null, role: 'anonymous')->data(self::source(), self::period());
	}//end testAnAnonymousCallerIsRefused()

	public function testWithoutAnAuditorGroupOnlyAnAdministratorReadsTheTrail(): void {
		$reader = $this->createMock(originalClassName: ReportRowReader::class);
		$reader->expects($this->never())->method('rows');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('auditor');
		$session->method('getUser')->willReturn($user);
		$section = new ReportAuditChainSection(
			objects: new ReportAuditChainObjects(rows: $reader, reader: new ReportAuditUser(userSession: $session, readers: new AuditTrailReaders(groups: $this->createMock(originalClassName: IGroupManager::class)))),
			check: new ObjectAuditChain(range: $this->createMock(originalClassName: AuditTrailIdRange::class), chain: $this->createMock(originalClassName: AuditHashServiceInterface::class))
		);

		$this->expectException(exception: NotAuthorizedException::class);
		$section->data(self::source(), self::period());
	}//end testWithoutAnAuditorGroupOnlyAnAdministratorReadsTheTrail()
}//end class
