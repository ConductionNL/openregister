<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seed import reaches the slug handler and the object mapper through two Kernel
 * contracts. This pins that the real classes still answer to them and that the contracts
 * declare the calls the seed slug rules make, so a rename on either side fails here and
 * not at run time.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\SeedSlugRoutingInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\SeedSlugRoutingInterface::class)]
final class ObjectSlugSeedContractTest extends TestCase {

	public function testTheSlugHandlerAnswersToTheSeedContract(): void {
		$this->assertTrue(is_subclass_of(ObjectSlugHandler::class, ObjectSlugSeedInterface::class));
	}

	public function testTheSeedContractDeclaresEverySlugCallTheSeedRulesMake(): void {
		$methods = array_map(
			static fn ($method): string => $method->getName(),
			(new ReflectionClass(ObjectSlugSeedInterface::class))->getMethods()
		);
		sort($methods);

		$this->assertSame(['applyOnSeed', 'candidate', 'clientCandidate', 'isManaged', 'isSuffixOf', 'withSuffix'], $methods);
	}

	public function testTheMapperAnswersToTheSeedRoutingContractWithFindAndSlugPrefixLookup(): void {
		$this->assertTrue(is_subclass_of(MagicMapperInterface::class, SeedSlugRoutingInterface::class));

		$routing = new ReflectionClass(SeedSlugRoutingInterface::class);
		$this->assertTrue($routing->hasMethod('find'));
		$this->assertTrue($routing->hasMethod('findSlugsByPrefix'));
	}
}
