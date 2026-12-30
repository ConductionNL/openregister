<?php

/**
 * Unit tests for MdtoSupplements on hand-built informatieobject elements.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMElement;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSupplements;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failing listener, a single element the record already has, and placement past text nodes.
 */
#[CoversClass(\OCA\OpenRegister\Service\Edepot\MdtoSupplements::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter::class)]
#[UsesClass(\OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoSchemaCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoSequencePlacement::class)]
class MdtoSupplementsTest extends TestCase {

	/**
	 * The writer.
	 *
	 * @var MdtoDocumentWriter
	 */
	private MdtoDocumentWriter $writer;

	/**
	 * Set up the writer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->writer = new MdtoDocumentWriter();
	}//end setUp()

	/**
	 * Supplements whose listener runs the given callback.
	 *
	 * @param callable        $listener The listener.
	 * @param LoggerInterface $logger   The logger.
	 *
	 * @return MdtoSupplements
	 */
	private function supplements(callable $listener, LoggerInterface $logger): MdtoSupplements {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($listener): void {
				$listener($event);
			}
		);

		return new MdtoSupplements(dispatcher: $dispatcher, logger: $logger);
	}//end supplements()

	/**
	 * An informatieobject holding a text node and the given child elements.
	 *
	 * @param list<string> $children The child element names.
	 *
	 * @return DOMElement
	 */
	private function root(array $children): DOMElement {
		[$dom, $root] = $this->writer->createDocument(kind: 'informatieobject');
		$root->appendChild($dom->createTextNode("\n  "));
		foreach ($children as $name) {
			$this->writer->text(parent: $root, name: $name, content: 'x');
		}

		return $root;
	}//end root()

	/**
	 * The local names of the root's element children.
	 *
	 * @param DOMElement $root The root.
	 *
	 * @return list<string>
	 */
	private static function names(DOMElement $root): array {
		$names = [];
		foreach ($root->childNodes as $child) {
			if ($child instanceof DOMElement) {
				$names[] = $child->localName;
			}
		}

		return $names;
	}//end names()

	/**
	 * A record.
	 *
	 * @return ObjectEntity
	 */
	private static function record(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('rec-1');
		return $object;
	}//end record()

	/**
	 * A record's own aggregatieniveau wins over a supplement, and that is logged.
	 *
	 * @return void
	 */
	public function testTheRecordsOwnSingleElementIsKept(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[MdtoSupplements] Kept the record\'s own {element}; the supplement from {source} was not added',
			['element' => 'aggregatieniveau', 'source' => 'filinq', 'uuid' => 'rec-1']
		);
		$logger->expects($this->never())->method('warning');

		$root = $this->root(children: ['identificatie', 'aggregatieniveau']);
		$this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				$event->addElement('aggregatieniveau', 'Dossier', 'filinq');
			},
			$logger
		)->apply(object: self::record(), root: $root);

		self::assertSame(['identificatie', 'aggregatieniveau'], self::names(root: $root));
	}//end testTheRecordsOwnSingleElementIsKept()

	/**
	 * A single element the record lacks is placed past text nodes, then dropped when the document does not validate.
	 *
	 * @return void
	 */
	public function testAMissingSingleElementIsTriedAndDroppedWhenInvalid(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->once())->method('warning')->with(
			'[MdtoSupplements] Dropped the {element} supplement from {source}: the MDTO document would not validate ({errors})',
			$this->callback(
				static fn (array $context): bool => $context['element'] === 'activiteit' && $context['source'] === 'app'
					&& $context['uuid'] === 'rec-1' && $context['errors'] !== ''
			)
		);

		$root = $this->root(children: ['naam', 'waardering']);
		$this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				$event->addElement('activiteit', ['verwijzingNaam' => 'Behandelen'], 'app');
			},
			$logger
		)->apply(object: self::record(), root: $root);

		self::assertSame(['naam', 'waardering'], self::names(root: $root));
	}//end testAMissingSingleElementIsTriedAndDroppedWhenInvalid()

	/**
	 * A listener that throws is logged; what it added before still gets written (and checked).
	 *
	 * @return void
	 */
	public function testAFailingListenerIsLoggedAndItsEarlierElementsStillCount(): void {
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context['message'] ?? $context['element'] ?? null];
			}
		);

		$root = $this->root(children: ['naam']);
		$this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				$event->addElement('omschrijving', 'Extra', 'app');
				throw new RuntimeException('listener broke');
			},
			$logger
		)->apply(object: self::record(), root: $root);

		self::assertSame(
			[
				['[MdtoSupplements] A supplement listener failed: {message}', 'listener broke'],
				['[MdtoSupplements] Dropped the {element} supplement from {source}: the MDTO document would not validate ({errors})', 'omschrijving'],
			],
			$warnings
		);
	}//end testAFailingListenerIsLoggedAndItsEarlierElementsStillCount()
}//end class
