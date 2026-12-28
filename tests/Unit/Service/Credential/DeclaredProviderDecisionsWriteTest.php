<?php

/**
 * DeclaredProviderDecisions: a decision the object store refuses is logged and refused with 500.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use OCA\OpenRegister\Service\Credential\DeclaredProviderApprovals;
use OCA\OpenRegister\Service\Credential\DeclaredProviderDecisionRefused;
use OCA\OpenRegister\Service\Credential\DeclaredProviderDecisions;
use OCA\OpenRegister\Service\Credential\DeclaredProviderLoader;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\DeclaredProviderDecisions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DeclaredProviderDecisionRefused::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
class DeclaredProviderDecisionsWriteTest extends TestCase {

	/**
	 * A save that throws is logged naming the provider and refused with status 500.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsRefusedWith500(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->willThrowException(new RuntimeException('register missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[DeclaredProviderDecisions] the decision on "github" could not be recorded');

		$decisions = new DeclaredProviderDecisions(
			$this->createMock(DeclaredProviderLoader::class),
			$this->createMock(DeclaredProviderResolver::class),
			$this->createMock(DeclaredProviderApprovals::class),
			$this->createMock(DeclarationValidator::class),
			$objects,
			$logger
		);

		try {
			(new ReflectionMethod(DeclaredProviderDecisions::class, 'write'))->invoke($decisions, ['providerIdentifier' => 'github', 'status' => 'approved']);
			$this->fail('The failed save was swallowed');
		} catch (DeclaredProviderDecisionRefused $refused) {
			$this->assertSame(500, $refused->getStatus());
			$this->assertSame('The decision could not be recorded.', $refused->getMessage());
		}
	}//end testAFailedSaveIsRefusedWith500()
}//end class
