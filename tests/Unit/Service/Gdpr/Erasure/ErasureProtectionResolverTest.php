<?php

/**
 * Why an object is protected from an erasure, if it is.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureProtectionResolver;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The archival guard is asked first, then immutability; an error protects the object.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureProtectionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ErasureProtectionResolverTest extends TestCase {

	/**
	 * The archival guard.
	 *
	 * @var ArchivalRetentionGuard&MockObject
	 */
	private ArchivalRetentionGuard&MockObject $guard;

	/**
	 * The retention service.
	 *
	 * @var RetentionServiceInterface&MockObject
	 */
	private RetentionServiceInterface&MockObject $retention;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The resolver under test.
	 *
	 * @var ErasureProtectionResolver
	 */
	private ErasureProtectionResolver $resolver;

	/**
	 * Build the resolver over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->guard     = $this->createMock(ArchivalRetentionGuard::class);
		$this->retention = $this->createMock(RetentionServiceInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->resolver  = new ErasureProtectionResolver(
			archivalGuard: $this->guard,
			retention: $this->retention,
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * An object neither held nor immutable is not protected.
	 *
	 * @return void
	 */
	public function testAnUnheldObjectIsNotProtected(): void {
		$this->guard->method('erasureRefusal')->willReturn(null);
		$this->retention->method('validateNotImmutable')->willReturn(null);
		$this->logger->expects($this->never())->method('warning');

		$this->assertNull($this->resolver->protectionFor(object: $this->object()));
	}//end testAnUnheldObjectIsNotProtected()

	/**
	 * An archival refusal is returned as its four strings, and immutability is not asked.
	 *
	 * @return void
	 */
	public function testAnArchivalRefusalWins(): void {
		$this->guard->method('erasureRefusal')->willReturn(
			[
				'ground'  => ArchivalRetentionGuard::GROUND_LEGAL_HOLD,
				'message' => 'On legal hold.',
				'basis'   => 'Court order.',
				'action'  => 'Wait for release.',
			]
		);
		$this->retention->expects($this->never())->method('validateNotImmutable');

		$this->assertSame(
			[
				'ground'  => ArchivalRetentionGuard::GROUND_LEGAL_HOLD,
				'message' => 'On legal hold.',
				'basis'   => 'Court order.',
				'action'  => 'Wait for release.',
			],
			$this->resolver->protectionFor(object: $this->object())
		);
	}//end testAnArchivalRefusalWins()

	/**
	 * A refusal without fields gets the unresolved ground and empty strings.
	 *
	 * @return void
	 */
	public function testAnEmptyRefusalFallsBackToUnresolved(): void {
		$this->guard->method('erasureRefusal')->willReturn([]);

		$this->assertSame(
			['ground' => ArchivalRetentionGuard::GROUND_UNRESOLVED, 'message' => '', 'basis' => '', 'action' => ''],
			$this->resolver->protectionFor(object: $this->object())
		);
	}//end testAnEmptyRefusalFallsBackToUnresolved()

	/**
	 * An immutable archival status protects the object and names the status in the basis.
	 *
	 * @return void
	 */
	public function testAnImmutableStatusProtects(): void {
		$this->guard->method('erasureRefusal')->willReturn(null);
		$this->retention->method('validateNotImmutable')->willReturn('vernietigd');

		$protection = $this->resolver->protectionFor(object: $this->object());

		$this->assertSame(ErasureBucket::GROUND_IMMUTABLE, $protection['ground']);
		$this->assertSame('Archiefwet: status vernietigd.', $protection['basis']);
		$this->assertNotSame('', $protection['message']);
		$this->assertNotSame('', $protection['action']);
	}//end testAnImmutableStatusProtects()

	/**
	 * An error while resolving protects the object and logs a warning with its uuid.
	 *
	 * @return void
	 */
	public function testAnErrorProtectsAndIsLogged(): void {
		$this->guard->method('erasureRefusal')->willThrowException(new RuntimeException('schema gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			['uuid' => 'obj-1', 'error' => 'schema gone']
		);

		$protection = $this->resolver->protectionFor(object: $this->object());

		$this->assertSame(ErasureBucket::GROUND_UNRESOLVABLE, $protection['ground']);
		$this->assertSame(['ground', 'message', 'basis', 'action'], array_keys($protection));
	}//end testAnErrorProtectsAndIsLogged()

	/**
	 * An error from the immutability check protects the object too.
	 *
	 * @return void
	 */
	public function testAnImmutabilityErrorProtects(): void {
		$this->guard->method('erasureRefusal')->willReturn(null);
		$this->retention->method('validateNotImmutable')->willThrowException(new RuntimeException('db down'));

		$protection = $this->resolver->protectionFor(object: $this->object());

		$this->assertSame(ErasureBucket::GROUND_UNRESOLVABLE, $protection['ground']);
	}//end testAnImmutabilityErrorProtects()

	/**
	 * An object with a uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return $object;
	}//end object()
}//end class
