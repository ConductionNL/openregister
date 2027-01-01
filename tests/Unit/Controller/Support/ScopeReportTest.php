<?php

/**
 * Unit test for ScopeReport.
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

use OCA\OpenRegister\Controller\Support\ScopeActions;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Controller\Support\ScopeCatalogue;
use OCA\OpenRegister\Controller\Support\ScopeReport;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The scope entries the discovery endpoint answers with.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ScopeReport::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ScopeActions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ScopeCaller::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ScopeCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ScopeReportTest extends TestCase {
	private function register(string $slug, array $schemaIds): Register {
		$register = new Register();
		$register->setSlug($slug);
		$register->setSchemas($schemaIds);
		return $register;
	}

	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}

	/**
	 * @param array<int, Register>                   $registers What the register lookup answers.
	 * @param array<int, Schema>                     $schemas   What the schema lookup answers.
	 * @param callable(PermissionAsk): bool          $grants    The RBAC chain's verdict per ask.
	 * @param SchemaMapperInterface|null             $schemaMapper A schema mapper to use instead.
	 *
	 * @return ScopeReport The report under test.
	 */
	private function report(array $registers, array $schemas, callable $grants, ?SchemaMapperInterface $schemaMapper = null): ScopeReport {
		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		$registerMapper->method('findAll')->willReturn($registers);
		if ($schemaMapper === null) {
			$schemaMapper = $this->createMock(SchemaMapperInterface::class);
			$schemaMapper->method('findAll')->willReturn($schemas);
		}
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->method('hasPermission')->willReturnCallback(static fn (PermissionAsk $ask): bool => $grants($ask));
		$handler->method('provenanceFor')->willReturn(['read' => ['granted' => true, 'source' => 'schema']]);

		return new ScopeReport(new ScopeCatalogue($registerMapper, $schemaMapper), new ScopeActions($handler));
	}

	public function testAPairTheCallerHoldsAnActionOnIsReportedWithItsActionsAndProvenance(): void {
		$report = $this->report(
			[$this->register('zaken', [7])],
			[$this->schema(7, 'zaak')],
			static fn (PermissionAsk $ask): bool => $ask->action === 'read'
		);

		$this->assertSame(
			[
				[
					'register'   => 'zaken',
					'schema'     => 'zaak',
					'actions'    => ['read'],
					'provenance' => ['read' => ['granted' => true, 'source' => 'schema']],
				],
			],
			$report->scopes(['register' => null, 'schema' => null], new ScopeCaller('alice', false))
		);
	}

	public function testASchemaOutsideTheRegisterIsNotPaired(): void {
		$report = $this->report(
			[$this->register('zaken', [7]), $this->register('klanten', [8])],
			[$this->schema(7, 'zaak'), $this->schema(8, 'klant')],
			static fn (PermissionAsk $ask): bool => true
		);

		$pairs = array_map(
			static fn (array $scope): string => $scope['register'].'/'.$scope['schema'],
			$report->scopes(['register' => null, 'schema' => null], new ScopeCaller('alice', false))
		);

		$this->assertSame(['zaken/zaak', 'klanten/klant'], $pairs);
	}

	public function testAPairWithNothingHeldIsLeftOut(): void {
		$report = $this->report(
			[$this->register('zaken', [7, 8])],
			[$this->schema(7, 'zaak'), $this->schema(8, 'geheim')],
			static fn (PermissionAsk $ask): bool => $ask->schema->getSlug() === 'zaak'
		);

		$scopes = $report->scopes(['register' => null, 'schema' => null], new ScopeCaller('alice', false));

		$this->assertCount(1, $scopes);
		$this->assertSame('zaak', $scopes[0]['schema']);
		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], $scopes[0]['actions']);
	}

	public function testAnAdministratorHoldsEveryPairInTheRegister(): void {
		$report = $this->report(
			[$this->register('zaken', [7])],
			[$this->schema(7, 'zaak')],
			static fn (PermissionAsk $ask): bool => false
		);

		$scopes = $report->scopes(['register' => null, 'schema' => null], new ScopeCaller('root', true));

		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], $scopes[0]['actions']);
		$this->assertSame('admin', $scopes[0]['provenance']['delete']['source']);
	}

	public function testNoRegistersMeansNoScopes(): void {
		$report = $this->report([], [$this->schema(7, 'zaak')], static fn (PermissionAsk $ask): bool => true);

		$this->assertSame([], $report->scopes(['register' => null, 'schema' => null], new ScopeCaller('alice', false)));
	}

	public function testASchemaIsLookedUpByIdUuidOrSlug(): void {
		$zaak   = $this->schema(7, 'zaak');
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			static function (int|string $id) use ($zaak): Schema {
				if ($id === 'zaak') {
					return $zaak;
				}
				throw new DoesNotExistException('none');
			}
		);
		$report = $this->report([], [], static fn (PermissionAsk $ask): bool => true, $mapper);

		$this->assertSame($zaak, $report->schema('zaak'));
		$this->assertNull($report->schema('missing'));
	}

	public function testTheActionVocabularyIsTheSpecsFive(): void {
		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], ScopeReport::ACTIONS);
	}
}
