<?php

/**
 * The token grant on a consumer: which configuration it is validated from, and the renewal recorded when an update moves its end date.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConsumersControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantRenewals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Consumer::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConsumerTokenGrants::class)]
final class ConsumerTokenGrantsTest extends TestCase {

	/**
	 * The consumer mapper.
	 *
	 * @var ConsumerMapperInterface&MockObject
	 */
	private ConsumerMapperInterface&MockObject $mapper;

	/**
	 * The grant policy.
	 *
	 * @var ObjectGrantsInterface&MockObject
	 */
	private ObjectGrantsInterface&MockObject $grants;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	private ConsumerTokenGrants $tokenGrants;

	/**
	 * Build the subject over mocked services, signed in as `admin`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(ConsumerMapperInterface::class);
		$this->grants = $this->createMock(ObjectGrantsInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$this->session->method('getUser')->willReturn($admin);
		$this->grants->method('verbs')->willReturn(['read']);

		$this->tokenGrants = new ConsumerTokenGrants(
			services: new ConsumersControllerServices(
				consumerMapper: $this->mapper,
				l10n: $this->createMock(IL10N::class),
				grants: $this->grants,
				userSession: $this->session
			)
		);
	}//end setUp()

	/**
	 * Without a grant in either configuration nothing is validated.
	 *
	 * @return void
	 */
	public function testNoGrantIsNoRefusal(): void {
		$this->grants->expects($this->never())->method('tokenGrantRefusal');

		$this->assertNull($this->tokenGrants->refusal(data: []));
		$this->assertNull($this->tokenGrants->refusal(data: ['authorizationConfiguration' => ['other' => 1], 'configuration' => 'text']));
	}//end testNoGrantIsNoRefusal()

	/**
	 * A grant that is not an object is refused without asking the policy.
	 *
	 * @return void
	 */
	public function testGrantMustBeAnObject(): void {
		$this->grants->expects($this->never())->method('tokenGrantRefusal');

		$this->assertSame('a grant must be an object', $this->tokenGrants->refusal(data: ['configuration' => ['grant' => 'read']]));
	}//end testGrantMustBeAnObject()

	/**
	 * The grant under either key is validated with the issuer's verbs, and the first refusal is returned.
	 *
	 * @return void
	 */
	public function testGrantIsValidatedUnderEitherKey(): void {
		$seen = [];
		$this->grants->method('tokenGrantRefusal')->willReturnCallback(
			function (TokenGrantIssue $issue) use (&$seen): ?string {
				$seen[] = [$issue->grant, $issue->issuerVerbs];
				return ($issue->grant['bad'] ?? false) === true ? 'expiresAt is required' : null;
			}
		);

		$this->assertNull($this->tokenGrants->refusal(data: ['authorizationConfiguration' => ['grant' => ['verbs' => ['read']]]]));
		$this->assertSame(
			'expiresAt is required',
			$this->tokenGrants->refusal(data: ['authorizationConfiguration' => ['grant' => ['ok' => true]], 'configuration' => ['grant' => ['bad' => true]]])
		);
		$this->assertSame(
			[[['verbs' => ['read']], ['read']], [['ok' => true], ['read']], [['bad' => true], ['read']]],
			$seen
		);
	}//end testGrantIsValidatedUnderEitherKey()

	/**
	 * An update without a grant object is returned as it is and the stored consumer is not read.
	 *
	 * @return void
	 */
	public function testUpdateWithoutGrantIsUnchanged(): void {
		$this->mapper->expects($this->never())->method('find');

		$this->assertSame(['name' => 'x'], $this->tokenGrants->withRecordedRenewal(id: 1, data: ['name' => 'x']));
		$data = ['authorizationConfiguration' => ['grant' => 'read']];
		$this->assertSame($data, $this->tokenGrants->withRecordedRenewal(id: 1, data: $data));
	}//end testUpdateWithoutGrantIsUnchanged()

	/**
	 * Moving the grant's end date records a renewal by the signed-in user after the stored ones.
	 *
	 * @return void
	 */
	public function testMovedEndDateRecordsARenewal(): void {
		$stored = new Consumer();
		$stored->setAuthorizationConfiguration([
			'grant' => ['expiresAt' => '2027-01-01'],
			'grantRenewals' => [['by' => 'bob', 'at' => 'earlier', 'from' => null, 'expiresAt' => '2027-01-01']],
		]);
		$this->mapper->expects($this->once())->method('find')->with(7)->willReturn($stored);

		$data = $this->tokenGrants->withRecordedRenewal(id: 7, data: ['name' => 'svc', 'authorizationConfiguration' => ['grant' => ['expiresAt' => '2027-06-01']]]);

		$this->assertSame('svc', $data['name']);
		$this->assertSame(['expiresAt' => '2027-06-01'], $data['authorizationConfiguration']['grant']);
		$renewals = $data['authorizationConfiguration']['grantRenewals'];
		$this->assertCount(2, $renewals);
		$this->assertSame('bob', $renewals[0]['by']);
		$this->assertSame(['admin', '2027-01-01', '2027-06-01'], [$renewals[1]['by'], $renewals[1]['from'], $renewals[1]['expiresAt']]);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $renewals[1]['at']));
	}//end testMovedEndDateRecordsARenewal()

	/**
	 * An unchanged end date keeps the stored renewals and adds none.
	 *
	 * @return void
	 */
	public function testUnchangedEndDateAddsNoRenewal(): void {
		$stored = new Consumer();
		$stored->setAuthorizationConfiguration(['grant' => ['expiresAt' => '2027-01-01'], 'grantRenewals' => [['by' => 'bob']]]);
		$this->mapper->method('find')->willReturn($stored);

		$data = $this->tokenGrants->withRecordedRenewal(id: 7, data: ['authorizationConfiguration' => ['grant' => ['expiresAt' => '2027-01-01', 'verbs' => ['read']]]]);

		$this->assertSame([['by' => 'bob']], $data['authorizationConfiguration']['grantRenewals']);
	}//end testUnchangedEndDateAddsNoRenewal()
}//end class
