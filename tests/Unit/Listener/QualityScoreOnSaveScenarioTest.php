<?php

/**
 * The materialised score of a complete and an incomplete object, through the save listener and the real scorer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\QualityScoreOnSaveListener;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCA\OpenRegister\Service\Quality\QualityScorer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The spec's schema: required name and email, an email format rule and a freshness rule.
 */
class QualityScoreOnSaveScenarioTest extends TestCase {

	/**
	 * The schema of the two scenarios.
	 *
	 * @return Schema The schema with the quality annotation.
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name'      => ['type' => 'string'],
				'email'     => ['type' => 'string'],
				'updatedAt' => ['type' => 'string', 'format' => 'date-time'],
			]
		);
		$schema->setConfiguration(
			[
				'x-openregister-quality' => [
					'rules' => [
						['type' => 'required', 'field' => 'name'],
						['type' => 'required', 'field' => 'email'],
						['type' => 'format', 'field' => 'email', 'format' => 'email'],
						['type' => 'freshness', 'field' => 'updatedAt', 'halfLifeDays' => 180],
					],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * Save one object through the listener with the real scorer, and return its materialised score.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return float The score written into `@self`.
	 */
	private function savedScore(array $data): float {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(self::schema());
		$lookup = new EventSchemaLookup(
			new SchemaCatalog($this->createMock(RegisterMapperInterface::class), $schemas, $this->createMock(MagicMapperInterface::class)),
			$this->createMock(LoggerInterface::class)
		);

		$object = new ObjectEntity();
		$object->setSchema(1);
		$object->setObject($data);

		(new QualityScoreOnSaveListener(new QualityScorer(), $lookup))->handle(new ObjectCreatingEvent($object));

		return $object->getQuality()['score'];
	}//end savedScore()

	/**
	 * @spec openspec/specs/data-quality-scoring/spec.md#scenario-complete-object-scores-high
	 */
	public function testCompleteObjectScoresHigh(): void {
		$score = $this->savedScore(['name' => 'Anna', 'email' => 'anna@example.com', 'updatedAt' => (new DateTimeImmutable())->format(DATE_ATOM)]);

		$this->assertEqualsWithDelta(1.0, $score, 0.01);
	}

	/**
	 * @spec openspec/specs/data-quality-scoring/spec.md#scenario-incomplete-object-scores-lower
	 */
	public function testIncompleteObjectScoresLower(): void {
		$now = (new DateTimeImmutable())->format(DATE_ATOM);
		$score = $this->savedScore(['name' => 'Anna', 'updatedAt' => $now]);

		$this->assertLessThan(1.0, $score);
		// Missing email fails both the required and the format rule: 2 of 4 equal-weight rules hold.
		$this->assertEqualsWithDelta(0.5, $score, 0.01, 'the proportion of satisfied weighted rules');
	}
}//end class
