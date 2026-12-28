<?php

/**
 * A thousand due alerts walk through the bounded sweep, each exactly once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-alert-sweep-is-bounded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\OpenRegister\BackgroundJob\Support\ViewAlertSweepPlatform;
use OCA\OpenRegister\BackgroundJob\Support\ViewAlertSweepSources;
use OCA\OpenRegister\BackgroundJob\ViewAlertSweepJob;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\View\ViewObjectQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Five passes over 1,000 due views with the job's cap of 200.
 *
 * The mapper double answers findWithAlerts() the way ViewMapper's query does:
 * views with an alert, least recently evaluated first (never evaluated before
 * any evaluated one), at most $limit of them. That order is the watermark; the
 * job's part, asserted here, is to ask for no more than its cap and to stamp
 * every view it evaluates so the next pass moves on.
 */
class ViewAlertSweepThousandViewsTest extends TestCase {

	/**
	 * Every view in the store.
	 *
	 * @var array<int, View>
	 */
	private array $store = [];

	/**
	 * Evaluations per view uuid (one stored decision = one evaluation).
	 *
	 * @var array<string, int>
	 */
	private array $evaluations = [];

	/**
	 * The limit each pass asked for, and how many views it evaluated.
	 *
	 * @var array<int, array{limit: int, evaluated: int}>
	 */
	private array $passes = [];

	/**
	 * Build the job over the in-memory store.
	 *
	 * @return ViewAlertSweepJob
	 */
	private function job(): ViewAlertSweepJob {
		$views = $this->createMock(ViewMapper::class);
		$views->method('findWithAlerts')->willReturnCallback(
			function (int $limit): array {
				$this->passes[] = ['limit' => $limit, 'evaluated' => 0];
				$due = $this->store;
				usort(
					$due,
					static fn (View $a, View $b): int => [$a->getAlertEvaluatedAt()?->getTimestamp() ?? -1, $a->getId()]
						<=> [$b->getAlertEvaluatedAt()?->getTimestamp() ?? -1, $b->getId()]
				);

				return array_slice($due, 0, $limit);
			}
		);
		$views->method('update')->willReturnCallback(
			function (View $view): View {
				$uuid = (string)$view->getUuid();
				$this->evaluations[$uuid] = ($this->evaluations[$uuid] ?? 0) + 1;
				$this->passes[array_key_last($this->passes)]['evaluated']++;

				return $view;
			}
		);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('countSearchObjects')->willReturn(3);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->createMock(IUser::class));

		return new ViewAlertSweepJob(
			$this->createMock(ITimeFactory::class),
			new ViewAlertSweepSources($views, $objects, new ViewObjectQuery()),
			new ViewAlertSweepPlatform($users, $this->createMock(IEventDispatcher::class), new NullLogger()),
			new ViewAlertDeclarations()
		);
	}//end job()

	/**
	 * Given 1,000 views with alerts due at once and a cap of 200, five passes
	 * evaluate every view exactly once and no pass exceeds the cap.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-thousand-views-do-not-stall-the-pass
	 */
	public function testAThousandViewsDoNotStallThePass(): void {
		for ($i = 1; $i <= 1000; $i++) {
			$view = new View();
			$view->setId($i);
			$view->setUuid('view-'.$i);
			$view->setOwner('anna');
			$view->setQuery(['_register' => 3, '_schema' => 5]);
			$view->setAlert(['operator' => 'gte', 'threshold' => 20, 'recipients' => ['teamlead'], 'every' => 900]);
			$this->store[] = $view;
		}

		$job = $this->job();
		$run = new \ReflectionMethod(ViewAlertSweepJob::class, 'run');
		$run->setAccessible(true);
		for ($pass = 0; $pass < 5; $pass++) {
			$run->invoke($job, null);
		}

		$this->assertSame(200, ViewAlertSweepJob::BATCH);
		$this->assertCount(5, $this->passes);
		foreach ($this->passes as $n => $pass) {
			$this->assertSame(ViewAlertSweepJob::BATCH, $pass['limit'], 'pass '.$n.' asks for the cap');
			$this->assertSame(200, $pass['evaluated'], 'pass '.$n.' evaluates a full batch and no more');
		}

		$this->assertCount(1000, $this->evaluations, 'every view was evaluated');
		$this->assertSame([1], array_values(array_unique($this->evaluations)), 'and none twice');
		foreach ($this->store as $view) {
			$this->assertInstanceOf(DateTime::class, $view->getAlertEvaluatedAt());
		}
	}//end testAThousandViewsDoNotStallThePass()
}//end class
