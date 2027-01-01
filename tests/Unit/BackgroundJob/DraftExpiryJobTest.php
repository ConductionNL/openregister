<?php

/**
 * The draft expiry job, reached from where OpenRegister registers its jobs.
 *
 * A job with a full test suite and no registration never runs. So the tests
 * here do not name the job class: they read `appinfo/info.xml`, take the job
 * that file declares, build THAT class and run it down to the delete.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\Object\RemovedDraft;
use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\DraftExpiry;
use OCA\OpenRegister\Service\Object\DraftExpiryInterface;
use OCA\OpenRegister\Service\Object\DraftRemovalFrame;
use OCA\OpenRegister\Service\Object\DraftRemovalFrameInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Support\AuditTrailEvents;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Decision 216: declared, daily, counted, and a failure surfaces.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\DraftExpiryJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftExpiry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftRemovalRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletedLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftExpiryBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftExpiryPair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftRemovalFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExpiredDraftListRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExpiredDraftTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RemovedDraft::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExpiredDraftLister::class)]
class DraftExpiryJobTest extends TestCase {

	/**
	 * The one job class `appinfo/info.xml` declares whose constructor takes a DraftExpiry.
	 *
	 * Found by what the job is wired to, not by its name, so renaming the
	 * class without the declaration (or the other way round) fails here.
	 *
	 * @return class-string<TimedJob> The declared class.
	 */
	private function declaredJobClass(): string {
		$info = simplexml_load_string((string)file_get_contents(dirname(__DIR__, 3) . '/appinfo/info.xml'));
		$this->assertNotFalse($info, 'appinfo/info.xml could not be read');

		$found = [];
		foreach ($info->{'background-jobs'}->job as $job) {
			$class = trim((string)$job);
			if (class_exists($class) === false) {
				continue;
			}

			if (in_array(DraftExpiryInterface::class, $this->wiredTypes(class: $class), true) === true) {
				$found[] = $class;
			}
		}

		$this->assertCount(1, $found, 'appinfo/info.xml must declare exactly one background job that runs the draft expiry; without it a draft lifetime is never acted on.');
		$this->assertTrue(is_subclass_of($found[0], TimedJob::class), 'The declared draft expiry job is not a timed job.');

		return $found[0];
	}//end declaredJobClass()

	/**
	 * Build the declared job the way the container does: by its constructor's types.
	 *
	 * @param array<class-string, object> $services The services to hand in.
	 */
	private function build(string $class, array $services): TimedJob {
		$arguments = [];
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type, 'A constructor parameter without one named type cannot be autowired.');
			$arguments[$parameter->getName()] = $this->service(type: $type->getName(), services: $services);
		}

		return new $class(...$arguments);
	}//end build()

	/**
	 * The service for one constructor type: a provided one, or a parameter bundle the container
	 * autowires from the provided ones.
	 *
	 * @param array<class-string, object> $services The services to hand in.
	 */
	private function service(string $type, array $services): object {
		if (array_key_exists($type, $services) === true) {
			return $services[$type];
		}

		$this->assertTrue(class_exists($type), 'The declared job asks for ' . $type . ', which this test does not provide.');
		$arguments = [];
		foreach (((new ReflectionClass($type))->getConstructor()?->getParameters() ?? []) as $parameter) {
			$inner = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $inner, 'A constructor parameter without one named type cannot be autowired.');
			$arguments[$parameter->getName()] = $this->service(type: $inner->getName(), services: $services);
		}

		return new $type(...$arguments);
	}//end service()

	/**
	 * The types a class's constructor asks for, looking one level into parameter bundles.
	 *
	 * @return list<string>
	 */
	private function wiredTypes(string $class): array {
		$types = [];
		foreach (((new ReflectionClass($class))->getConstructor()?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType === false) {
				continue;
			}

			$types[] = $type->getName();
			if (class_exists($type->getName()) === true && $type->isBuiltin() === false) {
				foreach (((new ReflectionClass($type->getName()))->getConstructor()?->getParameters() ?? []) as $inner) {
					$innerType = $inner->getType();
					if ($innerType instanceof ReflectionNamedType === true) {
						$types[] = $innerType->getName();
					}
				}
			}
		}

		return $types;
	}//end wiredTypes()

	/**
	 * A clock fixed at 12 October 2026, 03:00 UTC.
	 */
	private function clock(): ITimeFactory {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime('2026-10-12T03:00:00+00:00'));

		return $time;
	}//end clock()

	/**
	 * Run the protected run().
	 */
	private function runJob(TimedJob $job): void {
		$run = new ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end runJob()

	/**
	 * From the registration to the delete: the declared job removes an expired draft of a schema that sets a lifetime.
	 */
	public function testTheDeclaredJobRemovesAnExpiredDraft(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('ticket');
		$schema->setConfiguration(['draftLifetimeDays' => 7]);
		$kept = new Schema();
		$kept->setId(2);
		$kept->setSlug('case');

		$register = new Register();
		$register->setId(10);
		$register->setSlug('service');
		$register->setSchemas([1, 2]);

		$expired = new ObjectEntity();
		$expired->setUuid('expired');
		$expired->setStatus('draft');
		$expired->setUpdated(new DateTime('2026-10-01T00:00:00+00:00'));
		$fresh = new ObjectEntity();
		$fresh->setUuid('fresh');
		$fresh->setStatus('draft');
		$fresh->setUpdated(new DateTime('2026-10-11T00:00:00+00:00'));

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(static fn (string|int $id): Schema => [1 => $schema, 2 => $kept][(int)$id]);

		$deleted = [];
		$actors = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjects')->willReturnCallback(
			static fn (array $query = []): array => $query['@self']['schema'] === '1' ? [$expired, $fresh] : []
		);
		// The sweep reads each object again just before deleting it.
		$objects->method('find')->willReturnCallback(
			static fn (string|int $id): ?ObjectEntity => (array_values(array_filter([$expired, $fresh], static fn (ObjectEntity $entity): bool => $entity->getUuid() === (string)$id))[0] ?? null)
		);
		$objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$deleted, &$actors): bool {
				$uuid = $deletion->uuid;
				$deleted[] = $uuid;
				// What the real delete path does for a draft: ask the removal record to write its entry.
				$audit = $this->createMock(\OCA\OpenRegister\Db\AuditTrailMapper::class);
				$audit->method('writeObjectEvent')->willReturnCallback(AuditTrailEvents::positional(
					static function (ObjectEntity $object, string $action, array $context = [], ?string $actorId = null) use (&$actors): \OCA\OpenRegister\Db\AuditTrail {
						$actors[] = $actorId;

						return new \OCA\OpenRegister\Db\AuditTrail();
					}
				));
				(new \OCA\OpenRegister\Service\Object\DraftRemovalRecord(auditTrail: $audit, logger: $this->createMock(LoggerInterface::class)))->write(new RemovedDraft(draft: new ObjectEntity(), register: null, schema: null));

				return true;
			}
		);

				// One line for the schema that lost a draft, then the totals (decision 228).
		$logged = [];
		$levels = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message, array $context = []) use (&$logged, &$levels, $level): void {
					$logged[] = [$message, $context];
					$levels[] = $level;
				}
			);
		}

		$job = $this->build(
			class: $this->declaredJobClass(),
			services: [
				ITimeFactory::class => $this->clock(),
				LoggerInterface::class => $logger,
				DraftRemovalFrameInterface::class => new DraftRemovalFrame(),
				DraftExpiryInterface::class => new DraftExpiry(objects: $objects, registers: $registers, schemas: $schemas, logger: $this->createMock(LoggerInterface::class)),
			]
		);

		$this->assertSame(86400, $job->getInterval());
		$this->runJob(job: $job);

				$this->assertSame(['expired'], $deleted);
		// The removal ran under the job's name, so its audit-trail entry says which job removed the draft (decision 226).
		$this->assertSame(['job:DraftExpiryJob'], $actors);
		$this->assertCount(2, $logged);
		$this->assertStringContainsString('drafts past the lifetime of a schema', $logged[0][0]);
		$this->assertSame(
			['register' => 'service', 'schema' => 'ticket', 'lifetimeDays' => 7, 'expired' => 1, 'removed' => 1, 'refused' => 0, 'deferred' => 0],
			$logged[0][1]
		);
		// The second schema sets nothing, so it gets 30 days: looked at, nothing expired, no line of its own.
		$this->assertStringContainsString('swept drafts', $logged[1][0]);
		$this->assertSame(['schemas' => 2, 'expired' => 1, 'removed' => 1, 'refused' => 0, 'deferred' => 0], $logged[1][1]);
		// A sweep that removed a draft is logged where the default log level (warning) shows it.
		$this->assertSame(['warning', 'warning'], $levels);
	}//end testTheDeclaredJobRemovesAnExpiredDraft()

	/**
	 * A sweep that finds nothing still logs its counts: a counted zero is not a job that never ran.
	 */
	public function testAZeroIsLogged(): void {
		$expiry = $this->createMock(DraftExpiry::class);
		$expiry->expects($this->once())->method('sweep')->willReturn(['schemas' => 0, 'expired' => 0, 'removed' => 0, 'refused' => 0, 'deferred' => 0, 'perSchema' => []]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains('swept drafts'),
			$this->equalTo(['schemas' => 0, 'expired' => 0, 'removed' => 0, 'refused' => 0, 'deferred' => 0])
		);

		$job = $this->build(
			class: $this->declaredJobClass(),
			services: [ITimeFactory::class => $this->clock(), LoggerInterface::class => $logger, DraftExpiryInterface::class => $expiry, DraftRemovalFrameInterface::class => new DraftRemovalFrame()]
		);
		$this->runJob(job: $job);
	}//end testAZeroIsLogged()

	/**
	 * A failing sweep is logged as an error and rethrown, so the job does not report success.
	 */
	public function testAFailingSweepSurfaces(): void {
		$expiry = $this->createMock(DraftExpiry::class);
		$expiry->method('sweep')->willThrowException(new RuntimeException('database gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$logger->expects($this->never())->method('info');

		$job = $this->build(
			class: $this->declaredJobClass(),
			services: [ITimeFactory::class => $this->clock(), LoggerInterface::class => $logger, DraftExpiryInterface::class => $expiry, DraftRemovalFrameInterface::class => new DraftRemovalFrame()]
		);

		$this->expectException(RuntimeException::class);
		$this->runJob(job: $job);
	}//end testAFailingSweepSurfaces()

	/**
	 * Drafts that were removed or refused are logged at warning, so the default log level shows them; a zero stays at info.
	 */
	public function testARefusalIsLoggedWhereTheDefaultLevelShowsIt(): void {
		$expiry = $this->createMock(DraftExpiry::class);
		$expiry->method('sweep')->willReturn(
			[
				'schemas' => 1, 'expired' => 2, 'removed' => 0, 'refused' => 2, 'deferred' => 0,
				'perSchema' => [['register' => 'service', 'schema' => 'ticket', 'lifetimeDays' => 7, 'expired' => 2, 'removed' => 0, 'refused' => 2, 'deferred' => 0]],
			]
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');
		$logger->expects($this->never())->method('info');

		$job = $this->build(
			class: $this->declaredJobClass(),
			services: [ITimeFactory::class => $this->clock(), LoggerInterface::class => $logger, DraftExpiryInterface::class => $expiry, DraftRemovalFrameInterface::class => new DraftRemovalFrame()]
		);
		$this->runJob(job: $job);
	}//end testARefusalIsLoggedWhereTheDefaultLevelShowsIt()
}//end class
