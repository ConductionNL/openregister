<?php

/**
 * Unit tests for FlowRunMigrationControllerServices: the run's flow lookup and the migration target read from a request.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FlowRunMigrationControllerServices;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuardInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The flow-run migration controller finds a run's flow and reads target version, reason and node mapping.
 */
final class FlowRunMigrationControllerServicesTest extends TestCase {

	private FlowRunMapperInterface&MockObject $mapper;

	private FlowRunMigrationControllerServices $services;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper   = $this->createMock(FlowRunMapperInterface::class);
		$this->services = new FlowRunMigrationControllerServices(
			mapper: $this->mapper,
			userSession: $this->createMock(IUserSession::class),
			guard: $this->createMock(FlowRunnableGuardInterface::class),
		);
	}

	/**
	 * A request answering getParam() from the given map, with the caller's default for absent keys.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 */
	private function request(array $params): IRequest&MockObject {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => array_key_exists($key, $params) === true ? $params[$key] : $default
		);

		return $request;
	}

	public function testFlowIdOfAnExistingRun(): void {
		$run = new FlowRun();
		$run->setFlowId('flow-9');
		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);

		$this->assertSame('flow-9', $this->services->flowIdOfRun(uuid: 'run-1'));
	}

	public function testFlowIdOfAnUnknownRunIsNull(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('no run'));

		$this->assertNull($this->services->flowIdOfRun(uuid: 'missing'));
	}

	public function testMigrationTargetKeepsTheReasonAsGiven(): void {
		$target = $this->services->migrationTarget(
			request: $this->request(params: ['targetVersion' => '3', 'reason' => ' fix ', 'mapping' => ['a' => 'b']]),
			actorUid: 'alice'
		);

		$this->assertSame([3, ' fix ', 'alice', ['a' => 'b']], [$target->targetVersion, $target->reason, $target->actor, $target->mapping]);
	}

	public function testVersionMigrationTargetTrimsTheReason(): void {
		$target = $this->services->versionMigrationTarget(
			request: $this->request(params: ['targetVersion' => 4, 'reason' => ' upgrade ']),
			actorUid: 'bob'
		);

		$this->assertSame([4, 'upgrade', 'bob', []], [$target->targetVersion, $target->reason, $target->actor, $target->mapping]);
	}

	public function testAbsentFieldsAndANonArrayMappingFallBackToDefaults(): void {
		$target = $this->services->migrationTarget(request: $this->request(params: ['mapping' => 'not-a-map']), actorUid: 'carol');

		$this->assertSame([0, '', []], [$target->targetVersion, $target->reason, $target->mapping]);
	}
}//end class
