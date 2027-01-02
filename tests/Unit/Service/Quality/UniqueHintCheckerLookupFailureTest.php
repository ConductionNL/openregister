<?php

/**
 * UniqueHintChecker: a uniqueness lookup that fails answers no holders and is logged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UniqueHintAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Quality\UniqueHintChecker;
use OCA\OpenRegister\Service\Quality\UniqueHintLookup;
use OCA\OpenRegister\Service\Quality\UniqueHintWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Quality\UniqueHintChecker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintWarnings::class)]
final class UniqueHintCheckerLookupFailureTest extends TestCase {

	/**
	 * The lookup's query is register, schema and value; when it throws, no holders and a warning.
	 *
	 * @return void
	 */
	public function testAFailedLookupAnswersNoHolders(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 2, 'schema' => 5, 'bsn' => '123'], 'limit' => 1000], false, false)
			->willThrowException(new RuntimeException('db gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[UniqueHintChecker] uniqueness lookup failed: db gone');

		$checker = new UniqueHintChecker(
			$objects,
			$this->createMock(UniqueHintAnnotationValidatorInterface::class),
			new UniqueHintWarnings(),
			$logger
		);

		$holders = (new \ReflectionMethod(UniqueHintChecker::class, 'holdersOf'))
			->invoke($checker, new UniqueHintLookup(property: 'bsn', value: '123', register: 2, schema: 5), false);

		$this->assertSame([], $holders);
	}//end testAFailedLookupAnswersNoHolders()
}//end class
