<?php

/**
 * Unit tests for the GraphQL request and service bundles: each holds what it was given.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLAccessServices;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLErrorFormatter;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLRequest;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLSchemaServices;
use OCA\OpenRegister\Search\Service\GraphQL\QueryComplexityAnalyzer;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\GraphQL\GraphQLRequest
 * @covers \OCA\OpenRegister\Search\Service\GraphQL\GraphQLSchemaServices
 * @covers \OCA\OpenRegister\Search\Service\GraphQL\GraphQLAccessServices
 */
class GraphQLValueObjectsTest extends TestCase {

	public function testARequestDefaultsToNoVariablesAndNoOperationName(): void {
		$plain = new GraphQLRequest('{ zaken { id } }');
		$named = new GraphQLRequest('query Z($id: ID!) { zaak(id: $id) { id } }', ['id' => 'z-1'], 'Z');

		$this->assertSame(['{ zaken { id } }', null, null], [$plain->query, $plain->variables, $plain->operationName]);
		$this->assertSame([['id' => 'z-1'], 'Z'], [$named->variables, $named->operationName]);
	}

	public function testTheSchemaServicesHoldTheirCollaborators(): void {
		$generator  = $this->createMock(SchemaGenerator::class);
		$resolver   = $this->createMock(GraphQLResolver::class);
		$complexity = $this->createMock(QueryComplexityAnalyzer::class);
		$formatter  = new GraphQLErrorFormatter();

		$services = new GraphQLSchemaServices($generator, $resolver, $complexity, $formatter);

		$this->assertSame(
			[$generator, $resolver, $complexity, $formatter],
			[$services->schemaGenerator, $services->resolver, $services->complexityAnalyzer, $services->errorFormatter]
		);
	}

	public function testTheAccessServicesHoldTheirCollaborators(): void {
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$rbac        = $this->createMock(PropertyRbacHandlerInterface::class);
		$audit       = $this->createMock(AuditTrailMapperInterface::class);

		$services = new GraphQLAccessServices($permissions, $rbac, $audit);

		$this->assertSame([$permissions, $rbac, $audit], [$services->permissionHandler, $services->propertyRbac, $services->auditTrailMapper]);
	}
}
