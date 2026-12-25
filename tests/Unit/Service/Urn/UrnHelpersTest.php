<?php

/**
 * The helpers UrnService delegates to: the quiet catalog lookups and the instance slug.
 *
 * A lookup runs without RBAC or multitenancy, so a miss and a failure must both
 * yield null, and only the failure is logged.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Urn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Urn;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Urn\UrnCatalogLookup;
use OCA\OpenRegister\Service\Urn\UrnInstanceSlug;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/urn-resource-addressing/spec.md
 */
class UrnHelpersTest extends TestCase {

	private function lookup(LoggerInterface $logger): UrnCatalogLookup {
		$register = new Register();
		$register->setSlug('decidesk');
		$schema = new Schema();
		$schema->setSlug('meeting');

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(static function (string|int $id) use ($register): Register {
			return match ((string)$id) {
				'decidesk' => $register,
				'broken' => throw new RuntimeException('db down'),
				default => throw new DoesNotExistException('no register'),
			};
		});
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(static function (string|int $id) use ($schema): Schema {
			return match ((string)$id) {
				'meeting' => $schema,
				default => throw new DoesNotExistException('no schema'),
			};
		});

		return new UrnCatalogLookup(
			catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
			logger: $logger
		);
	}

	public function testAKnownRegisterAndSchemaAreFound(): void {
		$lookup = $this->lookup($this->createMock(LoggerInterface::class));

		$this->assertSame('decidesk', $lookup->register(ref: 'decidesk')?->getSlug());
		$this->assertSame('meeting', $lookup->schema(ref: 'meeting')?->getSlug());
	}

	public function testAMissIsNullAndNotLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');
		$lookup = $this->lookup($logger);

		$this->assertNull($lookup->register(ref: 'unknown'));
		$this->assertNull($lookup->schema(ref: 'unknown'));
	}

	public function testAFailedLookupIsNullAndLoggedAtDebug(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('[UrnService] register lookup failed for "broken": db down');

		$this->assertNull($this->lookup($logger)->register(ref: 'broken'));
	}

	private function slug(string $configured, string $baseUrl): string {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($configured);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn($baseUrl);

		return (new UrnInstanceSlug(appConfig: $config, urlGenerator: $urls))->slug();
	}

	public function testTheOperatorOverrideWinsAndIsSanitised(): void {
		$this->assertSame('gemeente-utrecht', $this->slug(configured: 'Gemeente Utrecht!', baseUrl: 'https://nc.example.org/'));
	}

	public function testWithoutAnOverrideTheBaseUrlHostIsUsed(): void {
		$this->assertSame('nc-example-org', $this->slug(configured: '', baseUrl: 'https://nc.example.org/'));
	}

	public function testWithoutAHostTheSlugIsLocalhost(): void {
		$this->assertSame('localhost', $this->slug(configured: '', baseUrl: '/'));
	}
}//end class
