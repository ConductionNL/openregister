<?php

/**
 * Creating a bulk job rehearses the action over the hydrated selection before anything is written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobActions;
use OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobRequest;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobStore;
use OCA\OpenRegister\Service\BulkJob\BulkSelectionResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The action's own guards run over exactly the objects the selection hydrated to.
 */
final class BulkJobServiceRehearsalTest extends TestCase {

	/**
	 * A guard that refuses the hydrated selection refuses the job, and no job is written.
	 *
	 * @return void
	 */
	public function testAGuardThatRefusesTheHydratedSelectionRefusesTheJob(): void {
		$objects = ['case-1' => $this->object(uuid: 'case-1'), 'case-2' => $this->object(uuid: 'case-2')];

		$action = $this->createMock(BulkActionInterface::class);
		$action->method('getId')->willReturn('openregister:set-properties');
		$action->method('getGuards')->willReturn([BulkActionInterface::GUARD_HOMOGENEITY]);

		$registry = $this->createMock(BulkActionRegistry::class);
		$registry->method('get')->willReturn($action);

		$resolver = $this->createMock(BulkSelectionResolver::class);
		$resolver->method('idsOf')->willReturn(['case-1', 'case-2']);
		$resolver->method('hydrate')->willReturn($objects);

		$executor = $this->createMock(BulkJobExecutor::class);
		$executor->expects($this->once())
			->method('assertGuards')
			->with($this->identicalTo($action), $this->identicalTo($objects))
			->willThrowException(new BulkJobRefusedException('The selection mixes schemas.', 'homogeneity'));

		$jobMapper = $this->createMock(BulkJobMapper::class);
		$jobMapper->expects($this->never())->method('createFromArray');

		$service = $this->service(jobMapper: $jobMapper, actions: new BulkJobActions($registry, $resolver, $executor));

		$request = new BulkJobRequest(
			new BulkJobActionCall('openregister:set-properties', []),
			new BulkJobSelection(['ids' => ['case-1', 'case-2']], 1, 2),
			'coordinator',
			null
		);

		try {
			$service->createFromRequest($request);
			$this->fail('The homogeneity guard should have refused this job.');
		} catch (BulkJobRefusedException $exception) {
			$this->assertSame('homogeneity', $exception->getReason());
		}
	}//end testAGuardThatRefusesTheHydratedSelectionRefusesTheJob()

	/**
	 * The service under test, with the given job mapper and actions.
	 *
	 * @param BulkJobMapper  $jobMapper The job mapper.
	 * @param BulkJobActions $actions   The registry, resolver and executor.
	 *
	 * @return BulkJobService
	 */
	private function service(BulkJobMapper $jobMapper, BulkJobActions $actions): BulkJobService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);

		return new BulkJobService(
			new BulkJobStore($jobMapper, $this->createMock(BulkJobMemberMapper::class), $this->createMock(IJobList::class), new NullLogger()),
			$actions,
			new BulkJobEnvironment($this->createMock(ObjectService::class), $this->createMock(IUserManager::class), $appConfig)
		);
	}//end service()

	/**
	 * An object of register 1 and schema 2.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => 'open']);

		return $object;
	}//end object()
}//end class
