<?php

/**
 * Unit test for ConsumerTokenGrants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ConsumersControllerServices;
use OCA\OpenRegister\Controller\Support\ConsumerTokenGrants;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The token grant of a consumer: why it may not be saved, and its recorded renewals.
 *
 * @covers \OCA\OpenRegister\Controller\Support\ConsumerTokenGrants
 */
class ConsumerTokenGrantsTest extends TestCase {
	/**
	 * @var array<int, TokenGrantIssue> The issues the grant validator was asked about.
	 */
	private array $issues = [];

	private function grants(?string $refusal = null, array $stored = [], ?string $uid = 'admin'): ConsumerTokenGrants {
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->method('verbs')->willReturn(['read', 'update']);
		$grants->method('tokenGrantRefusal')->willReturnCallback(
			function (TokenGrantIssue $issue) use ($refusal): ?string {
				$this->issues[] = $issue;
				return $refusal;
			}
		);

		$consumer = $this->createMock(Consumer::class);
		$consumer->method('getAuthorizationConfiguration')->willReturn($stored);
		$mapper = $this->createMock(ConsumerMapperInterface::class);
		$mapper->method('find')->willReturn($consumer);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}
		$session->method('getUser')->willReturn($user);

		return new ConsumerTokenGrants(new ConsumersControllerServices($mapper, $this->createMock(IL10N::class), $grants, $session));
	}

	public function testAConsumerWithoutAGrantMayBeSaved(): void {
		$this->assertNull($this->grants('never asked')->refusal(['name' => 'portal', 'authorizationConfiguration' => ['scopes' => []]]));
		$this->assertSame([], $this->issues);
	}

	public function testAGrantThatIsNotAnObjectIsRefused(): void {
		$this->assertSame(
			'a grant must be an object',
			$this->grants()->refusal(['authorizationConfiguration' => ['grant' => 'everything']])
		);
	}

	public function testTheValidatorsRefusalIsPassedOnWithTheCataloguesVerbs(): void {
		$grant = ['verbs' => ['read'], 'expiresAt' => '2027-01-01T00:00:00+00:00'];

		$refusal = $this->grants('an end date is required')->refusal(['authorizationConfiguration' => ['grant' => $grant]]);

		$this->assertSame('an end date is required', $refusal);
		$this->assertCount(1, $this->issues);
		$this->assertSame($grant, $this->issues[0]->grant);
		$this->assertSame(['read', 'update'], $this->issues[0]->issuerVerbs);
	}

	public function testTheOlderConfigurationKeyIsCheckedToo(): void {
		$refusal = $this->grants('too wide')->refusal(['configuration' => ['grant' => ['verbs' => ['delete']]]]);

		$this->assertSame('too wide', $refusal);
	}

	public function testAValidGrantInBothKeysMayBeSaved(): void {
		$data = [
			'authorizationConfiguration' => ['grant' => ['verbs' => ['read']]],
			'configuration'              => ['grant' => ['verbs' => ['read']]],
		];

		$this->assertNull($this->grants(null)->refusal($data));
		$this->assertCount(2, $this->issues);
	}

	public function testASubmissionWithoutAGrantIsStoredUnchanged(): void {
		$data = ['name' => 'portal', 'authorizationConfiguration' => ['scopes' => ['x']]];

		$this->assertSame($data, $this->grants()->withRecordedRenewal(3, $data));
	}

	public function testAChangedEndDateAppendsOneRenewal(): void {
		$earlier = [['by' => 'old', 'at' => 'x', 'from' => null, 'expiresAt' => '2026-12-31']];
		$stored  = ['grant' => ['expiresAt' => '2026-12-31'], 'grantRenewals' => $earlier];
		$data   = ['authorizationConfiguration' => ['grant' => ['expiresAt' => '2027-06-30']]];

		$stored = $this->grants(null, $stored, 'alice')->withRecordedRenewal(3, $data);
		$renewals = $stored['authorizationConfiguration']['grantRenewals'];

		$this->assertSame(['expiresAt' => '2027-06-30'], $stored['authorizationConfiguration']['grant']);
		$this->assertCount(2, $renewals);
		$this->assertSame('old', $renewals[0]['by']);
		$this->assertSame('alice', $renewals[1]['by']);
		$this->assertSame('2026-12-31', $renewals[1]['from']);
		$this->assertSame('2027-06-30', $renewals[1]['expiresAt']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $renewals[1]['at']));
	}

	public function testAnUnchangedEndDateKeepsTheStoredRenewals(): void {
		$kept   = [['by' => 'old', 'at' => 'x', 'from' => null, 'expiresAt' => '2026-12-31']];
		$stored = ['grant' => ['expiresAt' => '2026-12-31'], 'grantRenewals' => $kept];
		$data   = ['authorizationConfiguration' => ['grant' => ['expiresAt' => '2026-12-31']]];

		$result = $this->grants(null, $stored)->withRecordedRenewal(3, $data);

		$this->assertSame($kept, $result['authorizationConfiguration']['grantRenewals']);
	}

	public function testARenewalWithoutASignedInUserNamesNobody(): void {
		$stored = ['grant' => ['expiresAt' => '2026-12-31']];
		$data   = ['authorizationConfiguration' => ['grant' => ['expiresAt' => '2027-01-31']]];

		$result = $this->grants(null, $stored, null)->withRecordedRenewal(3, $data);

		$this->assertSame('', $result['authorizationConfiguration']['grantRenewals'][0]['by']);
	}
}
