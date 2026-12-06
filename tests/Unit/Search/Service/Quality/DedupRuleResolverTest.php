<?php

/**
 * How a duplicate search's rules, blocking keys and cut-off are resolved from the request and the schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for DedupRuleResolver.
 */
class DedupRuleResolverTest extends TestCase {

	/**
	 * A rule comparing names.
	 *
	 * @var array<string, string>
	 */
	private const NAME_RULE = ['field' => 'naam', 'method' => 'levenshtein'];

	/**
	 * The schema's own rules, blocking keys and threshold apply when the request names none.
	 *
	 * @return void
	 */
	public function testTheSchemaAnnotationApplies(): void {
		$resolver = $this->resolver(annotation: ['matchRules' => [self::NAME_RULE], 'blockingKeys' => ['postcode', '', 7], 'threshold' => '0.9']);

		$run = $resolver->resolve(request: new DedupRun(register: 'r', schema: 's'));

		$this->assertSame([self::NAME_RULE], $run->getRules());
		$this->assertSame(['postcode'], $run->getBlockingKeys());
		$this->assertSame(0.9, $run->getCutOff());
	}//end testTheSchemaAnnotationApplies()

	/**
	 * The request's rules and threshold win over the schema's.
	 *
	 * @return void
	 */
	public function testTheRequestWinsOverTheSchema(): void {
		$resolver = $this->resolver(annotation: ['matchRules' => [self::NAME_RULE], 'threshold' => 0.9]);
		$rule     = ['field' => 'email', 'method' => 'exact'];

		$run = $resolver->resolve(request: new DedupRun(register: 'r', schema: 's', matchRules: [$rule], threshold: 0.5));

		$this->assertSame([$rule], $run->getRules());
		$this->assertSame(0.5, $run->getCutOff());
	}//end testTheRequestWinsOverTheSchema()

	/**
	 * Without a declared threshold the default cut-off applies; a non-numeric one is ignored.
	 *
	 * @return void
	 */
	public function testTheDefaultCutOffApplies(): void {
		$resolver = $this->resolver(annotation: ['matchRules' => [self::NAME_RULE], 'threshold' => 'hoog']);
		$run      = $resolver->resolve(request: new DedupRun(register: 'r', schema: 's'));

		$this->assertSame(DedupRuleResolver::DEFAULT_THRESHOLD, $run->getCutOff());
		$this->assertSame([], $run->getBlockingKeys());
	}//end testTheDefaultCutOffApplies()

	/**
	 * Malformed rules are dropped; a text rule needs no field.
	 *
	 * @return void
	 */
	public function testMalformedRulesAreDropped(): void {
		$resolver = $this->resolver(annotation: []);
		$text     = ['method' => 'text'];

		$this->assertSame(
			[self::NAME_RULE, $text],
			$resolver->sanitise(
				rules: ['x' => self::NAME_RULE, 'geen rule', ['field' => 'naam'], ['method' => 'exact'], ['field' => '', 'method' => 'exact'], $text]
			)
		);
		$this->assertSame([], $resolver->sanitise(rules: 'not a list'));
	}//end testMalformedRulesAreDropped()

	/**
	 * Without a usable rule there is nothing to run.
	 *
	 * @return void
	 */
	public function testWithoutRulesThereIsNoRun(): void {
		$this->assertNull($this->resolver(annotation: [])->resolve(request: new DedupRun(register: 'r', schema: 's')));
		$fieldOnly = $this->resolver(annotation: ['matchRules' => [['field' => 'naam']]]);
		$this->assertNull($fieldOnly->resolve(request: new DedupRun(register: 'r', schema: 's')));
	}//end testWithoutRulesThereIsNoRun()

	/**
	 * A schema that cannot be resolved, or an annotation that is not an object, reads as no annotation.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaHasNoAnnotation(): void {
		$failing = $this->createMock(RegisterScopedSchemaResolverInterface::class);
		$failing->method('resolvePair')->willThrowException(new RuntimeException('not found'));

		$this->assertSame([], (new DedupRuleResolver(scopedSchemaResolver: $failing))->annotation(register: 'r', schema: 's'));

		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-dedup' => 'aan']);
		$this->assertSame([], $this->resolverFor(schema: $schema)->annotation(register: 'r', schema: 's'));
	}//end testAnUnresolvableSchemaHasNoAnnotation()

	/**
	 * A resolver whose schema carries the given dedup annotation.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-dedup` annotation.
	 *
	 * @return DedupRuleResolver
	 */
	private function resolver(array $annotation): DedupRuleResolver {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-dedup' => $annotation]);

		return $this->resolverFor(schema: $schema);
	}//end resolver()

	/**
	 * A resolver answering the given schema for any register and schema reference.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return DedupRuleResolver
	 */
	private function resolverFor(Schema $schema): DedupRuleResolver {
		$scoped = $this->createMock(RegisterScopedSchemaResolverInterface::class);
		$scoped->method('resolvePair')->willReturn(['register' => null, 'schema' => $schema]);

		return new DedupRuleResolver(scopedSchemaResolver: $scoped);
	}//end resolverFor()
}//end class
