<?php

/**
 * Characterisation of reading the emergency takes of one record back from its trail.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing trait; its behaviour is specified by the break-glass requirement of rbac-scopes
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Rbac\BreakGlassMoments;
use OCA\OpenRegister\Service\Rbac\BreakGlassRuntime;
use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use OCA\OpenRegister\Service\Rbac\BreakGlassTakeReads;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A take is read back only from an emergency-take row the grantee wrote themselves, and an
 * unreadable trail admits nobody.
 */
final class BreakGlassTakeReadsTest extends TestCase {

	private const TAKEN = 'break_glass.taken';

	/**
	 * A class that uses the trait, over a trail that answers the given rows or fails.
	 *
	 * @param array|RuntimeException $rows   The rows the trail answers, or the failure it throws.
	 * @param LoggerInterface|null    $logger The log.
	 *
	 * @return object The host.
	 */
	private function host(array|RuntimeException $rows, ?LoggerInterface $logger = null): object {
		$trail = $this->createMock(originalClassName: AuditTrailMapperInterface::class);
		if ($rows instanceof RuntimeException) {
			$trail->method('findObjectActions')->willThrowException($rows);
		} else {
			$trail->method('findObjectActions')->willReturn($rows);
		}

		$runtime = new BreakGlassRuntime(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			clock: $this->createMock(originalClassName: ITimeFactory::class),
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);

		return new class($trail, $runtime) {
			use BreakGlassTakeReads;

			public const TAKEN_ACTION = 'break_glass.taken';

			private const TAKES_READ = 50;

			/**
			 * Constructor.
			 *
			 * @param mixed $trail   The trail.
			 * @param mixed $runtime The runtime.
			 */
			public function __construct(private $trail, private $runtime) {
			}
		};
	}//end host()

	/**
	 * One trail row.
	 *
	 * @param string $action  The action.
	 * @param string $user    Who wrote it.
	 * @param mixed  $changed Its context.
	 *
	 * @return AuditTrail The row.
	 */
	private function row(string $action, string $user, mixed $changed): AuditTrail {
		$row = new AuditTrail();
		$row->setAction($action);
		$row->setUser($user);
		$row->setChanged($changed);
		return $row;
	}//end row()

	/**
	 * A take context for the grantee.
	 *
	 * @param string $grantee Who holds the take.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function context(string $grantee): array {
		return (new BreakGlassTake(grantee: $grantee, verbs: ['read'], moments: new BreakGlassMoments(takenAt: 1000, until: 2000, chainStart: 1000)))
			->toContext(reason: 'incident');
	}//end context()

	/**
	 * The grantee's own take reads back with its verbs and window.
	 *
	 * @return void
	 */
	public function testTheGranteesOwnTakeIsReadBack(): void {
		$host  = $this->host(rows: [$this->row(action: self::TAKEN, user: 'ana', changed: $this->context(grantee: 'ana'))]);
		$takes = $host->takesOn(objectUuid: 'uuid-1');

		$this->assertCount(expectedCount: 1, haystack: $takes);
		$this->assertSame(expected: 'ana', actual: $takes[0]->grantee);
		$this->assertSame(expected: ['read'], actual: $takes[0]->verbs);
		$this->assertSame(expected: 2000, actual: $takes[0]->until);
	}//end testTheGranteesOwnTakeIsReadBack()

	/**
	 * A row of another action is not a take.
	 *
	 * @return void
	 */
	public function testARowOfAnotherActionIsNotATake(): void {
		$host = $this->host(rows: [$this->row(action: 'update', user: 'ana', changed: $this->context(grantee: 'ana'))]);

		$this->assertSame(expected: [], actual: $host->takesOn(objectUuid: 'uuid-1'));
	}//end testARowOfAnotherActionIsNotATake()

	/**
	 * A take sealed by someone other than its grantee is refused.
	 *
	 * @return void
	 */
	public function testATakeWrittenByAnotherUserThanItsGranteeIsRefused(): void {
		$host = $this->host(rows: [$this->row(action: self::TAKEN, user: 'mallory', changed: $this->context(grantee: 'ana'))]);

		$this->assertSame(expected: [], actual: $host->takesOn(objectUuid: 'uuid-1'));
	}//end testATakeWrittenByAnotherUserThanItsGranteeIsRefused()

	/**
	 * Unreadable rows are skipped and the valid take stays.
	 *
	 * @return void
	 */
	public function testAnUnreadableContextAndANonRowAreSkippedWhileTheValidTakeStays(): void {
		$host  = $this->host(
			rows: [
				'not a row',
				$this->row(action: self::TAKEN, user: 'ana', changed: 'garbage'),
				$this->row(action: self::TAKEN, user: 'bo', changed: $this->context(grantee: 'bo')),
			]
		);
		$takes = $host->takesOn(objectUuid: 'uuid-1');

		$this->assertCount(expectedCount: 1, haystack: $takes);
		$this->assertSame(expected: 'bo', actual: $takes[0]->grantee);
	}//end testAnUnreadableContextAndANonRowAreSkippedWhileTheValidTakeStays()

	/**
	 * An unreadable trail admits nobody and logs why.
	 *
	 * @return void
	 */
	public function testAnUnreadableTrailAdmitsNobodyAndSaysWhy(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Could not read the emergency takes'),
			$this->callback(
				callback: static fn (array $context): bool => ($context['objectUuid'] ?? null) === 'uuid-1'
					&& ($context['error'] ?? null) === 'trail down'
			)
		);

		$host = $this->host(rows: new RuntimeException('trail down'), logger: $logger);

		$this->assertSame(expected: [], actual: $host->takesOn(objectUuid: 'uuid-1'));
	}//end testAnUnreadableTrailAdmitsNobodyAndSaysWhy()
}//end class
