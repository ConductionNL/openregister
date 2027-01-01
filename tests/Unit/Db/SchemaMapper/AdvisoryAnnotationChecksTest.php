<?php

/**
 * OpenRegister AdvisoryAnnotationChecksTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Advisory annotations never refuse a save: an invalid block is logged and
 * ignored, a valid or absent one is silent.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationSpecEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\SearchAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hinge\DeclaredLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hinge\HingeAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergeAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyPropertyFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\DedupAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\MasterDataAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\MdmAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationJoinAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaAggregationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AdvisoryAnnotationChecksTest extends TestCase {
	/**
	 * Each check, its annotation key, the start of its warning and a block it rejects.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: array<mixed>}>
	 */
	public static function checks(): array {
		return [
			'aggregations' => ['aggregationsRule', 'x-openregister-aggregations', 'x-openregister-aggregations annotation on schema "zaak" is invalid and was ignored (aggregation not registered): ', ['bogus' => ['nested' => true], 7 => 'x']],
			'quality'      => ['checkQuality', 'x-openregister-quality', 'x-openregister-quality annotation on schema "zaak" is invalid and was ignored (quality score not materialised): ', ['bogus' => ['nested' => true], 7 => 'x']],
			'dedup'        => ['checkDedup', 'x-openregister-dedup', 'x-openregister-dedup annotation on schema "zaak" is invalid and was ignored (declared match rules not used): ', ['bogus' => ['nested' => true], 7 => 'x']],
			'survivorship' => ['checkSurvivorship', 'x-openregister-survivorship', 'x-openregister-survivorship annotation on schema "zaak" is invalid and was ignored (golden record not materialised): ', ['bogus' => ['nested' => true], 7 => 'x']],
			'merge'        => ['checkMerge', 'x-openregister-merge', 'x-openregister-merge annotation on schema "zaak" is invalid and was ignored (merge falls back to defaults): ', ['reversalWindowDays' => -1]],
			'party'        => ['partyRule', 'x-openregister-party', 'x-openregister-party annotation on schema "zaak" is invalid and was ignored (the schema is not treated as a party schema): ', ['maxDepth' => 0]],
			'hinge'        => ['checkHinge', Schema::LENS_ANNOTATION, 'Hinge annotations on schema "zaak" are invalid and were ignored: ', ['byName' => 'not a lens']],
		];
	}//end checks()

	/**
	 * A schema slugged `zaak` with one property and the given configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private static function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * An invalid block is logged once, with the annotation named, and not thrown.
	 *
	 * @param string $method The check.
	 * @param string $key    Its annotation key.
	 * @param string       $prefix The start of its warning.
	 * @param array<mixed> $block  A block it rejects.
	 *
	 * @return void
	 */
	#[DataProvider('checks')]
	public function testAnInvalidBlockIsLoggedAndIgnored(string $method, string $key, string $prefix, array $block): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$logged): void {
				$logged[] = $message;
			}
		);

		self::runCheck(checks: new AdvisoryAnnotationChecks(logger: $logger), method: $method, schema: self::schema([$key => $block]));

		self::assertCount(1, $logged);
		self::assertStringStartsWith($prefix, $logged[0]);
		self::assertGreaterThan(strlen($prefix), strlen($logged[0]), 'the validator messages follow');
	}//end testAnInvalidBlockIsLoggedAndIgnored()

	/**
	 * An invalid block is also recorded for the save response, named by its family,
	 * beside the log line (aggregation-dialect-repair, Fix 4).
	 *
	 * @param string       $method The check.
	 * @param string       $key    Its annotation key.
	 * @param string       $prefix The start of its warning.
	 * @param array<mixed> $block  A block it rejects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	#[DataProvider('checks')]
	public function testAnInvalidBlockIsRecordedForTheSaveResponse(string $method, string $key, string $prefix, array $block): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		$discarded = new DiscardedAnnotations();

		self::runCheck(checks: new AdvisoryAnnotationChecks(logger: $logger, discarded: $discarded), method: $method, schema: self::schema([$key => $block]));

		$family = ($method === 'checkHinge') ? 'hinge' : substr($key, strlen('x-openregister-'));
		$entries = $discarded->all();
		self::assertCount(1, $entries);
		self::assertSame($family, $entries[0]['family']);
		self::assertSame('zaak', $entries[0]['schema']);
		self::assertNotEmpty($entries[0]['messages']);
		// The response carries the messages the log line ends with.
		self::assertStringEndsWith(implode(' ', $entries[0]['messages']), self::lastMessageOf(method: $method, key: $key, block: $block));
	}//end testAnInvalidBlockIsRecordedForTheSaveResponse()

	/**
	 * The validator messages a check logs for a block, without the prefix.
	 *
	 * @param string       $method The check.
	 * @param string       $key    Its annotation key.
	 * @param array<mixed> $block  The block.
	 *
	 * @return string The logged text.
	 */
	private static function lastMessageOf(string $method, string $key, array $block): string {
		$logged = '';
		$logger = new class($logged) extends \Psr\Log\AbstractLogger {
			/**
			 * @param string $logged The text logged last.
			 */
			public function __construct(private string &$logged) {
			}

			/**
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array<mixed>       $context The context.
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged = (string)$message;
			}
		};
		self::runCheck(checks: new AdvisoryAnnotationChecks(logger: $logger), method: $method, schema: self::schema([$key => $block]));

		return $logged;
	}//end lastMessageOf()

	/**
	 * A valid, absent or scalar annotation records nothing.
	 *
	 * @param string $method The check.
	 * @param string $key    Its annotation key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	#[DataProvider('checks')]
	public function testNothingIsRecordedWithoutAFault(string $method, string $key, string $prefix, array $block): void {
		$discarded = new DiscardedAnnotations();
		$checks = new AdvisoryAnnotationChecks(logger: $this->createMock(LoggerInterface::class), discarded: $discarded);

		self::runCheck(checks: $checks, method: $method, schema: self::schema([]));
		if ($method !== 'checkHinge') {
			self::runCheck(checks: $checks, method: $method, schema: self::schema([$key => 'not a block']));
		}

		self::assertSame([], $discarded->all());
	}//end testNothingIsRecordedWithoutAFault()

	/**
	 * An absent or non-block annotation is not validated and logs nothing.
	 *
	 * @param string $method The check.
	 * @param string $key    Its annotation key.
	 *
	 * @return void
	 */
	#[DataProvider('checks')]
	public function testAnAbsentOrScalarAnnotationIsSilent(string $method, string $key, string $prefix, array $block): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$checks = new AdvisoryAnnotationChecks(logger: $logger);

		self::runCheck(checks: $checks, method: $method, schema: self::schema([]));
		self::runCheck(checks: $checks, method: $method, schema: self::schema(['x-openregister-other' => ['a' => 1]]));
		if ($method !== 'checkHinge') {
			self::runCheck(checks: $checks, method: $method, schema: self::schema([$key => 'not a block']));
		}
	}//end testAnAbsentOrScalarAnnotationIsSilent()

	/**
	 * At save time a `schema` key naming a related schema is a cross-schema
	 * count, so its filter fields are not held to this schema's properties
	 * and nothing is discarded; one naming this schema still is, and a typo
	 * in it is logged (aggregation-dialect-repair, Fix 1).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-the-named-annotation-aggregation-surface-must-validate-filtergroupby-fields-against-the-schema-that-owns-them
	 */
	public function testAnAggregationOverARelatedSchemaIsKeptAtSave(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$logged): void {
				$logged[] = $message;
			}
		);
		$checks = new AdvisoryAnnotationChecks(logger: $logger);

		$checks->checkContributed(
			self::schema(['x-openregister-aggregations' => ['documents' => ['metric' => 'count', 'schema' => 'document', 'filter' => ['zaak' => '@self.id']]]]),
			AggregationDeclarationCheckListener::rule()
		);
		self::assertSame([], $logged, 'a count over a related schema was discarded');

		$checks->checkContributed(
			self::schema(['x-openregister-aggregations' => ['titled' => ['metric' => 'count', 'schema' => 'Zaak', 'filter' => ['titel' => 'x']]]]),
			AggregationDeclarationCheckListener::rule()
		);
		self::assertCount(1, $logged);
		self::assertStringContainsString('filter references unknown field "titel"', $logged[0]);
	}//end testAnAggregationOverARelatedSchemaIsKeptAtSave()

	/**
	 * Run one check: a method of the class, or a rule another area contributes.
	 *
	 * @param AdvisoryAnnotationChecks $checks The checks.
	 * @param string                   $method The method, or `aggregationsRule` / `partyRule`.
	 * @param Schema                   $schema The schema.
	 *
	 * @return void
	 */
	private static function runCheck(AdvisoryAnnotationChecks $checks, string $method, Schema $schema): void {
		$rules = [
			'aggregationsRule' => AggregationDeclarationCheckListener::rule(),
			'partyRule' => SchemaDeclarationChecksListener::partyRule(),
		];
		if (isset($rules[$method]) === true) {
			$checks->checkContributed(schema: $schema, rule: $rules[$method]);
			return;
		}

		$checks->{$method}($schema);
	}//end runCheck()
}//end class
