<?php

/**
 * The schema list narrowed to one linked type (`?linkedType=`).
 *
 * The Mail panel asks the list for the schemas linked to mail instead of reading
 * every schema in full on every Mail page; the page parameters apply to the
 * matching schemas.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-the-mail-panel-reads-only-the-schemas-linked-to-mail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\SchemaService;
use OCA\OpenRegister\Files\Service\UploadService;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class SchemasControllerLinkedTypeListTest extends TestCase {

	/**
	 * The arguments each SchemaMapper::findAll call received.
	 *
	 * @var list<array<int|string, mixed>>
	 */
	private array $findAllCalls = [];

	/**
	 * The arguments each SchemaMapper::findAllWithConfigurationKey call received.
	 *
	 * @var list<array<int|string, mixed>>
	 */
	private array $keyCalls = [];

	/**
	 * A schema with the given linked types.
	 *
	 * @param int               $id          The id.
	 * @param list<string>|null $linkedTypes The linked types, or null for no configuration.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id, ?array $linkedTypes): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('s' . $id);
		$schema->setTitle('Schema ' . $id);
		if ($linkedTypes !== null) {
			$schema->setConfiguration(['linkedTypes' => $linkedTypes]);
		}

		return $schema;
	}

	/**
	 * The ids the list answers for the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return list<int> The ids.
	 */
	private function listedIds(array $params): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		$all = [
			$this->schema(1, ['mail']),
			$this->schema(2, ['file']),
			$this->schema(3, ['file', 'mail']),
			$this->schema(4, null),
			$this->schema(5, ['mail']),
		];
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willReturnCallback(function (...$args) use ($all) {
			$this->findAllCalls[] = $args;
			return $all;
		});
		$mapper->method('findAllWithConfigurationKey')->willReturnCallback(function (...$args) use ($all) {
			$this->keyCalls[] = $args;
			return array_values(array_filter($all, static fn (Schema $schema): bool => $schema->getConfiguration() !== null));
		});
		$mapper->method('findAllExtendedBy')->willReturn([]);

		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($session);

		$controller = SchemasControllerFactory::create(
			$request,
			$this->createMock(IAppConfig::class),
			$mapper,
			$this->createMock(RegisterMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(UploadService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(SchemaCacheHandler::class),
			$this->createMock(FacetResultCacheClearer::class),
			$this->createMock(SchemaService::class),
			$this->createMock(LoggerInterface::class),
			$container,
			$this->createMock(SchemaVersioningService::class)
		);

		$response = $controller->index();
		$this->assertSame(200, $response->getStatus());

		return array_map(static fn (array $schema): int => (int)$schema['id'], $response->getData()['results']);
	}

	public function testOnlyTheSchemasLinkedToTheTypeAreAnswered(): void {
		$this->assertSame([1, 3, 5], $this->listedIds(['linkedType' => 'mail']));
	}

	public function testOnlyTheSchemasDeclaringLinkedTypesAreRead(): void {
		$this->listedIds(['linkedType' => 'mail']);
		$this->assertSame([['linkedTypes', false]], array_map('array_values', $this->keyCalls));
		$this->assertSame([], $this->findAllCalls);
	}

	public function testThePageAppliesToTheMatchingSchemas(): void {
		$this->assertSame([3], $this->listedIds(['linkedType' => 'mail', '_limit' => '1', '_page' => '2']));
	}

	public function testColumnFiltersKeepTheGeneralListUnpaged(): void {
		$this->assertSame([1, 3, 5], $this->listedIds(['linkedType' => 'mail', 'filters' => ['title' => 'x'], '_limit' => '5']));
		$this->assertSame([], $this->keyCalls);
		$this->assertNull($this->findAllCalls[0]['limit'] ?? $this->findAllCalls[0][0] ?? null);
		$this->assertNull($this->findAllCalls[0]['offset'] ?? $this->findAllCalls[0][1] ?? null);
		$this->assertSame(['title' => 'x'], $this->findAllCalls[0]['filters'] ?? $this->findAllCalls[0][2] ?? null);
	}

	public function testAnOffsetPastTheMatchesAnswersNothing(): void {
		$this->assertSame([], $this->listedIds(['linkedType' => 'mail', '_offset' => '9']));
	}

	public function testATypeNoSchemaListsAnswersNothing(): void {
		$this->assertSame([], $this->listedIds(['linkedType' => 'calendar']));
	}

	public function testWithoutTheParameterEverySchemaIsAnsweredAsBefore(): void {
		$this->assertSame([1, 2, 3, 4, 5], $this->listedIds(['_limit' => '500', '_page' => '1']));
		$this->assertSame(500, $this->findAllCalls[0]['limit'] ?? $this->findAllCalls[0][0] ?? null);
	}

	public function testAnEmptyOrNonStringValueIsIgnored(): void {
		$this->assertSame([1, 2, 3, 4, 5], $this->listedIds(['linkedType' => '']));
		$this->assertSame([1, 2, 3, 4, 5], $this->listedIds(['linkedType' => ['mail']]));
	}
}
