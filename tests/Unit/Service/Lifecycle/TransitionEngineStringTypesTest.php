<?php

/**
 * A transition saves a string-typed value as the text it was stored as.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The magic-table read decodes a `type: string` value that holds JSON text
 * (SchemaTypeConverter::convertString()). A bank line keeps its source line as
 * such text, so the line came back with an array where the schema declares a
 * string, and the transition that saved it as read was refused by validation
 * ("Property 'rawPayload' should be type 'string or null' but is 'object'").
 */
class TransitionEngineStringTypesTest extends TestCase {

	private const OBJ = '00000000-0000-0000-0000-0000000000a1';

	/**
	 * The object data the engine handed to saveObject().
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $saved = null;

	/**
	 * An engine over a bank line read with its JSON text decoded.
	 *
	 * @param array<int, array<string, mixed>> $inputs   The transition's declared inputs.
	 * @param bool                             $restorer Whether the engine is given the string-type restorer.
	 *
	 * @return TransitionEngine
	 */
	private function engine(array $inputs = [], bool $restorer = true, ?StringTypedValuesRestorerInterface $double = null): TransitionEngine {
		$line = new ObjectEntity();
		$line->setUuid(self::OBJ);
		$line->setRegister('1');
		$line->setSchema('113');
		$line->setObject(
			[
				'status' => 'unmatched',
				'rawPayload' => ['amount' => 85, 'remittanceInfo' => 'Winter Court WC26-E2E Anna'],
				'counterparty' => ['name' => 'A. Jansen'],
				'note' => 'imported',
			]
		);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($line);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($line): ObjectEntity {
				$this->saved = (is_array($object) === true ? $object : $object->getObject());
				return $line;
			}
		);

		$transition = ['from' => ['unmatched'], 'to' => 'matched'];
		if ($inputs !== []) {
			$transition['inputs'] = $inputs;
		}

		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status', 'transitions' => ['mark-matched' => $transition]]]);
		$schema->setProperties(
			[
				'status' => ['type' => 'string'],
				'rawPayload' => ['type' => 'string'],
				'counterparty' => ['type' => 'object'],
				'note' => ['type' => 'string'],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$permission = $this->createMock(PermissionHandler::class);
		$permission->method('hasPermission')->willReturn(true);

		return new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new TransitionSubjects($objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $schemas, $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $appConfig, $this->createMock(LoggerInterface::class)),
			$permission,
			($double ?? ($restorer === true ? new SchemaTypeConverter() : null))
		));
	}//end engine()

	/**
	 * The decoded string goes back as its JSON text; an object property stays an object.
	 *
	 * @return void
	 */
	public function testAnUntouchedStringIsSavedAsText(): void {
		$this->engine()->transition(self::OBJ, 'mark-matched', []);

		$this->assertIsArray($this->saved);
		$this->assertSame('matched', $this->saved['status']);
		$this->assertIsString($this->saved['rawPayload'], 'validation refuses an array for a string property');
		$this->assertSame(['amount' => 85, 'remittanceInfo' => 'Winter Court WC26-E2E Anna'], json_decode($this->saved['rawPayload'], true));
		$this->assertSame(['name' => 'A. Jansen'], $this->saved['counterparty']);
		$this->assertSame('imported', $this->saved['note']);
	}//end testAnUntouchedStringIsSavedAsText()

	/**
	 * A value the caller sends is the caller's: it is not rewritten, so its own validation stays loud.
	 *
	 * @return void
	 */
	public function testAnInputTheCallerSentIsLeftAsSent(): void {
		$this->engine(inputs: [['field' => 'note', 'required' => true]])->transition(self::OBJ, 'mark-matched', ['note' => ['not' => 'text']]);

		$this->assertIsArray($this->saved);
		$this->assertSame(['not' => 'text'], $this->saved['note']);
		$this->assertIsString($this->saved['rawPayload']);
	}//end testAnInputTheCallerSentIsLeftAsSent()

	/**
	 * Without the restorer the data is saved as read, so the refusal stays loud.
	 *
	 * @return void
	 */
	public function testWithoutTheRestorerTheDataIsSavedAsRead(): void {
		$this->engine(restorer: false)->transition(self::OBJ, 'mark-matched', []);

		$this->assertIsArray($this->saved);
		$this->assertSame('matched', $this->saved['status']);
		$this->assertSame(['amount' => 85, 'remittanceInfo' => 'Winter Court WC26-E2E Anna'], $this->saved['rawPayload']);
	}//end testWithoutTheRestorerTheDataIsSavedAsRead()

	/**
	 * The lifecycle field and the caller's inputs are the keys the move writes: neither is handed to the restorer.
	 *
	 * @return void
	 */
	public function testTheLifecycleFieldAndTheInputsAreNotRestored(): void {
		$double = $this->createMock(StringTypedValuesRestorerInterface::class);
		$double->expects($this->once())->method('restoreStringTypedValues')->willReturnCallback(
			function (array $data, array $properties): array {
				$this->assertSame(['rawPayload', 'counterparty'], array_keys($properties));
				return $data;
			}
		);

		$this->engine(inputs: [['field' => 'note', 'required' => true]], double: $double)
			->transition(self::OBJ, 'mark-matched', ['note' => 'checked']);

		$this->assertSame('matched', $this->saved['status']);
	}//end testTheLifecycleFieldAndTheInputsAreNotRestored()
}//end class
