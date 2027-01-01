<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\NonNull;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\AggregationTypes;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLScalars;
use PHPUnit\Framework\TestCase;

/**
 * The GraphQL types of ad-hoc aggregations, built once per generator and sharing its JSON scalar.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
class AggregationTypesTest extends TestCase {

	private array $scalars;

	private function types(): AggregationTypes {
		$this->scalars = (new GraphQLScalars())->all();
		$types = new AggregationTypes();
		$types->setScalars($this->scalars);
		return $types;
	}//end types()

	private static function names(EnumType $enum): array {
		return array_map(static fn ($value): string => $value->name, $enum->getValues());
	}//end names()

	public function testEachTypeIsBuiltOnce(): void {
		$types = $this->types();
		$this->assertSame($types->getGroupBucketType(), $types->getGroupBucketType());
		$this->assertSame($types->getTimeIntervalType(), $types->getTimeIntervalType());
		$this->assertSame($types->getAggregationMetricType(), $types->getAggregationMetricType());
		$this->assertSame($types->getGroupByInputType(), $types->getGroupByInputType());
		$this->assertSame($types->getAggregationMetricInputType(), $types->getAggregationMetricInputType());
	}//end testEachTypeIsBuiltOnce()

	public function testTheEnumsCarryTheIntervalsAndMetrics(): void {
		$types = $this->types();
		$this->assertSame('TimeInterval', $types->getTimeIntervalType()->name);
		$this->assertSame(['MINUTE', 'HOUR', 'DAY', 'WEEK', 'MONTH', 'QUARTER', 'YEAR'], self::names($types->getTimeIntervalType()));
		$this->assertSame('AggregationMetric', $types->getAggregationMetricType()->name);
		$this->assertSame(['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], self::names($types->getAggregationMetricType()));
		$this->assertSame('SUM', $types->getAggregationMetricType()->getValue('SUM')->value);
	}//end testTheEnumsCarryTheIntervalsAndMetrics()

	public function testABucketsSingleKeyAndValueAreNullableAndItsMapsAreJson(): void {
		$bucket = $this->types()->getGroupBucketType();
		$this->assertSame('GroupBucket', $bucket->name);
		$this->assertSame(['key', 'value', 'keys', 'values', 'joined'], array_keys($bucket->getFields()));
		$this->assertSame(Type::string(), $bucket->getField('key')->getType(), 'a null group key is not an empty string');
		$this->assertSame(Type::float(), $bucket->getField('value')->getType(), 'a multi-metric bucket has no single value');
		foreach (['keys', 'values', 'joined'] as $field) {
			$this->assertSame($this->scalars['JSON'], $bucket->getField($field)->getType(), $field);
		}
	}//end testABucketsSingleKeyAndValueAreNullableAndItsMapsAreJson()

	public function testTheGroupByInputRequiresAFieldAndDefaultsToCount(): void {
		$types = $this->types();
		$input = $types->getGroupByInputType();
		$this->assertSame('GroupByInput', $input->name);
		$this->assertSame(['field', 'interval', 'from', 'to', 'metric', 'metricField', 'fields', 'metrics'], array_keys($input->getFields()));

		$field = $input->getField('field')->getType();
		$this->assertInstanceOf(NonNull::class, $field);
		$this->assertSame(Type::string(), $field->getWrappedType());
		$this->assertSame($types->getTimeIntervalType(), $input->getField('interval')->getType());
		$this->assertSame($types->getAggregationMetricType(), $input->getField('metric')->getType());
		$this->assertSame('COUNT', $input->getField('metric')->defaultValue);

		$metrics = $input->getField('metrics')->getType();
		$this->assertInstanceOf(ListOfType::class, $metrics);
		$this->assertSame($types->getAggregationMetricInputType(), $metrics->getWrappedType()->getWrappedType());
		$this->assertInstanceOf(ListOfType::class, $input->getField('fields')->getType());
	}//end testTheGroupByInputRequiresAFieldAndDefaultsToCount()

	public function testAMetricInputRequiresItsMetricAndScopesWithAJsonCondition(): void {
		$types = $this->types();
		$input = $types->getAggregationMetricInputType();
		$this->assertSame('AggregationMetricInput', $input->name);
		$this->assertSame(['metric', 'field', 'condition', 'as'], array_keys($input->getFields()));
		$metric = $input->getField('metric')->getType();
		$this->assertInstanceOf(NonNull::class, $metric);
		$this->assertSame($types->getAggregationMetricType(), $metric->getWrappedType());
		$this->assertSame($this->scalars['JSON'], $input->getField('condition')->getType());
		$this->assertSame(Type::string(), $input->getField('as')->getType());
	}//end testAMetricInputRequiresItsMetricAndScopesWithAJsonCondition()
}//end class
