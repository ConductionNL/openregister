<?php

/**
 * Unit tests for the per-register audit retention.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Audit\RegisterAuditRetention;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A register's audit retention is a floor of at least ten years under every finite expiry.
 */
#[CoversClass(RegisterAuditRetention::class)]
#[CoversClass(AuditRetentionResolver::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class RegisterAuditRetentionTest extends TestCase {

	/**
	 * A register without the key sets no retention.
	 *
	 * @return void
	 */
	public function testARegisterWithoutTheKeySetsNone(): void {
		$this->assertNull(RegisterAuditRetention::periodOf(configuration: []));
		$this->assertNull(RegisterAuditRetention::periodOf(configuration: ['auditRetention' => '']));
	}//end testARegisterWithoutTheKeySetsNone()

	/**
	 * A period of ten years or more is kept as it is.
	 *
	 * @return void
	 */
	public function testAPeriodOfTenYearsOrMoreIsKept(): void {
		$this->assertSame('P20Y', RegisterAuditRetention::periodOf(configuration: ['auditRetention' => 'P20Y']));
		$this->assertSame('P10Y', RegisterAuditRetention::periodOf(configuration: ['auditRetention' => 'P10Y']));
	}//end testAPeriodOfTenYearsOrMoreIsKept()

	/**
	 * A shorter or unreadable period counts as the ten-year minimum.
	 *
	 * @return void
	 */
	public function testAShorterOrUnreadablePeriodCountsAsTheMinimum(): void {
		$this->assertSame('P10Y', RegisterAuditRetention::periodOf(configuration: ['auditRetention' => 'P5Y']));
		$this->assertSame('P10Y', RegisterAuditRetention::periodOf(configuration: ['auditRetention' => 'twenty years']));
		$this->assertSame('P10Y', RegisterAuditRetention::periodOf(configuration: ['auditRetention' => 20]));
	}//end testAShorterOrUnreadablePeriodCountsAsTheMinimum()

	/**
	 * An earlier finite expiry is pushed out to creation plus the register's period.
	 *
	 * @return void
	 */
	public function testAnEarlierExpiryIsPushedOutToTheRegistersPeriod(): void {
		$created = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
		$result = RegisterAuditRetention::apply(
			resolved: ['expires' => new DateTimeImmutable('2027-01-01T00:00:00+00:00'), 'source' => 'schema.archive.defaultBewaartermijn'],
			period: 'P20Y',
			createdAt: $created
		);

		$this->assertEquals(new DateTimeImmutable('2046-01-01T00:00:00+00:00'), $result['expires']);
		$this->assertSame('register.auditRetention', $result['source']);
	}//end testAnEarlierExpiryIsPushedOutToTheRegistersPeriod()

	/**
	 * A later expiry, an indefinite one, and a register without a period are left as they are.
	 *
	 * @return void
	 */
	public function testALaterIndefiniteOrUnsetCaseIsLeftAlone(): void {
		$created = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
		$later = ['expires' => new DateTimeImmutable('2060-01-01T00:00:00+00:00'), 'source' => 'object.bewaartermijn'];
		$indefinite = ['expires' => null, 'source' => 'no-retention-policy:indefinite'];
		$early = ['expires' => new DateTimeImmutable('2027-01-01T00:00:00+00:00'), 'source' => 'object.bewaartermijn'];

		$this->assertSame($later, RegisterAuditRetention::apply(resolved: $later, period: 'P20Y', createdAt: $created));
		$this->assertSame($indefinite, RegisterAuditRetention::apply(resolved: $indefinite, period: 'P20Y', createdAt: $created));
		$this->assertSame($early, RegisterAuditRetention::apply(resolved: $early, period: null, createdAt: $created));
	}//end testALaterIndefiniteOrUnsetCaseIsLeftAlone()

	/**
	 * Configure retention period: a register asking 20 years keeps a one-year schema's audit rows 20 years.
	 *
	 * @return void
	 */
	public function testConfigureRetentionPeriod(): void {
		$created = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
		$resolved = $this->resolver(registerConfiguration: ['auditRetention' => 'P20Y'])
			->resolve(object: $this->object(), createdAt: $created);

		$this->assertEquals(new DateTimeImmutable('2046-01-01T00:00:00+00:00'), $resolved['expires']);
		$this->assertSame('register.auditRetention', $resolved['source']);
	}//end testConfigureRetentionPeriod()

	/**
	 * Without a register retention the schema's own expiry stands.
	 *
	 * @return void
	 */
	public function testWithoutARegisterRetentionTheSchemaExpiryStands(): void {
		$created = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
		$resolved = $this->resolver(registerConfiguration: [])
			->resolve(object: $this->object(), createdAt: $created);

		$this->assertEquals(new DateTimeImmutable('2027-01-01T00:00:00+00:00'), $resolved['expires']);
		$this->assertSame('schema.archive.defaultBewaartermijn', $resolved['source']);
	}//end testWithoutARegisterRetentionTheSchemaExpiryStands()

	/**
	 * A resolver whose schema keeps records one year and whose register has the given configuration.
	 *
	 * @param array<string, mixed> $registerConfiguration The register's configuration.
	 *
	 * @return AuditRetentionResolver
	 */
	private function resolver(array $registerConfiguration): AuditRetentionResolver {
		$schema = new Schema();
		$schema->setArchive(['defaultBewaartermijn' => 'P1Y']);
		$register = new Register();
		$register->setConfiguration($registerConfiguration);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $class): object => match ($class) {
				SchemaMapperInterface::class => $schemas,
				RegisterMapperInterface::class => $registers,
			}
		);

		return new AuditRetentionResolver($container, new NullLogger());
	}//end resolver()

	/**
	 * An object in register 1 and schema 2 with no retention of its own.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-archive');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setRetention([]);

		return $object;
	}//end object()
}//end class
