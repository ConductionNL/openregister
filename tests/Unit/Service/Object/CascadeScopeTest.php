<?php

/**
 * Unit test for refusing a cascade delete that reaches outside the caller's scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CascadeChild;
use OCA\OpenRegister\Service\Object\CascadeScope;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionChecks;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionRun;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCA\OpenRegister\Service\Object\RefusedDeletion;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a reach every dependent is allowed. With one, the first dependent (a cascade, nullify
 * or default target, or a child) the caller cannot reach refuses the delete, logged as a
 * restrict block for the acting user with the reason `out_of_reach`.
 */
#[CoversClass(CascadeScope::class)]
#[UsesClass(CascadeShapes::class)]
#[UsesClass(CascadeChild::class)]
#[UsesClass(DeleteCaller::class)]
#[UsesClass(DeletionRun::class)]
#[UsesClass(DeletionChecks::class)]
#[UsesClass(DeletionIntegrity::class)]
#[UsesClass(DeletionRecording::class)]
#[UsesClass(DeletionAttribution::class)]
#[UsesClass(AuditRecording::class)]
#[UsesClass(RefusedDeletion::class)]
#[UsesClass(DeletionAnalysis::class)]
#[UsesClass(DeletionEffects::class)]
#[UsesClass(ReferentialIntegrityException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class CascadeScopeTest extends TestCase {

	/**
	 * The integrity service that logs a restrict block.
	 *
	 * @var ReferentialIntegrityService&MockObject
	 */
	private ReferentialIntegrityService&MockObject $integrity;

	/**
	 * The unit under test.
	 *
	 * @var CascadeScope
	 */
	private CascadeScope $scope;

	/**
	 * Build the unit with mocked collaborators and a signed-in user `alice`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->integrity = $this->createMock(ReferentialIntegrityService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$logger = $this->createMock(LoggerInterface::class);

		$this->scope = new CascadeScope(
			checks: new DeletionChecks(integrity: new DeletionIntegrity(integrity: $this->integrity, db: $this->createMock(IDBConnection::class))),
			recording: new DeletionRecording(
				audit: new AuditRecording(trail: $this->createMock(AuditTrailMapperInterface::class), logger: $logger),
				settingsService: $this->createMock(SettingsServiceInterface::class),
				attribution: new DeletionAttribution(
					userSession: $session,
					organisationMapper: $this->createMock(OrganisationMapperInterface::class),
					logger: $logger
				)
			)
		);
	}//end setUp()

	/**
	 * A run deleting object `root` of schema 5, with the given reach.
	 *
	 * @param \Closure|null $reach Which uuids the caller may reach.
	 *
	 * @return DeletionRun
	 */
	private function deletionRun(?\Closure $reach): DeletionRun {
		$object = new ObjectEntity();
		$object->setUuid('root');
		$object->setSchema('5');

		return new DeletionRun(context: ['object' => $object], uuid: 'root', caller: new DeleteCaller(reach: $reach));
	}//end deletionRun()

	/**
	 * An analysis with one dependent of each kind.
	 *
	 * @return DeletionAnalysis
	 */
	private function analysis(): DeletionAnalysis {
		return new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(
				cascadeTargets: [['objectUuid' => 'c1', 'property' => 'documents']],
				nullifyTargets: [['objectUuid' => 'n1', 'property' => 'owner']],
				defaultTargets: [['objectUuid' => 'd1', 'property' => 'status']]
			)
		);
	}//end analysis()

	/**
	 * A child object of the cascade.
	 *
	 * @return CascadeChild
	 */
	private function child(): CascadeChild {
		$entity = new ObjectEntity();
		$entity->setUuid('k1');

		return new CascadeChild(entity: $entity, property: 'bijlagen');
	}//end child()

	/**
	 * Without a reach nothing is checked.
	 *
	 * @return void
	 */
	public function testNoReachAllowsEverything(): void {
		$this->integrity->expects($this->never())->method('logRestrictBlock');

		$this->scope->refuseUnreachedDependents(run: $this->deletionRun(reach: null), analysis: $this->analysis(), children: [$this->child()]);
	}//end testNoReachAllowsEverything()

	/**
	 * When every dependent and child is reachable the delete goes on.
	 *
	 * @return void
	 */
	public function testAllReachableAllowsTheDelete(): void {
		$asked = [];
		$reach = static function (string $uuid) use (&$asked): bool {
			$asked[] = $uuid;
			return true;
		};
		$this->integrity->expects($this->never())->method('logRestrictBlock');

		$this->scope->refuseUnreachedDependents(run: $this->deletionRun(reach: $reach), analysis: $this->analysis(), children: [$this->child()]);

		$this->assertSame(['c1', 'n1', 'd1', 'k1'], $asked);
	}//end testAllReachableAllowsTheDelete()

	/**
	 * An unreachable child refuses the delete for the acting user, with the child's property.
	 *
	 * @return void
	 */
	public function testUnreachableChildRefusesTheDelete(): void {
		$reach = static fn (string $uuid): bool => $uuid !== 'k1';
		$this->integrity->expects($this->once())
			->method('logRestrictBlock')
			->with(
				$this->callback(static fn (RefusedDeletion $r): bool => $r->objectUuid === 'root' && $r->schemaId === '5' && $r->userId === 'alice'),
				$this->callback(
					static fn (DeletionAnalysis $a): bool => $a->deletable === false
						&& $a->blockers[0]['property'] === 'bijlagen'
						&& $a->blockers[0]['reason'] === 'out_of_reach'
				)
			);

		try {
			$this->scope->refuseUnreachedDependents(run: $this->deletionRun(reach: $reach), analysis: $this->analysis(), children: [$this->child()]);
			$this->fail('An unreachable dependent must refuse the delete');
		} catch (ReferentialIntegrityException $e) {
			$this->assertSame('out_of_reach', $e->getAnalysis()->blockers[0]['reason']);
		}
	}//end testUnreachableChildRefusesTheDelete()

	/**
	 * The first unreachable dependent names the refusal; later ones are not asked.
	 *
	 * @return void
	 */
	public function testFirstUnreachableDependentStopsTheCheck(): void {
		$asked = [];
		$reach = static function (string $uuid) use (&$asked): bool {
			$asked[] = $uuid;
			return $uuid !== 'n1';
		};

		try {
			$this->scope->refuseUnreachedDependents(run: $this->deletionRun(reach: $reach), analysis: $this->analysis(), children: []);
			$this->fail('An unreachable dependent must refuse the delete');
		} catch (ReferentialIntegrityException $e) {
			$this->assertSame('owner', $e->getAnalysis()->blockers[0]['property']);
		}

		$this->assertSame(['c1', 'n1'], $asked);
	}//end testFirstUnreachableDependentStopsTheCheck()
}//end class
