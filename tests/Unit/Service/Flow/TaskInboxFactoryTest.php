<?php

/**
 * TaskInboxFactoryTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Db\TaskBlockerMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Flow\TaskInboxFactory;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use OCA\OpenRegister\Service\Task\TaskVerbList;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The task inbox is built with every collaborator it reads from, none left to the autowirer.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
final class TaskInboxFactoryTest extends TestCase {

	public function testTheInboxIsBuiltFromTheContainerWithEveryCollaborator(): void {
		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id) use (&$asked): object {
			$asked[] = $id;
			return $this->createMock($id);
		});

		$this->assertInstanceOf(TaskInboxService::class, (new TaskInboxFactory())($container));

		$expected = [
			TaskMapperInterface::class,
			LoggerInterface::class,
			ObjectReaderInterface::class,
			PortalTaskDeliveryMapper::class,
			TaskSubjectLocator::class,
			TaskBlockerMapperInterface::class,
			TaskVerbList::class,
			TaskSubstitution::class,
		];
		sort($expected);
		sort($asked);
		$this->assertSame($expected, $asked);
	}
}
