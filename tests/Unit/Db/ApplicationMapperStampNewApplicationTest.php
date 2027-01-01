<?php

/**
 * A new application gets a UUID when it has none, and its creation and update timestamps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\ApplicationMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\ApplicationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Application::class)]
class ApplicationMapperStampNewApplicationTest extends TestCase {

	/**
	 * Stamp an application the way insert() does before it writes the row.
	 *
	 * @param Application $application The application.
	 *
	 * @return void
	 */
	private function stamp(Application $application): void {
		$mapper = $this->getMockBuilder(ApplicationMapper::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
		(new ReflectionMethod(ApplicationMapper::class, 'stampNewApplication'))->invoke($mapper, $application);
	}//end stamp()

	public function testAnApplicationWithoutAUuidGetsOneAndBothTimestamps(): void {
		$before      = new DateTime();
		$application = new Application();

		$this->stamp(application: $application);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$application->getUuid());
		$this->assertInstanceOf(DateTime::class, $application->getCreated());
		$this->assertInstanceOf(DateTime::class, $application->getUpdated());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $application->getCreated()->getTimestamp());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $application->getUpdated()->getTimestamp());
	}//end testAnApplicationWithoutAUuidGetsOneAndBothTimestamps()

	public function testAnApplicationThatHasAUuidKeepsIt(): void {
		$application = new Application();
		$application->setUuid('11111111-2222-4333-8444-555555555555');

		$this->stamp(application: $application);

		$this->assertSame('11111111-2222-4333-8444-555555555555', $application->getUuid());
		$this->assertInstanceOf(DateTime::class, $application->getCreated());
	}//end testAnApplicationThatHasAUuidKeepsIt()
}//end class
