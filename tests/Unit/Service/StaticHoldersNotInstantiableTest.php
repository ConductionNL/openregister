<?php

/**
 * Static scope holders and constant holders cannot be instantiated; the translation stores carry what they get.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\UnifiedSearchProviders;
use OCA\OpenRegister\Kernel\Context\OrganisationContext;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\OpenRegister\Kernel\Context\SystemOperationContext;
use OCA\OpenRegister\Service\TranslationStores;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @covers \OCA\OpenRegister\Kernel\Context\OrganisationContext
 * @covers \OCA\OpenRegister\Service\ReadOnlyStamp
 * @covers \OCA\OpenRegister\Kernel\Context\SystemOperationContext
 * @covers \OCA\OpenRegister\Kernel\Contracts\Search\UnifiedSearchProviders
 * @covers \OCA\OpenRegister\Service\TranslationStores
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
final class StaticHoldersNotInstantiableTest extends TestCase {

	/**
	 * The holders whose state is static or constant only.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function holders(): array {
		return [
			'organisation context'     => [OrganisationContext::class],
			'read-only stamp'          => [ReadOnlyStamp::class],
			'system operation context' => [SystemOperationContext::class],
			'unified search providers' => [UnifiedSearchProviders::class],
		];
	}//end holders()

	/**
	 * The constructor is private and does nothing: `new` is refused, and running it leaves no state behind.
	 *
	 * @param class-string $class The holder.
	 *
	 * @return void
	 */
	#[DataProvider('holders')]
	public function testTheHolderCannotBeInstantiated(string $class): void {
		$reflection  = new ReflectionClass($class);
		$constructor = $reflection->getConstructor();

		$this->assertNotNull($constructor);
		$this->assertTrue($constructor->isPrivate(), $class . ' has a private constructor');
		$this->assertFalse($reflection->isInstantiable());
		$this->assertSame([], $constructor->getParameters());

		$instance = $reflection->newInstanceWithoutConstructor();
		$before   = get_object_vars($instance);
		$constructor->invoke($instance);
		$this->assertSame($before, get_object_vars($instance));
	}//end testTheHolderCannotBeInstantiated()

	/**
	 * The translation stores hand back the mapper and the reader they were built with.
	 *
	 * @return void
	 */
	public function testTranslationStoresCarryTheirCollaborators(): void {
		$mapper = $this->createMock(TranslationMapperInterface::class);
		$reader = $this->createMock(ObjectReaderInterface::class);

		$stores = new TranslationStores(translationMapper: $mapper, objectReader: $reader);

		$this->assertSame($mapper, $stores->translationMapper);
		$this->assertSame($reader, $stores->objectReader);
	}//end testTranslationStoresCarryTheirCollaborators()
}//end class
