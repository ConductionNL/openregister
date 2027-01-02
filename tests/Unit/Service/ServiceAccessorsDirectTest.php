<?php

/**
 * Public service accessors and guards that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\CalendarFeedTokenMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\VocabularyImporterInterface;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\Calculation\CalculationPayload;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService;
use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleFetchRequest;
use OCA\OpenRegister\Service\Object\BulkSafeguardRun;
use OCA\OpenRegister\Service\Vocabulary\ConceptLifecycle;
use OCA\OpenRegister\Service\Vocabulary\ConceptRepository;
use OCA\OpenRegister\Service\Vocabulary\ConceptShapeGuard;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ConceptShapeGuard::isConcept, CalculationPayload::identity, ClassificationOverride::requested/guard,
 * BulkSafeguardRun::userId, NamedAggregationRef::registerSchema, BundleFetchRequest::identity and
 * CalendarFeedTokenService::feedUrl.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ServiceAccessorsDirectTest extends TestCase {
	public function testOnlyTheConceptSchemaIsAConcept(): void {
		$guard = new ConceptShapeGuard($this->createMock(ConceptRepository::class), $this->createMock(ConceptLifecycle::class));
		$schema = new Schema();

		$schema->setSlug(VocabularyImporterInterface::SCHEMA_CONCEPT);
		$this->assertTrue($guard->isConcept($schema));
		$schema->setSlug('conceptscheme');
		$this->assertFalse($guard->isConcept($schema));
		$schema->setSlug('Concept');
		$this->assertFalse($guard->isConcept($schema));
		$this->assertFalse($guard->isConcept(new Schema()));
	}

	public function testACalculationSeesTheObjectsIdentity(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setRegister('3');
		$entity->setSchema('7');
		$entity->setOwner('anna');

		$this->assertSame(
			['id' => 'u-1', 'uuid' => 'u-1', 'register' => '3', 'schema' => '7', 'owner' => 'anna'],
			(new CalculationPayload())->identity($entity)
		);
		$this->assertSame(
			['id' => null, 'uuid' => null, 'register' => null, 'schema' => null, 'owner' => null],
			(new CalculationPayload())->identity(new ObjectEntity())
		);
	}

	/**
	 * @return array<string, array{0: string|null, 1: array<string, mixed>, 2: mixed}>
	 */
	public static function requests(): array {
		return [
			'no property named'     => [null, ['category' => '1.1'], null],
			'property absent'       => ['category', ['other' => '1.1'], null],
			'null value'            => ['category', ['category' => null], null],
			'blank text'            => ['category', ['category' => "  \t"], null],
			'text is trimmed'       => ['category', ['category' => ' 1.1 '], '1.1'],
			'a number passes as is' => ['category', ['category' => 11], 11],
			'a list passes as is'   => ['category', ['category' => ['1.1']], ['1.1']],
			'zero is a value'       => ['category', ['category' => '0'], '0'],
		];
	}

	#[DataProvider('requests')]
	public function testRequestedReadsTheOverrideFromTheData(?string $property, array $data, mixed $expected): void {
		$this->assertSame($expected, (new ClassificationOverride())->requested($property, $data));
	}

	public function testGuardLetsNoRequestThroughWithoutAskingTheResolver(): void {
		$resolver = $this->createMock(SelectielijstResolver::class);
		$resolver->expects($this->never())->method('entryFor');

		(new ClassificationOverride())->guard(['property' => 'category', 'data' => ['category' => '  ']], $resolver);
		(new ClassificationOverride())->guard(['property' => null, 'data' => []], $resolver);
		$this->addToAssertionCount(1);
	}

	public function testGuardAcceptsACategoryTheSelectielijstHas(): void {
		$resolver = $this->createMock(SelectielijstResolver::class);
		$resolver->expects($this->once())->method('entryFor')->with('1.1')->willReturn(new ObjectEntity());

		(new ClassificationOverride())->guard(['property' => 'category', 'data' => ['category' => ' 1.1 ']], $resolver);
	}

	public function testGuardRefusesACategoryTheSelectielijstLacks(): void {
		$resolver = $this->createMock(SelectielijstResolver::class);
		$resolver->method('entryFor')->willReturn(null);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('The selectielijst category "9.9" in "category" matches no selectielijst row.');

		(new ClassificationOverride())->guard(['property' => 'category', 'data' => ['category' => '9.9']], $resolver);
	}

	public function testGuardRefusesACategoryThatIsNoText(): void {
		$resolver = $this->createMock(SelectielijstResolver::class);
		$resolver->expects($this->never())->method('entryFor');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('The selectielijst category in "category" must be text.');

		(new ClassificationOverride())->guard(['property' => 'category', 'data' => ['category' => 11]], $resolver);
	}

	public function testABulkRunNamesItsUserOrNone(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');

		$this->assertSame('anna', (new BulkSafeguardRun($user))->userId());
		$this->assertNull((new BulkSafeguardRun(null))->userId());
	}

	public function testANamedAggregationNamesItsRegisterAndSchema(): void {
		$ref = (new NamedAggregationRef('zaken', 'zaak', 'perStatus'))->registerSchema();

		$this->assertSame(['zaken', 'zaak'], [$ref->register, $ref->schema]);
	}

	public function testABundleFetchUsesItsBrokerIdentityOrTheDefault(): void {
		$own = BrokerIdentity::of('dossiq', 'anna');

		$this->assertSame($own, (new BundleFetchRequest('o/r', 'p', null, $own))->identity());
		$this->assertEquals(BrokerIdentity::of(), (new BundleFetchRequest('o/r', 'p', 'cred'))->identity());
		$this->assertNull((new BundleFetchRequest('o/r', 'p', 'cred'))->identity()->actingUserId);
	}

	public function testTheFeedUrlIsTheAbsoluteFeedRouteForTheToken(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('linkToRoute')->with('openregister.calendarFeed.feed', ['token' => 'abc123'])
			->willReturn('/apps/openregister/calendar/feed/abc123');
		$urls->expects($this->once())->method('getAbsoluteURL')->with('/apps/openregister/calendar/feed/abc123')
			->willReturn('https://cloud.example.org/apps/openregister/calendar/feed/abc123');

		$service = new CalendarFeedTokenService($this->createMock(CalendarFeedTokenMapperInterface::class), $this->createMock(ISecureRandom::class), $urls);

		$this->assertSame('https://cloud.example.org/apps/openregister/calendar/feed/abc123', $service->feedUrl('abc123'));
	}
}
