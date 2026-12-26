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
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\WorkflowEngine\IManager;
use RuntimeException;
use Throwable;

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
	 * @param ObjectUpdateRightsInterface $rights       Whether the acting user may change the object.
	 * @param ObjectFileWriterInterface   $files        Writes the file.
	 * @param IUserManager                $userManager  Resolves the acting user.
	 * @param FlowNodePresentation        $presentation Localiser and URL generator.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes before the write; without it nothing is written.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly ObjectFileWriterInterface $files,
		private readonly IUserManager $userManager,
		FlowNodePresentation $presentation,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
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
		$writes = $this->planAll(items: $items, config: $call->config);
		$actor  = $this->actingUser(context: $call->context);

		return $this->objects->runAs($actor, fn (): array => $this->writeAll(items: $items, writes: $writes, actor: $actor));
	}//end execute()

	/**
	 * Plan every item before the first write, so one bad item writes nothing.
	 *
	 * @param array<int, mixed>    $items  The items.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return array<int|string, array{uuid: string, name: string, content: string, share: bool}>
	 */
	private function planAll(array $items, array $config): array {
		$writes = [];
		foreach ($items as $index => $item) {
			$writes[$index] = $this->planFor(index: (string)$index, json: self::jsonOf(item: $item), config: $config);
		}

		return $writes;
	}//end planAll()

	/**
	 * Do the planned writes and report each file on its item.
	 *
	 * @param array<int, mixed>                                                               $items  The items.
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function writeAll(array $items, array $writes, IUser $actor): array {
		foreach ($writes as $index => $write) {
			$json = (array)($items[$index][FlowItems::JSON] ?? []);
			$json[self::OUTPUT_KEY] = $this->write(write: $write, actor: $actor);
			$items[$index][FlowItems::JSON] = $json;
		}

		return $items;
	}//end writeAll()

	/**
	 * The json of one item, or an empty array when it has none.
	 *
	 * @param mixed $item The item.
	 *
	 * @return array<string, mixed>
	 */
	private static function jsonOf(mixed $item): array {
		if (is_array($item) === true && is_array($item[FlowItems::JSON] ?? null) === true) {
			return $item[FlowItems::JSON];
		}

		return [];
	}//end jsonOf()

	/**
	 * What one item writes: the object, the file name, the decoded content and whether a new file is shared.
	 *
	 * @param string               $index  The item's position, for messages.
	 * @param array<string, mixed> $json   The item's json.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return array{uuid: string, name: string, content: string, share: bool}
	 *
	 * @throws RuntimeException When the item names no object, the name or content is empty, or base64 is invalid.
	 */
	private function planFor(string $index, array $json, array $config): array {
		$uuid = self::targetOf(json: $json, configured: ($config['uuid'] ?? null));
		if ($uuid === '') {
			throw new RuntimeException(
				$this->l10n->t('Item %s names no object to write the file on: it has no uuid and the step names none.', [$index])
			);
		}

		$name = trim(basename(str_replace('\\', '/', (string)FlowValueTemplate::render((string)$config['fileName'], $json))));
		if ($name === '' || $name === '.' || $name === '..') {
			throw new RuntimeException($this->l10n->t('The file name is empty for object %s.', [$uuid]));
		}

		$content = $this->contentFor(json: $json, config: $config, name: $name, uuid: $uuid);

		return ['uuid' => $uuid, 'name' => $name, 'content' => $content, 'share' => (($config['share'] ?? false) === true)];
	}//end planFor()

	/**
	 * The content one item writes: the step's content template, else the item's `content`, base64-decoded when the step says so.
	 *
	 * @param array<string, mixed> $json   The item's JSON.
	 * @param array<string, mixed> $config The node config.
	 * @param string               $name   The file name, for messages.
	 * @param string               $uuid   The object's uuid, for messages.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When there is no content or base64 is invalid.
	 */
	private function contentFor(array $json, array $config, string $name, string $uuid): string {
		$content = self::rawContent(json: $json, config: $config);
		if (is_scalar($content) === false || (string)$content === '') {
			throw new RuntimeException($this->l10n->t('There is no content to write as "%s" on object %s.', [$name, $uuid]));
		}

		if (($config['encoding'] ?? self::ENCODING_TEXT) === self::ENCODING_BASE64) {
			return $this->decodedBase64(content: (string)$content, name: $name);
		}

		return (string)$content;
	}//end contentFor()

	/**
	 * The step's content template rendered against the item, else the item's own `content`.
	 *
	 * @param array<string, mixed> $json   The item's JSON.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return mixed
	 */
	private static function rawContent(array $json, array $config): mixed {
		if (is_string($config['content'] ?? null) === true && trim($config['content']) !== '') {
			return FlowValueTemplate::render($config['content'], $json);
		}

		return $json['content'] ?? null;
	}//end rawContent()

	/**
	 * Strictly decoded base64 content.
	 *
	 * @param string $content The base64 text.
	 * @param string $name    The file name, for messages.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the content is not valid base64 or decodes to nothing.
	 */
	private function decodedBase64(string $content, string $name): string {
		$decoded = base64_decode($content, true);
		if ($decoded === false || $decoded === '') {
			throw new RuntimeException($this->l10n->t('The content for "%s" is not valid base64.', [$name]));
		}

		return $decoded;
	}//end decodedBase64()

	/**
	 * Write one file, after checking the acting user may change the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 * @param IUser                                                           $actor The acting user.
	 *
	 * @return array{id: int, name: string}
	 *
	 * @throws RuntimeException When the object cannot be found or changed, or the write fails.
	 */
	private function write(array $write, IUser $actor): array {
		$this->assertMayWrite(uuid: $write['uuid'], actor: $actor);
		$verdict = $this->scanned(write: $write);
		$file    = $this->stored(write: $write);
		$this->malwareCheck?->record(fileId: (int)$file->getId(), verdict: $verdict);

		return ['id' => (int)$file->getId(), 'name' => (string)$file->getName()];
	}//end write()

	/**
	 * Refuse when the acting user may not change the object; a failing rights check counts as no right.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the acting user may not change the object.
	 */
	private function assertMayWrite(string $uuid, IUser $actor): void {
		try {
			$mayWrite = $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException($this->l10n->t('This flow run may not change object %s, so it cannot write a file on it.', [$uuid]));
		}
	}//end assertMayWrite()

	/**
	 * Write the scanned bytes onto the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return File The written file.
	 *
	 * @throws RuntimeException When the object cannot be found or the write fails.
	 */
	private function stored(array $write): File {
		try {
			$object = $this->objects->findSilent(id: $write['uuid']);
			if ($write['share'] === true) {
				return $this->files->writeSharedObjectFile(object: $object, fileName: $write['name'], content: $write['content']);
			}

			return $this->files->writeObjectFile(object: $object, fileName: $write['name'], content: $write['content']);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" could not be written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end stored()

	/**
	 * Scan the bytes as every upload is scanned; a refusal or a missing scanner fails the step.
	 *
	 * @param array{uuid: string, name: string, content: string} $write The planned write.
	 *
	 * @return array<string, mixed> The verdict.
	 *
	 * @throws RuntimeException When the bytes are refused or cannot be scanned.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	private function scanned(array $write): array {
		try {
			if ($this->malwareCheck === null) {
				throw new UploadScanUnavailable();
			}

			return $this->malwareCheck->scanBytes(fileName: $write['name'], bytes: $write['content']);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" was not written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end scanned()

	/**
	 * The object an item points at: the configured template, else its uuid, else its `@self.id`.
	 *
	 * @param array<string, mixed> $json       The item's json.
	 * @param mixed                $configured The step's `uuid` config.
	 *
	 * @return string The uuid, or '' when there is none.
	 */
	private static function targetOf(array $json, mixed $configured): string {
		if (is_string($configured) === true && trim($configured) !== '') {
			return trim((string)FlowValueTemplate::render($configured, $json));
		}

		$own = trim((string)($json['uuid'] ?? ''));
		if ($own !== '') {
			return $own;
		}

		$envelope = ($json['@self'] ?? null);
		if (is_array($envelope) === true && is_scalar($envelope['id'] ?? null) === true) {
			return trim((string)$envelope['id']);
		}

		return '';
	}//end targetOf()

	/**
	 * The user the run acts as.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts as nobody, or as a disabled or unknown account.
	 */
	private function actingUser(array $context): IUser {
		$uid = self::actingUid(context: $context);
		if ($uid === '') {
			throw new RuntimeException(
				$this->l10n->t('This flow run acts as nobody, so a write-file step cannot write anything. Set who the flow runs as.')
			);
		}

		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException($this->l10n->t('This flow run acts as "%s", which is not an enabled user account.', [$uid]));
		}

		return $user;
	}//end actingUser()

	/**
	 * The uid the run acts as: `runAs`, else `triggeredBy`.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string The uid, or '' when the run acts as nobody.
	 */
	private static function actingUid(array $context): string {
		foreach (['runAs', 'triggeredBy'] as $key) {
			$uid = trim((string)($context[$key] ?? ''));
			if ($uid !== '') {
				return $uid;
			}
		}

		return '';
	}//end actingUid()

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
