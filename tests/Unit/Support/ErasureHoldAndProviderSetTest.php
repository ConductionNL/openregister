<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: ErasureProtectionResolver::protectionFor
 * (archival ground first, then an immutable status, and an unresolvable hold
 * counts as protected) and ProviderSet (first registration wins, resolveOr
 * falls back with a warning naming the selector and the default).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureProtectionResolver;
use OCA\OpenRegister\Service\Gdpr\Seam\ProviderFallback;
use OCA\OpenRegister\Service\Gdpr\Seam\ProviderSet;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * @covers \OCA\OpenRegister\Service\Gdpr\Erasure\ErasureProtectionResolver
 * @covers \OCA\OpenRegister\Service\Gdpr\Seam\ProviderSet
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Service\Gdpr\Seam\ProviderFallback
 */
final class ErasureHoldAndProviderSetTest extends TestCase {

	private function resolver(?array $refusal, ?string $immutable, ?LoggerInterface $logger = null): ErasureProtectionResolver {
		$guard = $this->createStub(ArchivalRetentionGuard::class);
		$guard->method('erasureRefusal')->willReturn($refusal);
		$retention = $this->createStub(RetentionServiceInterface::class);
		$retention->method('validateNotImmutable')->willReturn($immutable);

		return new ErasureProtectionResolver($guard, $retention, $logger ?? $this->createStub(LoggerInterface::class));
	}//end resolver()

	public function testNoHoldIsNoProtection(): void {
		$this->assertNull($this->resolver(null, null)->protectionFor(new ObjectEntity()));
	}//end testNoHoldIsNoProtection()

	public function testTheArchivalGroundWinsAndFillsBlanks(): void {
		$this->assertSame(
			['ground' => 'ARCHIVAL_HOLD', 'message' => 'Held.', 'basis' => '', 'action' => ''],
			$this->resolver(['ground' => 'ARCHIVAL_HOLD', 'message' => 'Held.'], 'bewaren')->protectionFor(new ObjectEntity())
		);
		$this->assertSame(
			ArchivalRetentionGuard::GROUND_UNRESOLVED,
			$this->resolver([], null)->protectionFor(new ObjectEntity())['ground']
		);
	}//end testTheArchivalGroundWinsAndFillsBlanks()

	public function testAnImmutableStatusIsProtected(): void {
		$protection = $this->resolver(null, 'overgedragen')->protectionFor(new ObjectEntity());

		$this->assertSame(ErasureBucket::GROUND_IMMUTABLE, $protection['ground']);
		$this->assertSame('Archiefwet: status overgedragen.', $protection['basis']);
	}//end testAnImmutableStatusIsProtected()

	public function testAnUnresolvableHoldCountsAsProtected(): void {
		$guard = $this->createStub(ArchivalRetentionGuard::class);
		$guard->method('erasureRefusal')->willThrowException(new RuntimeException('schema gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ErasurePreview] Could not resolve the hold on an object, counting it as protected',
			['uuid' => 'u-1', 'error' => 'schema gone']
		);
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$protection = (new ErasureProtectionResolver($guard, $this->createStub(RetentionServiceInterface::class), $logger))->protectionFor($object);

		$this->assertSame(ErasureBucket::GROUND_UNRESOLVABLE, $protection['ground']);
		$this->assertNotSame('', $protection['message']);
	}//end testAnUnresolvableHoldCountsAsProtected()

	public function testProviderSetFirstRegistrationWins(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Duplicate provider mail');
		$set   = new ProviderSet($logger, 'Duplicate provider %s');
		$first = new stdClass();

		$this->assertTrue($set->add('mail', $first));
		$this->assertFalse($set->add('mail', new stdClass()));
		$this->assertSame($first, $set->get('mail'));
		$this->assertNull($set->get('sms'));
		$this->assertSame(['mail'], $set->ids());
		$this->assertSame([$first], $set->all());

		$set->clear();
		$this->assertSame([], $set->ids());
	}//end testProviderSetFirstRegistrationWins()

	public function testResolveOrFallsBackWithAWarning(): void {
		$warnings = [];
		$logger   = $this->createStub(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$set      = new ProviderSet($logger, 'dup %s');
		$chosen   = new stdClass();
		$default  = new stdClass();
		$fallback = new ProviderFallback(default: $default, defaultId: 'local', warning: 'No provider %s, using %s');
		$set->add('remote', $chosen);
		$set->add('', new stdClass());

		$this->assertSame($chosen, $set->resolveOr('remote', $fallback));
		$this->assertSame($default, $set->resolveOr('missing', $fallback));
		$this->assertSame($default, $set->resolveOr('', $fallback));
		$this->assertSame($default, $set->resolveOr(null, $fallback));
		$this->assertSame($default, $set->resolve(null, $default, 'local', 'No provider %s, using %s'));
		$this->assertSame(
			['No provider missing, using local', 'No provider , using local', 'No provider (null), using local', 'No provider (null), using local'],
			$warnings
		);
	}//end testResolveOrFallsBackWithAWarning()
}//end class
