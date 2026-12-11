<?php

/**
 * Every concrete flow node describes itself: id, name, description, icon and, where it has one, its form.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The palette reads these through the registry by interface; here each node class is built and asked directly.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowNodeDescriptorsTest extends TestCase {
	private const NODES_DIR = __DIR__.'/../../../../../lib/Service/Flow/Nodes';

	/**
	 * Every concrete IFlowNode class in lib/Service/Flow/Nodes.
	 *
	 * @return array<string, array{0: class-string<IFlowNode>}>
	 */
	public static function nodeClasses(): array {
		$classes = [];
		foreach (glob(self::NODES_DIR.'/*.php') ?: [] as $file) {
			$class = 'OCA\\OpenRegister\\Service\\Flow\\Nodes\\'.basename($file, '.php');
			if (class_exists($class) === false) {
				continue;
			}

			$reflection = new ReflectionClass($class);
			if ($reflection->isAbstract() === true || $reflection->implementsInterface(IFlowNode::class) === false) {
				continue;
			}

			$classes[basename($file, '.php')] = [$class];
		}

		ksort($classes);
		return $classes;
	}

	/**
	 * Build a node with a test double for every constructor argument.
	 *
	 * @param class-string<IFlowNode> $class
	 */
	private function node(string $class): IFlowNode {
		$node = $this->built($class);
		$this->assertInstanceOf(IFlowNode::class, $node);
		return $node;
	}

	/**
	 * Construct a class whose arguments are mocks, the shared IL10N/IURLGenerator stand-ins,
	 * or (a final parameter object) built the same way.
	 *
	 * @param class-string $class
	 */
	private function built(string $class): object {
		$arguments = [];
		$constructor = (new ReflectionClass($class))->getConstructor();
		foreach ($constructor?->getParameters() ?? [] as $parameter) {
			if ($parameter->isDefaultValueAvailable() === true) {
				break;
			}

			$type = $parameter->getType();
			if (($type instanceof ReflectionNamedType) === false || $type->isBuiltin() === true) {
				$this->fail($class.' takes an argument this test cannot build: $'.$parameter->getName());
			}

			$arguments[] = $this->double($type->getName());
		}

		return new $class(...$arguments);
	}

	/**
	 * The shared translator or URL generator, a mock, or a built final class.
	 *
	 * @param class-string $type
	 */
	private function double(string $type): object {
		if ($type === IL10N::class) {
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
			$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $count): string => $count === 1 ? $one : $many);
			return $l10n;
		}

		if ($type === IURLGenerator::class) {
			$urls = $this->createMock(IURLGenerator::class);
			$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/'.$app.'/img/'.$image);
			return $urls;
		}

		if ((new ReflectionClass($type))->isFinal() === true) {
			return $this->built($type);
		}

		return $this->createMock($type);
	}

	/**
	 * @param class-string<IFlowNode> $class
	 */
	#[DataProvider('nodeClasses')]
	public function testTheNodeDescribesItself(string $class): void {
		$node = $this->node($class);

		$id = $node->getId();
		$this->assertMatchesRegularExpression('/^[a-z][A-Za-z0-9]*([._-][A-Za-z0-9]+)*$/', $id, $class.' id');
		$type = (new ReflectionClass($class))->getConstant('TYPE');
		if (is_string($type) === true) {
			$this->assertSame($type, $id, $class.' answers its TYPE');
		}

		$name = $node->getDisplayName();
		$this->assertNotSame('', trim($name), $class.' name');
		$this->assertSame(trim($name), $name, $class.' name is trimmed');
		$this->assertSame(mb_strtoupper(mb_substr($name, 0, 1)), mb_substr($name, 0, 1), $class.' name starts with a capital');

		$this->assertNotSame('', trim($node->getDescription()), $class.' description');
		$this->assertNotSame('', trim($node->getIcon()), $class.' icon');
	}

	/**
	 * @param class-string<IFlowNode> $class
	 */
	#[DataProvider('nodeClasses')]
	public function testTheFormOffersOnlyKeysTheNodeReads(string $class): void {
		$node = $this->node($class);
		if (method_exists($node, 'configForm') === false || method_exists($node, 'configKeys') === false) {
			$this->assertTrue(true);
			return;
		}

		$keys = $node->configKeys();
		foreach ($node->configForm() as $field) {
			$key = is_array($field) === true ? ($field['key'] ?? null) : ($field->key ?? null);
			$this->assertContains($key, $keys, $class.' form field '.var_export($key, true));
		}
	}

	public function testNoTwoNodesShareAnId(): void {
		$ids = [];
		foreach (self::nodeClasses() as [$class]) {
			$ids[$class] = $this->node($class)->getId();
		}

		$this->assertGreaterThan(20, count($ids));
		$this->assertSame(array_values(array_unique($ids)), array_values($ids), 'duplicate ids: '.json_encode(array_diff_assoc($ids, array_unique($ids))));
	}
}
