<?php

/**
 * Unit tests for TaskSubjectLocator over uuids that name nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Blank uuids are dropped before any search, so none is run for them.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
#[CoversClass(TaskSubjectLocator::class)]
final class TaskSubjectLocatorTailTest extends TestCase {

	public function testOnlyBlankUuidsLocateNothingWithoutSearching(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method($this->anything());

		$locator = new TaskSubjectLocator(catalog: $catalog, logger: new NullLogger());

		$this->assertSame([], $locator->locateMany(uuids: ['', '   ']));
	}//end testOnlyBlankUuidsLocateNothingWithoutSearching()
}//end class
