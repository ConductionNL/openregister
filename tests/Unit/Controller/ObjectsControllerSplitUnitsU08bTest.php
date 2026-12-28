<?php

/**
 * The helpers split out of draftShow, writeRefusal, jsonLines and trashedContext.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\DraftVersionRead;
use OCA\OpenRegister\Controller\Support\ObjectShow;
use OCA\OpenRegister\Controller\Support\ShowServices;
use OCA\OpenRegister\Controller\Support\ShownEntity;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SourcedObjectNotFoundException;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Drives the private helpers directly; the routes that use them have their own tests.
 */
class ObjectsControllerSplitUnitsU08bTest extends TestCase {

	/**
	 * A page that answered 200 yields one line per object and hands back its results.
	 *
	 * @return void
	 */
	public function testAPageYieldsOneLinePerObject(): void {
		$lines = $this->pageLines(new JSONResponse(data: ['results' => [['id' => 'a/b'], ['id' => 'é']]]));

		$this->assertSame(["{\"id\":\"a/b\"}\n", "{\"id\":\"é\"}\n"], $lines['lines']);
		$this->assertSame([['id' => 'a/b'], ['id' => 'é']], $lines['results']);
	}//end testAPageYieldsOneLinePerObject()

	/**
	 * A page that did not answer 200 yields one error line and hands back null.
	 *
	 * @return void
	 */
	public function testAFailedPageYieldsOneErrorLine(): void {
		$lines = $this->pageLines(new JSONResponse(data: ['message' => 'Register not found'], statusCode: 404));

		$this->assertSame(["{\"error\":\"Register not found\"}\n"], $lines['lines']);
		$this->assertNull($lines['results']);
	}//end testAFailedPageYieldsOneErrorLine()

	/**
	 * A 200 page without a results list is an error line too, with the default message.
	 *
	 * @return void
	 */
	public function testAPageWithoutResultsIsAnError(): void {
		$lines = $this->pageLines(new JSONResponse(data: ['total' => 3]));

		$this->assertSame(["{\"error\":\"listing failed\"}\n"], $lines['lines']);
		$this->assertNull($lines['results']);
	}//end testAPageWithoutResultsIsAnError()

	/**
	 * The draft's version is stamped into @self of an array body.
	 *
	 * @return void
	 */
	public function testADraftIsStampedOnAnArrayBody(): void {
		$version  = ['key' => 'draft-1', 'name' => 'Concept', 'base' => 3];
		$response = new JSONResponse(data: ['id' => 'o-1', '@self' => ['id' => 'o-1']]);

		$stamped = $this->invokeStatic('stampedDraft', $response, $this->draft($version));

		$this->assertSame($response, $stamped);
		$this->assertSame(['id' => 'o-1', '@self' => ['id' => 'o-1', '_version' => $version]], $stamped->getData());
	}//end testADraftIsStampedOnAnArrayBody()

	/**
	 * A body that is not an array is left as it is.
	 *
	 * @return void
	 */
	public function testANonArrayBodyIsLeftAlone(): void {
		$response = new JSONResponse(data: 'plain');

		$stamped = $this->invokeStatic('stampedDraft', $response, $this->draft(['key' => 'draft-1']));

		$this->assertSame('plain', $stamped->getData());
	}//end testANonArrayBodyIsLeftAlone()

	/**
	 * A numeric register in the URL scopes the lookup to that id; a slug does not.
	 *
	 * @return void
	 */
	public function testOnlyANumericRegisterScopesTheLookup(): void {
		$this->assertSame(7, $this->invokeStatic('numericRegisterScope', $this->show('7')));
		$this->assertNull($this->invokeStatic('numericRegisterScope', $this->show('publications')));
	}//end testOnlyANumericRegisterScopesTheLookup()

	/**
	 * A sourced object that is gone answers 404; any other failure is not a stopped-write refusal.
	 *
	 * @return void
	 */
	public function testStoppedWriteRefusalAnswersOnlyItsOwnFailures(): void {
		$method = new ReflectionMethod(ObjectsController::class, 'stoppedWriteRefusal');
		$controller = $this->controller();

		$gone = $method->invoke($controller, new SourcedObjectNotFoundException('The source no longer has it.'));
		$this->assertInstanceOf(JSONResponse::class, $gone);
		$this->assertSame(404, $gone->getStatus());
		$this->assertSame(['error' => 'The source no longer has it.'], $gone->getData());

		$this->assertNull($method->invoke($controller, new \RuntimeException('Unrelated.')));
	}//end testStoppedWriteRefusalAnswersOnlyItsOwnFailures()

	/**
	 * Without a resolved schema there is no draft to read, so the answer is null before any service is asked.
	 *
	 * @return void
	 */
	public function testWithoutASchemaThereIsNoDraft(): void {
		$controller = (new ReflectionClass(ObjectsController::class))->newInstanceWithoutConstructor();
		$services   = new ShowServices(
			$this->createMock(ObjectService::class),
			$this->createMock(PermissionHandler::class),
			$this->createMock(CacheHandlerInterface::class)
		);
		$live = new ShownEntity(new ObjectShow('o-1', ['r', 's'], ['schemaEntity' => null], $services), new ObjectEntity(), []);

		$this->assertNull((new ReflectionMethod(ObjectsController::class, 'draftOf'))->invoke($controller, $live, 'draft-1'));
	}//end testWithoutASchemaThereIsNoDraft()

	/**
	 * Run pageLines to the end.
	 *
	 * @param JSONResponse $response The listing page.
	 *
	 * @return array{lines: list<string>, results: array|null}
	 */
	private function pageLines(JSONResponse $response): array {
		$generator = $this->invokeStatic('pageLines', $response);
		$lines = iterator_to_array($generator, false);

		return ['lines' => $lines, 'results' => $generator->getReturn()];
	}//end pageLines()

	/**
	 * Invoke a private static helper of the controller.
	 *
	 * @param string $name    The helper.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	private function invokeStatic(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectsController::class, $name))->invoke(null, ...$args);
	}//end invokeStatic()

	/**
	 * A draft read with the given version stamp.
	 *
	 * @param array<string, mixed> $version The stamp.
	 *
	 * @return DraftVersionRead
	 */
	private function draft(array $version): DraftVersionRead {
		$class = new ReflectionClass(DraftVersionRead::class);
		$draft = $class->newInstanceWithoutConstructor();
		$class->getConstructor()->invoke($draft, new ObjectEntity(), $version);

		return $draft;
	}//end draft()

	/**
	 * A show request naming the given register.
	 *
	 * @param string $register The register in the URL.
	 *
	 * @return ObjectShow
	 */
	private function show(string $register): ObjectShow {
		$services = new ShowServices(
			$this->createMock(ObjectService::class),
			$this->createMock(PermissionHandler::class),
			$this->createMock(CacheHandlerInterface::class)
		);

		return new ObjectShow('o-1', [$register, 's'], ['register' => $register], $services);
	}//end show()

	/**
	 * A controller over mocks.
	 *
	 * @return ObjectsController
	 */
	private function controller(): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()
}//end class
