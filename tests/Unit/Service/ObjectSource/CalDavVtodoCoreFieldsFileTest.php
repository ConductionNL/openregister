<?php

/**
 * The core fields CalDavVtodoObjectSourceProvider reads from caldav-vtodo-core-fields.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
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

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\CalDavVtodoObjectSourceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each core field reads its VTODO key, takes its default when the key is absent, and the
 * non-core fields come after the core ones.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\CalDavVtodoObjectSourceProvider::class)]
class CalDavVtodoCoreFieldsFileTest extends TestCase {
	private function taskData(array $task): array {
		$provider = (new ReflectionClass(CalDavVtodoObjectSourceProvider::class))->newInstanceWithoutConstructor();
		return (new ReflectionMethod(CalDavVtodoObjectSourceProvider::class, 'taskData'))->invoke($provider, $task);
	}

	public function testTheCoreFieldsAreTheSixVtodoKeys(): void {
		$fields = (new ReflectionMethod(CalDavVtodoObjectSourceProvider::class, 'coreFields'))->invoke(null);

		$this->assertSame(
			[
				'title'       => ['summary', ''],
				'description' => ['description', ''],
				'status'      => ['status', ''],
				'dueDate'     => ['due', null],
				'completed'   => ['completed', null],
				'priority'    => ['priority', null],
			],
			$fields
		);
	}

	public function testAnAbsentKeyTakesItsDefault(): void {
		$this->assertSame(
			['title' => '', 'description' => '', 'status' => '', 'dueDate' => null, 'completed' => null, 'priority' => null],
			$this->taskData([])
		);
	}

	public function testEachFieldReadsItsKeyAndNonCoreFieldsFollow(): void {
		$data = $this->taskData(
			[
				'summary'     => 'Send the minutes',
				'description' => 'Before Friday',
				'status'      => 'NEEDS-ACTION',
				'due'         => '2027-01-08',
				'completed'   => '2027-01-07',
				'priority'    => 1,
				'fields'      => ['assignee' => 'alice'],
			]
		);

		$this->assertSame(
			[
				'title'       => 'Send the minutes',
				'description' => 'Before Friday',
				'status'      => 'NEEDS-ACTION',
				'dueDate'     => '2027-01-08',
				'completed'   => '2027-01-07',
				'priority'    => 1,
				'assignee'    => 'alice',
			],
			$data
		);
	}
}
