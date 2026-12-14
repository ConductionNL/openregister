<?php

/**
 * Unit tests for ExportRightService::refusalForFilteredList(): a row-grant
 * holder's list export runs, and its rows are the ones the grant selects.
 *
 * An employee whose read grant is "the rows whose userId is me" could not
 * export their own expense claims: a list export names no object, and a row
 * grant without a row refused. Under the read fallback the list export reads
 * its rows with the caller's RBAC, so the rows they may read are the rows they
 * may export.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ExportRightServiceFilteredListTest extends TestCase {
	private const OWN_ROWS = ['group' => 'authenticated', 'match' => ['userId' => '$userId']];

	/**
	 * The questions the deny pass was asked, in order.
	 *
	 * @var array<int, DenialQuestion>
	 */
	private array $denialQuestions = [];

	/**
	 * A service whose permission check holds nothing without a row, as the
	 * handler answers a row grant asked about no object.
	 *
	 * @param array<string, mixed>|null $authorization The resolved block.
	 * @param array<int, string>        $memberOf      The caller's groups.
	 * @param array<string, mixed>|null $denial        What the deny pass answers.
	 * @param bool                      $resolves      Whether the block resolves at all.
	 *
	 * @return ExportRightService The service under test.
	 */
	private function service(?array $authorization, array $memberOf = [], ?array $denial = null, bool $resolves = true): ExportRightService {
		$this->denialQuestions = [];

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('employee-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $memberOf, true)
		);

		$permissions = $this->createMock(PermissionHandler::class);
		if ($resolves === true) {
			$permissions->method('resolveAuthorization')->willReturn($authorization);
		} else {
			$permissions->method('resolveAuthorization')->willThrowException(new \RuntimeException('unreadable'));
		}

		$permissions->method('hasPermission')->willReturn(false);
		$permissions->method('getAuthorizedGroups')->willReturnCallback(
			static fn (?array $block, string $action): array => ($block[$action] ?? [])
		);
		$permissions->method('enforcedDenialFor')->willReturnCallback(
			function (DenialQuestion $question) use ($denial): ?array {
				$this->denialQuestions[] = $question;

				return $denial;
			}
		);

		return new ExportRightService($permissions, $session, $groups, new NullLogger());
	}//end service()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('expense');

		return $schema;
	}//end schema()

	public function testARowGrantOnReadWithNoExportKeyIsHeldForAListExport(): void {
		$service = $this->service(['read' => [self::OWN_ROWS]]);

		self::assertNull($service->refusalForFilteredList($this->schema()));

		// The deny pass is asked about read, the verb the rows are filtered by, with no row.
		self::assertCount(1, $this->denialQuestions);
		self::assertSame('read', $this->denialQuestions[0]->action);
		self::assertNull($this->denialQuestions[0]->object);
	}//end testARowGrantOnReadWithNoExportKeyIsHeldForAListExport()

	public function testThePathsThatDoNotReadAsTheCallerKeepRefusing(): void {
		// The methods refusalFor() and refusalForUid() are what a scheduled run or another
		// path asks; their rows are not filtered by the caller's read grant.
		$service = $this->service(['read' => [self::OWN_ROWS]]);

		self::assertSame('export-right-missing', $service->refusalFor($this->schema())?->getRule());
		self::assertSame('export-right-missing', $service->refusalForUid($this->schema(), 'employee-1')?->getRule());
	}//end testThePathsThatDoNotReadAsTheCallerKeepRefusing()

	public function testADeclaredExportKeyWithOnlyARowGrantStillRefuses(): void {
		$refusal = $this->service(['read' => [self::OWN_ROWS], 'export' => [self::OWN_ROWS]])
			->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
		self::assertSame('export', $refusal->toResponseBody()['evaluated']);
	}//end testADeclaredExportKeyWithOnlyARowGrantStillRefuses()

	public function testACallerOutsideEveryGrantsGroupIsRefused(): void {
		$refusal = $this->service(
			['read' => [['group' => 'managers', 'match' => ['team' => '$userId']], 'behandelaars']],
			memberOf: ['employees']
		)->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
	}//end testACallerOutsideEveryGrantsGroupIsRefused()

	public function testARowGrantOfAGroupTheCallerIsInIsHeld(): void {
		self::assertNull(
			$this->service(
				['read' => [['group' => 'managers', 'match' => ['team' => '$userId']]]],
				memberOf: ['managers']
			)->refusalForFilteredList($this->schema())
		);
	}//end testARowGrantOfAGroupTheCallerIsInIsHeld()

	public function testARowGrantNamingTheCallerAsUserIsHeld(): void {
		self::assertNull(
			$this->service(['read' => [['user' => 'employee-1', 'match' => ['status' => 'open']]]])
				->refusalForFilteredList($this->schema())
		);
	}//end testARowGrantNamingTheCallerAsUserIsHeld()

	public function testAnEnforcedDenyOnReadRefuses(): void {
		$refusal = $this->service(
			['read' => [self::OWN_ROWS]],
			denial: ['rule' => 'authenticated', 'principal' => 'authenticated', 'action' => 'read', 'conditional' => false]
		)->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
	}//end testAnEnforcedDenyOnReadRefuses()

	public function testAnUnconditionalGroupEntryIsNotARowGrant(): void {
		// The caller is in no group the plain entry names, so the handler
		// refused; a plain entry is never read as a row grant here.
		$refusal = $this->service(['read' => ['authenticated', ['group' => 'authenticated', 'match' => []]]])
			->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
	}//end testAnUnconditionalGroupEntryIsNotARowGrant()

	public function testAnUnreadableBlockHoldsNothing(): void {
		$refusal = $this->service(null, resolves: false)->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
	}//end testAnUnreadableBlockHoldsNothing()

	public function testAnAnonymousCallerIsStillRefusedWith401(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->expects(self::never())->method('enforcedDenialFor');

		$refusal = (new ExportRightService($permissions, $session, $this->createMock(IGroupManager::class), new NullLogger()))
			->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('not-authenticated', $refusal->getRule());
	}//end testAnAnonymousCallerIsStillRefusedWith401()

	public function testARowGrantNamingNoPrincipalIsNotHeld(): void {
		$refusal = $this->service(['read' => [['match' => ['status' => 'open']], ['group' => '', 'match' => ['status' => 'open']]]])
			->refusalForFilteredList($this->schema());

		self::assertNotNull($refusal);
		self::assertSame('export-right-missing', $refusal->getRule());
	}//end testARowGrantNamingNoPrincipalIsNotHeld()
}//end class
