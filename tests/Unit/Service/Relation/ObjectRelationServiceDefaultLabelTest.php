<?php

/**
 * The label a stored relation row reads as when nothing named it, per origin.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Tests\Unit\Service\Relation\Support\ObjectRelationServices;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectRelationStores;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCA\OpenRegister\Db\TypedFieldsJson;
use OCA\OpenRegister\Db\TypedFieldsJsonTrait;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * An unlabelled row without a relation type reads by its origin.
 */
#[CoversClass(ObjectRelationService::class)]
#[UsesClass(RelationTypeResolver::class)]
#[UsesClass(ObjectRelationStores::class)]
#[UsesTrait(TypedFieldsJsonTrait::class)]
#[UsesClass(TypedFieldsJson::class)]
#[UsesClass(ObjectRelation::class)]
final class ObjectRelationServiceDefaultLabelTest extends TestCase {

	/**
	 * Each origin with the outgoing label it reads as.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function origins(): array {
		return [
			'split' => [ObjectRelation::ORIGIN_SPLIT, 'split from'],
			'derive' => [ObjectRelation::ORIGIN_DERIVE, 'part of'],
			'prose' => [ObjectRelation::ORIGIN_PROSE, 'mentions'],
			'manual' => [ObjectRelation::ORIGIN_MANUAL, 'related to'],
		];
	}//end origins()

	#[DataProvider('origins')]
	public function testAnUnlabelledRowReadsByItsOrigin(string $origin, string $label): void {
		$service = ObjectRelationServices::make(
			stores: new ObjectRelationStores(
				mapper: $this->createMock(ObjectRelationMapperInterface::class),
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				relationTypes: new RelationTypeResolver()
			),
			logger: new NullLogger()
		);
		$row = new ObjectRelation();
		$row->setSourceUuid('a');
		$row->setTargetUuid('b');
		$row->setOrigin($origin);
		$row->setLabel('  ');

		$rendered = $service->render(row: $row, direction: 'outgoing');

		$this->assertSame($label, $rendered['relation']['displayLabel']);
		$this->assertSame($origin, $rendered['relation']['origin']);
	}//end testAnUnlabelledRowReadsByItsOrigin()
}//end class
