<?php

/**
 * OpenRegister ConsentEnvelopeOnSaveOutcomesTest
 *
 * The branches no other test ran: an object without a schema, a schema whose
 * property definitions are not all maps, a subject property that is not a
 * string, a request that cannot answer its address or user agent (a CLI write),
 * an empty user agent, and an evaluation that fails and lets the save through.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\ConsentEnvelopeOnSaveListener;
use OCA\OpenRegister\Listener\ConsentPropertyEvaluation;
use OCA\OpenRegister\Listener\ConsentSchemaProperties;
use OCA\OpenRegister\Listener\ConsentWriteOrigin;
use OCA\OpenRegister\Service\Consent\ConsentEnvelopeEvaluator;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Failure and fallback branches of the consent envelope on save.
 */
class ConsentEnvelopeOnSaveOutcomesTest extends TestCase {

	/**
	 * A listener without a user, over the given schema lookup and request.
	 *
	 * @param SchemaMapperInterface $schemas The schema lookup.
	 * @param IRequest              $request The request.
	 * @param LoggerInterface|null  $logger  The logger.
	 *
	 * @return ConsentEnvelopeOnSaveListener
	 */
	private function listener(SchemaMapperInterface $schemas, IRequest $request, ?LoggerInterface $logger=null): ConsentEnvelopeOnSaveListener {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new ConsentEnvelopeOnSaveListener(new ConsentSchemaProperties($schemas), new ConsentPropertyEvaluation(new ConsentEnvelopeEvaluator(), new ConsentWriteOrigin($session, $request)), ($logger ?? $this->createStub(LoggerInterface::class)));
	}//end listener()

	/**
	 * A schema lookup answering a schema with these properties.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 *
	 * @return SchemaMapperInterface
	 */
	private function schemas(array $properties): SchemaMapperInterface {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		return $schemas;
	}//end schemas()

	/**
	 * An object on schema 30 carrying the data.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string|null          $schema The schema reference.
	 *
	 * @return ObjectEntity
	 */
	private static function objectWith(array $data, ?string $schema='30'): ObjectEntity {
		$object = new ObjectEntity();
		if ($schema !== null) {
			$object->setSchema($schema);
		}

		$object->setObject($data);
		return $object;
	}//end objectWith()

	/**
	 * An object without a schema reference is never looked up and stays as submitted.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNotLookedUp(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects(self::never())->method('find');
		$data = ['consent' => [['decision' => 'granted']]];
		$object = self::objectWith($data, schema: null);
		$before = $object->getObject();
		$event = new ObjectCreatingEvent($object);

		$this->listener($schemas, $this->createStub(IRequest::class))->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame($before, $object->getObject());
	}//end testAnObjectWithoutASchemaIsNotLookedUp()

	/**
	 * A CLI write (no address, no user agent) and a non-string subject record null evidence; a
	 * property definition that is not a map is skipped.
	 *
	 * @return void
	 */
	public function testARequestThatCannotAnswerRecordsNullEvidence(): void {
		$schemas = $this->schemas(
			[
				'legacy' => 'string',
				'consent' => ['type' => 'array', 'x-openregister-consent' => ['purpose' => 'p', 'subjectProperty' => 'subject']],
			]
		);
		$request = $this->createStub(IRequest::class);
		$request->method('getRemoteAddress')->willThrowException(new RuntimeException('no request'));
		$request->method('getHeader')->willThrowException(new RuntimeException('no request'));
		$object = self::objectWith(['subject' => 7, 'legacy' => ['decision' => 'kept'], 'consent' => [['decision' => 'granted', 'evidenceOf' => 'v1']]]);
		$event = new ObjectCreatingEvent($object);

		$this->listener($schemas, $request)->handle($event);

		self::assertFalse($event->isPropagationStopped());
		$data = $object->getObject();
		self::assertSame(['decision' => 'kept'], $data['legacy']);
		$entry = $data['consent'][0];
		self::assertNull($entry['by']);
		self::assertNull($entry['ip']);
		self::assertNull($entry['userAgent']);
		self::assertSame(hash('sha256', 'pgrantedv1'), $entry['contentHash']);
	}//end testARequestThatCannotAnswerRecordsNullEvidence()

	/**
	 * An empty User-Agent header is recorded as null.
	 *
	 * @return void
	 */
	public function testAnEmptyUserAgentIsRecordedAsNull(): void {
		$schemas = $this->schemas(['consent' => ['x-openregister-consent' => ['purpose' => 'p']]]);
		$request = $this->createStub(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('1.2.3.4');
		$request->method('getHeader')->willReturn('');
		$object = self::objectWith(['consent' => [['decision' => 'granted']]]);

		$this->listener($schemas, $request)->handle(new ObjectCreatingEvent($object));

		self::assertNull($object->getObject()['consent'][0]['userAgent']);
		self::assertSame('1.2.3.4', $object->getObject()['consent'][0]['ip']);
	}//end testAnEmptyUserAgentIsRecordedAsNull()

	/**
	 * A schema lookup that fails is logged with its reason and the save goes ahead unchanged.
	 *
	 * @return void
	 */
	public function testAFailedEvaluationIsLoggedAndAllowsTheSave(): void {
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('schema table gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'[ConsentEnvelopeOnSaveListener] The evaluation itself failed, allowing the save: schema table gone',
			self::callback(static fn (array $context): bool => $context['exception'] === RuntimeException::class)
		);
		$data = ['consent' => [['decision' => 'granted']]];
		$object = self::objectWith($data);
		$before = $object->getObject();
		$event = new ObjectCreatingEvent($object);

		$this->listener($schemas, $this->createStub(IRequest::class), $logger)->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getErrors());
		self::assertSame($before, $object->getObject());
	}//end testAFailedEvaluationIsLoggedAndAllowsTheSave()
}//end class
