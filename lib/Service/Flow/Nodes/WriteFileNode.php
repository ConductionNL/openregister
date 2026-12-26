<?php

/**
 * Flow node `openregister.write-file`: write a file onto an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The flow counterpart of the endpoint rule `write_file`. For every item the step
 * writes one file into the object's folder (creating it, or replacing a file of
 * the same name) and adds `writtenFile: {id, name}` to the item. Everything it
 * cannot do fails the step: no object, an empty name or content, content that is
 * not valid base64 when it says it is, no right to change the object, a malware
 * scan that refuses the bytes or cannot run, a refused write. It never completes
 * having written nothing. Like every upload path, the bytes are scanned by
 * files_antivirus before they are written, and the verdict is stored on the file.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use RuntimeException;

/**
 * Writes one file per item onto an object, as the run's acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFileNode implements IFlowNode, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy, WriteFileNodeInterface {

	public const TYPE = 'openregister.write-file';

	/**
	 * The key added to each item's json.
	 */
	public const OUTPUT_KEY = 'writtenFile';

	/**
	 * Content is used as it is.
	 */
	public const ENCODING_TEXT = 'text';

	/**
	 * Content is base64 and decoded before the write.
	 */
	public const ENCODING_BASE64 = 'base64';

	/**
	 * Localiser.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * URL generator for the icon.
	 *
	 * @var IURLGenerator
	 */
	private readonly IURLGenerator $urls;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects      Finds the object and runs as the acting user.
	 * @param FlowFileWrite               $writer       Checks the right, scans the bytes and writes the file.
	 * @param FlowFilePlan                $plan         Turns the items into planned writes.
	 * @param FlowNodePresentation        $presentation Localiser and URL generator.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly FlowFileWrite $writer,
		private readonly FlowFilePlan $plan,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
		$this->urls = $presentation->urls;
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Write a file');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Save content from the item as a file on the object. A file with the same name is replaced.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'filetypes/text.svg');
	}//end getIcon()

	/**
	 * Available to administrator and user flows.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * The config keys the node reads.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function configKeys(): array {
		return ['fileName', 'content', 'encoding', 'uuid', 'share'];
	}//end configKeys()

	/**
	 * The config form.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->fileNameField(),
			[
				'key' => 'content',
				'label' => $this->l10n->t('Content'),
				'type' => 'text',
				'help' => $this->l10n->t('Such as {{document.data}}. Empty uses the item\'s "content" field.'),
			],
			$this->encodingField(),
			$this->objectField(),
			['key' => 'share', 'label' => $this->l10n->t('Share a new file by link'), 'type' => 'boolean'],
		];
	}//end configForm()

	/**
	 * The required file name field.
	 *
	 * @return array<string, mixed>
	 */
	private function fileNameField(): array {
		return [
			'key' => 'fileName',
			'label' => $this->l10n->t('File name'),
			'type' => 'text',
			'required' => true,
			'help' => $this->l10n->t('Such as "receipt-{{number}}.pdf". It can use fields of the item.'),
		];
	}//end fileNameField()

	/**
	 * The encoding choice: text or base64.
	 *
	 * @return array<string, mixed>
	 */
	private function encodingField(): array {
		return [
			'key' => 'encoding',
			'label' => $this->l10n->t('The content is'),
			'type' => 'select',
			'options' => [
				['value' => self::ENCODING_TEXT, 'label' => $this->l10n->t('Text, written as it is')],
				['value' => self::ENCODING_BASE64, 'label' => $this->l10n->t('Base64, decoded first')],
			],
		];
	}//end encodingField()

	/**
	 * The optional object field.
	 *
	 * @return array<string, mixed>
	 */
	private function objectField(): array {
		return [
			'key' => 'uuid',
			'label' => $this->l10n->t('Object'),
			'type' => 'text',
			'help' => $this->l10n->t('Which object gets the file. Leave empty for the object the step receives.'),
		];
	}//end objectField()

	/**
	 * Refuse a config that could never write.
	 *
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the file name is missing or the encoding unknown.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (trim((string)($config['fileName'] ?? '')) === '') {
			throw new InvalidArgumentException('A write-file step needs a "fileName".');
		}

		$encoding = ($config['encoding'] ?? self::ENCODING_TEXT);
		if ($encoding !== '' && in_array($encoding, [self::ENCODING_TEXT, self::ENCODING_BASE64], true) === false) {
			throw new InvalidArgumentException('A write-file step\'s "encoding" must be "text" or "base64".');
		}
	}//end validateConfig()

	/**
	 * Write one file per item.
	 *
	 * @param FlowNodeCall $call The items, config and run context.
	 *
	 * @return array<int, array<string, mixed>> The items, each with `writtenFile`.
	 *
	 * @throws RuntimeException When any write cannot be done.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		if ($items === []) {
			return $items;
		}

		$this->validateConfig(config: $call->config);
		$writes = $this->plan->all(items: $items, config: $call->config);
		$actor  = $this->writer->actingUser(context: $call->context);

		return $this->objects->runAs($actor, fn (): array => $this->writer->writeAll(items: $items, writes: $writes, actor: $actor));
	}//end execute()

	/**
	 * A service task.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Listed with the object nodes.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_OBJECTS;
	}//end getCategory()
}//end class
