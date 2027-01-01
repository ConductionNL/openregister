<?php

/**
 * Golden outcomes of SetupController's example-set actions, pinned before a refactor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SetupController;
use OCA\OpenRegister\Controller\Support\SetupControllerServices;
use OCA\OpenRegister\Kernel\Contracts\Core\DemoDataServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the status codes, bodies, adopt lists and the decided-key write of the example-set actions.
 */
#[CoversClass(\OCA\OpenRegister\Controller\SetupController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SetupControllerServices::class)]
class SetupControllerExampleSetGoldenTest extends TestCase {

	/**
	 * Recorded app-config writes, in order.
	 *
	 * @var array<int, string>
	 */
	private array $writes = [];

	/**
	 * Recorded start() calls, as `action set [adopt...]`.
	 *
	 * @var array<int, string>
	 */
	private array $starts = [];

	/**
	 * Recorded run options of each start() call.
	 *
	 * @var array<int, \OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions|null>
	 */
	private array $options = [];

	/**
	 * Build the controller over a request and a scripted example-set service.
	 *
	 * @param array<string, mixed>               $params   The request params.
	 * @param array<string, string>|null         $outcomes Outcome per set id, or null for no example-set service.
	 *
	 * @return SetupController
	 */
	private function controller(array $params, ?array $outcomes): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->writes[] = $app . ':' . $key . '=' . $value;
				return true;
			}
		);

		$exampleSets = null;
		if ($outcomes !== null) {
			$exampleSets = $this->createMock(ExampleSetAdminServiceInterface::class);
			$exampleSets->method('start')->willReturnCallback(
				function (string $action, string $set, array $adopt = [], ?\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions $options = null) use ($outcomes): array {
					$this->starts[] = trim($action . ' ' . $set . ' ' . implode(',', $adopt));
					$this->options[] = $options;
					$outcome = ($outcomes[$set] ?? 'queued');
					$run = null;
					if ($outcome !== 'unknown-set') {
						$run = ['set' => $set, 'state' => $outcome];
					}

					return ['outcome' => $outcome, 'message' => $set . ' ' . $outcome . '.', 'run' => $run];
				}
			);
		}

		$services = new SetupControllerServices(
			$appConfig,
			$this->createMock(LoggerInterface::class),
			$this->createMock(DemoDataServiceInterface::class)
		);

		return new SetupController($request, $services, $exampleSets);
	}//end controller()

	/**
	 * Without a service or without a set, the step is refused.
	 *
	 * @return void
	 */
	public function testRefusedWithoutServiceOrSet(): void {
		$refusal = [400, ['success' => false, 'message' => 'Name the example set to load.']];
		foreach ([[['set' => 'a'], null], [[], []], [['sets' => ['', 7]], []]] as [$params, $outcomes]) {
			$r = $this->controller($params, $outcomes)->runAction('load-example-set');
			$this->assertSame($refusal, [$r->getStatus(), $r->getData()]);
		}

		$this->assertSame([[], []], [$this->starts, $this->writes]);
	}

	/**
	 * Every set queued: 202, one run per set, and an install records the decision.
	 *
	 * @return void
	 */
	public function testInstallQueuesEverySetAndRecordsTheDecision(): void {
		$params = ['sets' => ['a', 'b', 'a', ''], 'adopt' => ['u1', 2, ['x']]];
		$r = $this->controller($params, [])->runAction('load-example-set');

		$this->assertSame(202, $r->getStatus());
		$this->assertSame(
			[
				'success' => true,
				'message' => 'a queued. b queued.',
				'preview' => ['a queued.', 'b queued.'],
				'runs'    => ['a' => ['set' => 'a', 'state' => 'queued'], 'b' => ['set' => 'b', 'state' => 'queued']],
				'run'     => ['set' => 'a', 'state' => 'queued'],
			],
			$r->getData()
		);
		$this->assertSame(['install a u1,2', 'install b u1,2'], $this->starts);
		$this->assertSame(['openregister:demo_data_decided=example-set'], $this->writes);
	}

	/**
	 * A dry run checks and records nothing; a single `set` is read too.
	 *
	 * @return void
	 */
	public function testDryRunChecksWithoutRecording(): void {
		$r = $this->controller(['set' => 'a', 'dryRun' => 'true'], [])->runAction('load-example-set');

		$this->assertSame(202, $r->getStatus());
		$this->assertSame(['check a'], $this->starts);
		$this->assertSame([], $this->writes);
	}

	/**
	 * The first set that is not queued decides the status; later ones still run.
	 *
	 * @return void
	 */
	public function testFirstFailureDecidesTheStatus(): void {
		$cases = [
			[['a' => 'queued', 'b' => 'busy', 'c' => 'unknown-set'], 409],
			[['a' => 'unknown-set', 'b' => 'busy'], 404],
			[['a' => 'queued', 'b' => 'unknown-action'], 400],
		];
		foreach ($cases as [$outcomes, $status]) {
			$this->starts = [];
			$this->writes = [];
			$r = $this->controller(['sets' => array_keys($outcomes)], $outcomes)->runAction('load-example-set');
			$this->assertSame($status, $r->getStatus(), json_encode($outcomes));
			$this->assertFalse($r->getData()['success']);
			$this->assertSame(count($outcomes), count($this->starts));
			$this->assertSame([], $this->writes);
		}

		$r = $this->controller(['sets' => ['a', 'b']], ['a' => 'unknown-set'])->runAction('load-example-set');
		$this->assertNull($r->getData()['run']);
	}

	/**
	 * A removal adopts no accounts and records nothing.
	 *
	 * @return void
	 */
	public function testRemovalAdoptsNothing(): void {
		$r = $this->controller(['set' => 'a', 'adopt' => ['u1']], [])->runAction('remove-example-set');

		$this->assertSame(202, $r->getStatus());
		$this->assertSame(['remove a'], $this->starts);
		$this->assertSame([], $this->writes);
	}

	/**
	 * Skipping the example-set step answers as skipping the demo data does.
	 *
	 * @return void
	 */
	public function testSkipExampleSetIsSkipDemoData(): void {
		$skipSet = $this->controller([], [])->runAction('skip-example-set');
		$writesSet = $this->writes;
		$this->writes = [];
		$skipDemo = $this->controller([], [])->runAction('skip-demo-data');

		$this->assertSame([$skipDemo->getStatus(), $skipDemo->getData()], [$skipSet->getStatus(), $skipSet->getData()]);
		$this->assertSame($this->writes, $writesSet);
	}

	/**
	 * The wizard passes the password and daily mark the config trigger passes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	public function testInstallPassesThePasswordAndDailyMark(): void {
		$params = ['sets' => ['zuiddrecht'], 'password' => 'Demo-2026!', 'daily' => 'true'];
		$this->controller($params, [])->runAction('load-example-set');

		$this->assertSame(['install zuiddrecht'], $this->starts);
		$this->assertSame('Demo-2026!', $this->options[0]->password);
		$this->assertTrue($this->options[0]->daily);
	}//end testInstallPassesThePasswordAndDailyMark()
}//end class
