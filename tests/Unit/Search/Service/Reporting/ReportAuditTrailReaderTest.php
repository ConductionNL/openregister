<?php

/**
 * Unit tests for ReportAuditTrailReader: the audit trail as the signed-in user may read it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailReader;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportAuditTrailReader::class)]
class ReportAuditTrailReaderTest extends TestCase {

	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return $session;
	}

	public function testTheTrailIsWalkedAsTheSignedInUserWithTheFilters(): void {
		$filters = ['action' => 'update', 'created' => ['gte' => '2026-01-01 00:00:00', 'lt' => '2026-04-01 00:00:00']];
		$trail   = $this->createMock(ReadableAuditTrailInterface::class);
		$trail->expects($this->once())->method('readable')->with('clerk', $filters)->willReturn([['id' => 1]]);

		$entries = (new ReportAuditTrailReader($trail, $this->session('clerk')))->readable($filters);

		$this->assertSame([['id' => 1]], $entries);
	}

	public function testNobodySignedInIsRefusedAndTheTrailIsNotAsked(): void {
		$trail = $this->createMock(ReadableAuditTrailInterface::class);
		$trail->expects($this->never())->method('readable');

		$this->expectException(NotAuthorizedException::class);
		(new ReportAuditTrailReader($trail, $this->session(null)))->readable([]);
	}
}
