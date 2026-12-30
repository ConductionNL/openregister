<?php

/**
 * Direct tests for small controller support classes whose public methods no test called.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ConfigPublishRequest;
use OCA\OpenRegister\Controller\Support\MagicMappedTable;
use OCA\OpenRegister\Controller\Support\ObjectsRouteScope;
use OCA\OpenRegister\Controller\Support\ObjectTarget;
use OCA\OpenRegister\Controller\Support\RenderedObjectUuids;
use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Controller\Support\ValidationWindow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Validation windows, result paging, route scope, rendered uuids, publish requests, object targets and magic mapping.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ValidationWindow::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ResultWindow::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectsRouteScope::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RenderedObjectUuids::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConfigPublishRequest::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectTarget::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\MagicMappedTable::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRequestParams::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\ConfigPublishTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ControllerSupportWindowsDirectTest extends TestCase {
	private const UUID_A = '0f8fad5b-d9cb-469f-a165-70867728950e';
	private const UUID_B = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
	private const UUID_C = 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d';

	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		return $request;
	}

	public function testAValidationWindowIsCompleteOnlyWithRegisterAndSchema(): void {
		$this->assertTrue((new ValidationWindow($this->request(['register' => 'r', 'schema' => 's'])))->isComplete());
		$this->assertFalse((new ValidationWindow($this->request(['register' => 'r'])))->isComplete());
		$this->assertFalse((new ValidationWindow($this->request(['schema' => 's'])))->isComplete());
		$this->assertFalse((new ValidationWindow($this->request([])))->isComplete());
	}

	public function testAValidationWindowReadsLimitAndOffsetAsIntegers(): void {
		$window = new ValidationWindow($this->request(['limit' => '25', 'offset' => '50']));
		$this->assertSame(25, $window->limit);
		$this->assertSame(50, $window->offset);

		$open = new ValidationWindow($this->request([]));
		$this->assertNull($open->limit);
		$this->assertSame(0, $open->offset);
	}

	public function testAResultWindowDerivesTheOffsetFromThePage(): void {
		$window = (new ResultWindow(total: 95, limit: 20, offset: 0, page: 3))->over(['a', 'b']);
		$this->assertSame(['a', 'b'], $window['results']);
		$this->assertSame(95, $window['total']);
		$this->assertSame(3, $window['page']);
		$this->assertSame(40, $window['offset']);
		$this->assertEquals(5, $window['pages']);
		$this->assertSame(20, $window['limit']);
	}

	public function testAResultWindowDerivesThePageFromTheOffset(): void {
		$window = (new ResultWindow(total: 100, limit: 10, offset: 35, page: 1))->over([]);
		$this->assertEquals(4, $window['page']);
		$this->assertSame(35, $window['offset']);
		$this->assertEquals(10, $window['pages']);
	}

	public function testAResultWindowNeverAnswersLessThanItsResultsOrAZeroLimit(): void {
		$window = (new ResultWindow(total: null, limit: 0, offset: -5, page: 0))->over(['x', 'y', 'z']);
		$this->assertSame(3, $window['total']);
		$this->assertSame(1, $window['limit']);
		$this->assertSame(0, $window['offset']);
		$this->assertSame(1, $window['page']);
		$this->assertEquals(3, $window['pages']);

		$empty = (new ResultWindow(total: 0, limit: null))->over([]);
		$this->assertSame(20, $empty['limit']);
		$this->assertEquals(1, $empty['pages']);
	}

	public function testARouteScopeNamesOneTableOnlyWithRegisterAndSchema(): void {
		$this->assertTrue((new ObjectsRouteScope(['register' => 'r', 'schema' => 's']))->namesOneTable());
		$this->assertTrue((new ObjectsRouteScope(['_register' => 'r', '_schema' => 's']))->namesOneTable());
		$this->assertFalse((new ObjectsRouteScope(['register' => 'r']))->namesOneTable());
		$this->assertFalse((new ObjectsRouteScope(['schemas' => 'a,b']))->namesOneTable());
	}

	public function testARouteScopeSpansTablesWithMoreThanOneSchemaOrRegister(): void {
		$scope = new ObjectsRouteScope(['register' => 'r', 'schemas' => ['a', 'b']]);
		$this->assertTrue($scope->spansTables());
		$this->assertSame(['r'], $scope->registers);

		$single = new ObjectsRouteScope(['register' => 'r', 'schema' => 's']);
		$this->assertFalse($single->spansTables());
		$this->assertSame(['s'], $single->schemas);
		$this->assertSame([], (new ObjectsRouteScope([]))->schemas);
	}

	public function testRenderedUuidsComeFromRelationsAndNestedProperties(): void {
		$rendered = [
			'@self' => [
				'relations' => ['owner' => self::UUID_A, 'members' => [self::UUID_B, 'not-a-uuid']],
				'object'    => [
					'id'      => self::UUID_C,
					'partner' => self::UUID_B,
					'items'   => [['ref' => self::UUID_A, 'id' => self::UUID_C], 'plain text', 42],
				],
			],
		];

		$this->assertSame(
			[self::UUID_A, self::UUID_B, self::UUID_B, self::UUID_A],
			(new RenderedObjectUuids())->inRendered($rendered)
		);
	}

	public function testRenderedUuidsReadTheTopLevelWhenThereIsNoObjectBlock(): void {
		$rendered = ['id' => self::UUID_A, '_id' => self::UUID_B, 'link' => self::UUID_C, 'count' => 3];
		$this->assertSame([self::UUID_C], (new RenderedObjectUuids())->inRendered($rendered));
	}

	public function testAPublishRequestIsIncompleteWithoutTypeRepoOrPath(): void {
		$this->assertFalse((new ConfigPublishRequest('register', new ConfigPublishTarget('o/r', 'a.json')))->isIncomplete());
		$this->assertTrue((new ConfigPublishRequest('', new ConfigPublishTarget('o/r', 'a.json')))->isIncomplete());
		$this->assertTrue((new ConfigPublishRequest('register', new ConfigPublishTarget('', 'a.json')))->isIncomplete());
		$this->assertTrue((new ConfigPublishRequest('register', new ConfigPublishTarget('o/r', '')))->isIncomplete());
	}

	public function testAnObjectTargetHoldsAnObjectOfItsRegisterAndSchema(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('getRegister')->willReturn(4);
		$service->method('getSchema')->willReturn(9);
		$target = new ObjectTarget('id-1', [], $service);

		$this->assertTrue($target->holds($this->object('4', '9')));
		$this->assertFalse($target->holds($this->object('5', '9')));
		$this->assertFalse($target->holds($this->object('4', '8')));
	}

	public function testATableIsMagicMappedWhenEnabledAndTheSchemaIsListedByIdOrSlug(): void {
		$this->assertTrue((new MagicMappedTable($this->resolved(true, ['12'], 12, 'other')))->isMapped());
		$this->assertTrue((new MagicMappedTable($this->resolved(true, ['person'], 12, 'person')))->isMapped());
		$this->assertFalse((new MagicMappedTable($this->resolved(true, ['13'], 12, 'person')))->isMapped());
		$this->assertFalse((new MagicMappedTable($this->resolved(false, ['12'], 12, 'person')))->isMapped());
		$this->assertFalse((new MagicMappedTable($this->resolved('1', ['12'], 12, 'person')))->isMapped());
	}

	public function testATableWithoutRegisterOrSchemaIsNotMagicMapped(): void {
		$resolved = $this->resolved(true, ['12'], 12, 'person');
		$this->assertFalse((new MagicMappedTable(['schemaEntity' => $resolved['schemaEntity']]))->isMapped());
		$this->assertFalse((new MagicMappedTable(['registerEntity' => $resolved['registerEntity']]))->isMapped());
		$this->assertFalse((new MagicMappedTable([]))->isMapped());
	}

	private function object(string $register, string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);
		return $object;
	}

	private function resolved(mixed $enabled, array $mapped, int $schemaId, string $slug): array {
		$register = new Register();
		$register->setConfiguration(['enableMagicMapping' => $enabled, 'magicMappingSchemas' => $mapped]);
		$schema = new Schema();
		$schema->setId($schemaId);
		$schema->setSlug($slug);
		return ['registerEntity' => $register, 'schemaEntity' => $schema];
	}
}
