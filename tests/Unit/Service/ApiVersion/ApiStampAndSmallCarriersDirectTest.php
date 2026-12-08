<?php

/**
 * Direct tests for public methods no unit test called by name: ApiContractService::stamp,
 * NativeAggregationQuery::quoted, LiveDescriptor::of, PublishedDigestProbes::probes and UniqueHintScope::lookup.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ApiVersion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ApiVersion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationQuery;
use OCA\OpenRegister\Service\ApiVersion\ApiContractService;
use OCA\OpenRegister\Service\ApiVersion\ApiVersion;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\Operations\PublishedDigestProbes;
use OCA\OpenRegister\Service\Quality\UniqueHintScope;
use OCA\OpenRegister\Service\ShippedBaseline\LiveDescriptor;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

final class ApiStampAndSmallCarriersDirectTest extends TestCase {

	public function testAStampPublishesTheVersionWithItsDeprecationAndRequestHeader(): void {
		$service = new ApiContractService($this->createMock(OasService::class));

		$current = $service->stamp(ApiVersion::fromArray(['id' => '2', 'status' => 'supported', 'description' => 'Second']));
		$this->assertSame(
			['version' => '2', 'status' => 'supported', 'description' => 'Second', 'deprecated' => false, 'versionHeader' => 'API-Version'],
			$current
		);

		$declared = ['id' => '1', 'status' => 'deprecated', 'deprecatedOn' => '2026-01-01', 'sunset' => '2027-01-01', 'successor' => '2'];
		$old      = $service->stamp(ApiVersion::fromArray($declared));
		$this->assertTrue($old['deprecated']);
		$this->assertSame('2', $old['successor']);
		$this->assertSame('API-Version', $old['versionHeader']);
	}

	public function testQuotedWrapsAColumnInThePlatformQuote(): void {
		$this->assertSame('"total"', (new NativeAggregationQuery('postgres', '"', 'objects', 'sum'))->quoted('total'));
		$this->assertSame('`total`', (new NativeAggregationQuery('mysql', '`', 'objects', 'sum'))->quoted('total'));
	}

	public function testALiveDescriptorKeepsOnlyGuardedConfiguration(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setRequired(['title']);
		$schema->setConfiguration(['x-openregister-lifecycle' => ['states' => ['open']], 'objectNameField' => 'title']);

		$descriptor = LiveDescriptor::of($schema);

		$this->assertSame(['title' => ['type' => 'string']], $descriptor['properties']);
		$this->assertSame(['title'], $descriptor['required']);
		$this->assertSame([], $descriptor['authorization']);
		$this->assertSame(['x-openregister-lifecycle' => ['states' => ['open']]], $descriptor['configuration']);
	}

	public function testTheDigestProbeFindsPublishedFilesThatChanged(): void {
		$probes = (new PublishedDigestProbes())->probes();

		$this->assertSame([PublishedDigestProbes::CHANGED], array_keys($probes));
		$probe = $probes[PublishedDigestProbes::CHANGED];
		$this->assertSame('decide-per-file', $probe['repairKind']);
		$this->assertSame('file_id', $probe['repairColumn']);
		$this->assertSame('openregister_file_digests', $probe['table']);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('isNull')->with('unpublished_at')->willReturn('u IS NULL');
		$expr->expects($this->once())->method('isNotNull')->with('mismatch_at')->willReturn('m IS NOT NULL');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('select')->willReturnSelf();
		$qb->expects($this->once())->method('from')->with('openregister_file_digests')->willReturnSelf();
		$qb->expects($this->once())->method('where')->with('u IS NULL')->willReturnSelf();
		$qb->expects($this->once())->method('andWhere')->with('m IS NOT NULL')->willReturnSelf();

		$this->assertSame($qb, ($probe['query'])($qb));
	}

	public function testALookupCarriesTheScopesRegisterAndSchema(): void {
		$lookup = (new UniqueHintScope('cases', 7))->lookup('email', 'a@b.test');

		$this->assertSame('email', $lookup->property);
		$this->assertSame('a@b.test', $lookup->value);
		$this->assertSame('cases', $lookup->register);
		$this->assertSame(7, $lookup->schema);
	}
}
