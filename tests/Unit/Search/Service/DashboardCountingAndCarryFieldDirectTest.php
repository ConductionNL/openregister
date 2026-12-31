<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use GraphQL\Type\Definition\CustomScalarType;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Search\Service\DashboardMappers;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Search\Service\DashboardSizes;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Search\Service\RegisterSchemaLookup;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * DashboardService::countingPairsOnce (dashboard work inside one pair-count window) and
 * TypeMapperHandler::mayCarryField (whether a caller's object type carries a property).
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 * @spec openspec/specs/graphql-api/spec.md
 */
final class DashboardCountingAndCarryFieldDirectTest extends TestCase {

	public function testDashboardWorkRunsInsideOnePairCountWindow(): void {
		$tables = $this->createMock(MagicMapper::class);
		$inWindow = false;
		$tables->expects($this->once())->method('rememberPairCounts')->willReturnCallback(static function (callable $work) use (&$inWindow): mixed {
			$inWindow = true;
			$result = $work();
			$inWindow = false;
			return $result;
		});
		$audit = $this->createMock(AuditTrailMapper::class);
		$registers = $this->createMock(RegisterMapper::class);
		$logger = $this->createMock(LoggerInterface::class);
		$service = new DashboardService(
			new DashboardMappers(new SchemaCatalog(registers: $registers, schemas: $this->createMock(SchemaMapperInterface::class), tables: $tables), $audit, $this->createMock(WebhookLogMapper::class)),
			new DashboardSizes($tables, $audit, new RegisterSchemaLookup($registers, $this->createMock(SchemaMapper::class)), $logger),
			$logger
		);

		$sawWindow = null;
		$this->assertSame(['figures' => 3], $service->countingPairsOnce(static function () use (&$inWindow, &$sawWindow): array {
			$sawWindow = $inWindow;
			return ['figures' => 3];
		}));
		$this->assertTrue($sawWindow, 'the work ran inside the window');
	}//end testDashboardWorkRunsInsideOnePairCountWindow()

	private function handler(PropertyRbacHandler $rbac): TypeMapperHandler {
		$scalars = [];
		foreach (['DateTime', 'UUID', 'Email', 'URI', 'JSON'] as $name) {
			$scalars[$name] = new CustomScalarType(['name' => $name, 'serialize' => static fn ($v) => $v]);
		}

		return new TypeMapperHandler($scalars, static fn () => null, $this->createMock(GraphQLNames::class), $rbac);
	}//end handler()

	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'naam' => ['type' => 'string'],
			'bsn' => ['type' => 'string', 'authorization' => ['read' => ['privacy']]],
		]);
		return $schema;
	}//end schema()

	public function testAnUnguardedPropertyIsAlwaysCarried(): void {
		$rbac = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$rbac->expects($this->never())->method('couldReadProperty');
		$this->assertTrue($this->handler($rbac)->mayCarryField(self::schema(), 'naam'));
	}//end testAnUnguardedPropertyIsAlwaysCarried()

	public function testAGuardedPropertyIsCarriedOnlyWhenTheCallerCouldReadItOnSomeRow(): void {
		$allowed = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$allowed->method('couldReadProperty')->willReturn(true);
		$denied = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$denied->method('couldReadProperty')->willReturn(false);
		$broken = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$broken->method('couldReadProperty')->willThrowException(new RuntimeException('rbac down'));

		$this->assertTrue($this->handler($allowed)->mayCarryField(self::schema(), 'bsn'));
		$this->assertFalse($this->handler($denied)->mayCarryField(self::schema(), 'bsn'));
		$this->assertFalse($this->handler($broken)->mayCarryField(self::schema(), 'bsn'), 'an rbac failure withholds');
	}//end testAGuardedPropertyIsCarriedOnlyWhenTheCallerCouldReadItOnSomeRow()
}//end class
