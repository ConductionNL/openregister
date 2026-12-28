<?php

/**
 * RegisterSlugResolver warns when one slug is carried by more than one register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Contract\RegisterSlugResolution;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\RegisterSlugResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\RegisterSlugResolver::class)]
#[UsesClass(\OCA\OpenRegister\Contract\RegisterSlugResolution::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterSlugProbe::class)]
final class RegisterSlugResolverSharedSlugTest extends TestCase {

	/**
	 * A slug on two registers still resolves, and the duplicate is logged with both ids.
	 *
	 * @return void
	 */
	public function testASharedSlugIsWarnedAboutAndStillResolves(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findIdsBySlugs')->willReturn(['zaken' => ['3', '8']]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[RegisterSlugResolver] More than one register carries the same slug', ['slug' => 'zaken', 'ids' => ['3', '8']]);

		$resolution = (new RegisterSlugResolver($registers, $logger))->resolve('zaken');

		$this->assertSame(RegisterSlugResolution::RESOLVED, $resolution->state);
		$this->assertSame('zaken', $resolution->slug);
	}//end testASharedSlugIsWarnedAboutAndStillResolves()
}//end class
