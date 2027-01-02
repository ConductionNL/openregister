<?php

/**
 * Moves the managed document tree to a root on another storage.
 *
 * Register by register: hold uploads off, copy every folder and file with its
 * earlier versions oldest first, verify each copy by SHA-256, recreate the
 * shares with the same token and copy the system tags, rewrite every reference
 * in DocumentReferenceMap from the old id to the new one, and only then mark the
 * register switched. A register where any of that fails is refused: its
 * references stay on the old ids and nothing is deleted. When every register is
 * switched the root follows, and the old tree is kept, renamed, until a purge
 * finds every file in it mapped to a verified copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use OCA\OpenRegister\Db\DocumentMove;
use OCA\OpenRegister\Db\Register;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use RuntimeException;

/**
 * The move of an existing corpus into a new store.
 *
 * @spec openspec/specs/file-actions/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One move, kept in one place so its fail-closed order is readable.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyMethods)          Each step of the fail-closed order is its own small method.
 * @SuppressWarnings(PHPMD.StaticAccess)            DocumentCopyRun::key() is a pure key builder.
 */
class DocumentStoreMove {

	/**
	 * App config key holding the renamed old root, until it is purged.
	 */
	public const MOVED_FROM_KEY = 'document_store_moved_from';

	/**
	 * Recreates the shares and copies the system tags of the moved nodes.
	 *
	 * @var DocumentShareCarrier
	 */
	private readonly DocumentShareCarrier $shareCarrier;

	/**
	 * Rewrites the reference columns from old node ids to new ones.
	 *
	 * @var DocumentColumnRewriter
	 */
	private readonly DocumentColumnRewriter $columnRewriter;

	/**
	 * Reads and writes the mapping rows of the move.
	 *
	 * @var DocumentMoveLedger
	 */
	private readonly DocumentMoveLedger $ledger;

	/**
	 * Constructor.
	 *
	 * @param DocumentStoreMoveRecords  $records  The current root, the recorded mapping, the upload guard and the registers.
	 * @param DocumentStoreMoveContent  $content  The reference columns, earlier versions and the object rewrite.
	 * @param DocumentStoreMovePlatform $platform Files, app config, database, shares and tags.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStoreMoveRecords $records,
		private readonly DocumentStoreMoveContent $content,
		private readonly DocumentStoreMovePlatform $platform,
	) {
		$this->shareCarrier   = new DocumentShareCarrier(platform: $platform);
		$this->ledger         = new DocumentMoveLedger(records: $records);
		$this->columnRewriter = new DocumentColumnRewriter(content: $content, platform: $platform);
	}//end __construct()

	/**
	 * Run the move.
	 *
	 * @param DocumentStoreMoveOptions $options Target, register, dry run, without earlier versions.
	 *
	 * @return array{outcomes: list<DocumentMoveOutcome>, rootSwitched: bool}
	 *
	 * @throws RuntimeException When the target is missing, not a folder, or on the current root's storage.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function move(DocumentStoreMoveOptions $options): array {
		$root = $this->targetRoot(options: $options);
		$target = new DocumentMoveTarget(root: $root, keepsVersions: $this->content->versions->keepsVersions(folder: $root), options: $options);

		$outcomes = [];
		foreach ($this->selectedRegisters(options: $options) as $register) {
			$outcomes[] = $this->moveRegister(register: $register, target: $target);
		}

		$switched = false;
		if ($options->dryRun === false) {
			$switched = $this->switchRoot(target: $options->targetPath());
		}

		return ['outcomes' => $outcomes, 'rootSwitched' => $switched];
	}//end move()

	/**
	 * The registers the run covers: every register, or only the one the options name.
	 *
	 * @param DocumentStoreMoveOptions $options The run's switches.
	 *
	 * @return list<Register>
	 */
	private function selectedRegisters(DocumentStoreMoveOptions $options): array {
		if ($options->registerId === null) {
			return $this->allRegisters();
		}

		return array_values(
			array_filter(
				$this->allRegisters(),
				static fn (Register $register): bool => (int)$register->getId() === $options->registerId
			)
		);
	}//end selectedRegisters()

	/**
	 * Move one register: copy, shares and tags, references, switch.
	 *
	 * @param Register           $register The register.
	 * @param DocumentMoveTarget $target   The target root, whether it keeps earlier versions, and the run's switches.
	 *
	 * @return DocumentMoveOutcome
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function moveRegister(Register $register, DocumentMoveTarget $target): DocumentMoveOutcome {
		$outcome = $this->newOutcome(register: $register, target: $target);
		$source = $this->sourceToMove(register: $register, outcome: $outcome);
		if ($source === null) {
			return $outcome;
		}

		if ($target->options->dryRun === true) {
			$this->survey(folder: $source, dryRun: ['target' => $target, 'outcome' => $outcome]);
			return $outcome;
		}

		$move = new DocumentRegisterMove(register: $register, outcome: $outcome);
		$this->underGuard(registerId: $outcome->registerId, move: fn () => $this->moveGuarded(move: $move, target: $target));

		return $outcome;
	}//end moveRegister()

	/**
	 * Run a register's move while its write guard is up, and take the guard down however the move ends.
	 *
	 * @param int      $registerId The register's id.
	 * @param callable $move       The move.
	 *
	 * @return void
	 */
	private function underGuard(int $registerId, callable $move): void {
		$this->records->guard->begin(registerId: $registerId);
		try {
			$move();
		} finally {
			$this->records->guard->end(registerId: $registerId);
		}
	}//end underGuard()

	/**
	 * The register's folder to move; null, with the outcome saying why, when it has none or is switched.
	 *
	 * @param Register            $register The register.
	 * @param DocumentMoveOutcome $outcome  Noted or marked already switched.
	 *
	 * @return Folder|null
	 */
	private function sourceToMove(Register $register, DocumentMoveOutcome $outcome): ?Folder {
		$source = $this->registerFolder(register: $register);
		if ($source === null) {
			$outcome->notes[] = 'The register holds no documents.';
			return null;
		}

		if ($this->ledger->isSwitched(registerId: $outcome->registerId, folderId: (int)$source->getId()) === true) {
			$outcome->state = DocumentMoveOutcome::ALREADY_SWITCHED;
			return null;
		}

		return $source;
	}//end sourceToMove()

	/**
	 * The outcome a register's move starts from: switched, or a dry run.
	 *
	 * @param Register           $register The register.
	 * @param DocumentMoveTarget $target   The run's switches.
	 *
	 * @return DocumentMoveOutcome
	 */
	private function newOutcome(Register $register, DocumentMoveTarget $target): DocumentMoveOutcome {
		$state = DocumentMoveOutcome::SWITCHED;
		if ($target->options->dryRun === true) {
			$state = DocumentMoveOutcome::DRY_RUN;
		}

		return new DocumentMoveOutcome(registerId: (int)$register->getId(), name: (string)$register->getTitle(), state: $state);
	}//end newOutcome()

	/**
	 * Copy, shares and tags, references, switch: each step only while nothing refused the register.
	 *
	 * @param DocumentRegisterMove $move   The register, its uploads held off, and its counts and refusals.
	 * @param DocumentMoveTarget   $target The target root, whether it keeps earlier versions, and the run's switches.
	 *
	 * @return void
	 */
	private function moveGuarded(DocumentRegisterMove $move, DocumentMoveTarget $target): void {
		$outcome = $move->outcome;
		$copy    = $this->copyRegister(move: $move, target: $target);
		if ($outcome->isRefused() === false) {
			$outcome->shares = $this->recreateShares(pairs: $copy['pairs'], outcome: $outcome);
		}

		if ($outcome->isRefused() === false) {
			$outcome->objects = $this->rewriteReferences(move: $move, copy: $copy);
		}

		if ($outcome->isRefused() === false) {
			$this->records->moves->switchRegister(registerId: $outcome->registerId, at: new DateTime());
		}
	}//end moveGuarded()

	/**
	 * Copy a register's folder tree into the target root and verify every copy.
	 *
	 * Earlier versions are written oldest first, then the current bytes, so the
	 * copy's own versions follow the source's order; the original version times
	 * are recorded in the mapping. A file already verified by an earlier run is
	 * not copied again.
	 *
	 * Versioned files are copied without their versions to a target that keeps none only when the
	 * run's options say so (withoutVersions).
	 *
	 * @param DocumentRegisterMove $move   The register, and its counts and refusals.
	 * @param DocumentMoveTarget   $target The target root, whether it keeps earlier versions, and the run's switches.
	 *
	 * @return array{moved: array<int, int>, kinds: array<int, string>, pairs: list<array{0: Node, 1: Node}>, withoutVersions: array<int, int>}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function copyRegister(DocumentRegisterMove $move, DocumentMoveTarget $target): array {
		$copy = ['moved' => [], 'kinds' => [], 'pairs' => [], 'withoutVersions' => []];
		$source = $this->registerFolder(register: $move->register);
		if ($source === null) {
			return $copy;
		}

		$run = $this->newCopyRun(move: $move, target: $target);
		$into = new DocumentCopyInto(parent: $target->root, run: $run);
		if ($this->isForeign(source: $source, target: $into) === true) {
			$move->outcome->refuse(reason: $this->foreignReason(source: $source));
			return $copy;
		}

		$this->copyFolder(folder: $source, into: $into);

		return ['moved' => $run->moved, 'kinds' => $run->kinds, 'pairs' => $run->pairs, 'withoutVersions' => $run->withoutVersions];
	}//end copyRegister()

	/**
	 * A register's copy run, holding the mapping rows earlier runs recorded.
	 *
	 * @param DocumentRegisterMove $move   The register, and its counts and refusals.
	 * @param DocumentMoveTarget   $target Whether the target keeps earlier versions, and the run's switches.
	 *
	 * @return DocumentCopyRun
	 */
	private function newCopyRun(DocumentRegisterMove $move, DocumentMoveTarget $target): DocumentCopyRun {
		$registerId = (int)$move->register->getId();
		return new DocumentCopyRun(
			registerId: $registerId,
			rows: $this->ledger->indexRows(registerId: $registerId),
			keepsVersions: $target->keepsVersions,
			allowWithoutVersions: $target->options->withoutVersions,
			outcome: $move->outcome,
		);
	}//end newCopyRun()

	/**
	 * Why a target folder of the register's name stops the register.
	 *
	 * @param Folder $source The register's folder.
	 *
	 * @return string
	 */
	private function foreignReason(Folder $source): string {
		return sprintf(
			'%s: the target already holds a folder "%s" this installation did not copy there; it may hold another installation\'s documents.',
			$source->getPath(),
			$source->getName()
		);
	}//end foreignReason()

	/**
	 * Recreate every user, group and link share and copy the system tags.
	 *
	 * Every share is read first: a password-protected link share refuses the
	 * register before anything is created. A link share keeps its token, so the
	 * public link a reader holds serves the copy.
	 *
	 * @param list<array{0: Node, 1: Node}> $pairs   Old node => its verified copy.
	 * @param DocumentMoveOutcome           $outcome Counts and refusals.
	 *
	 * @return int The shares recreated.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function recreateShares(array $pairs, DocumentMoveOutcome $outcome): int {
		return $this->shareCarrier->recreateShares(pairs: $pairs, outcome: $outcome);
	}//end recreateShares()

	/**
	 * Rewrite every reference to a moved node, in one transaction for the register.
	 *
	 * @param DocumentRegisterMove $move The register, and its outcome, refused when the rewrite fails.
	 * @param array                $copy What copyRegister() returned: moved, kinds and withoutVersions.
	 *
	 * @psalm-param array{moved: array<int, int>, kinds: array<int, string>, withoutVersions: array<int, int>} $copy
	 *
	 * @return int The objects changed; 0 when the rewrite was rolled back.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function rewriteReferences(DocumentRegisterMove $move, array $copy): int {
		$db = $this->platform->db;
		$db->beginTransaction();
		try {
			$this->columnRewriter->rewrite(copy: $copy);
			$changed = $this->content->objects->rewrite(register: $move->register, moved: $copy['moved'], withoutVersions: $copy['withoutVersions']);
			$db->commit();
		} catch (\Throwable $e) {
			$db->rollBack();
			$move->outcome->refuse(reason: sprintf('The references could not be rewritten: %s', $e->getMessage()));
			return 0;
		}

		return $changed;
	}//end rewriteReferences()

	/**
	 * Point the root at the target once every register is switched, and rename the old root.
	 *
	 * @param string $target The target root's path in the openregister account's home.
	 *
	 * @return bool Whether the root switched.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function switchRoot(string $target): bool {
		if ($this->everyRegisterSwitched() === false) {
			return false;
		}

		$oldRoot = $this->records->store->rootFolder();
		$renamed = $this->renamedRootName(oldName: $this->records->store->root());
		$this->platform->appConfig->setValueString('openregister', DocumentStore::ROOT_KEY, trim($target, " \t/"));
		$oldRoot->move($this->home()->getPath() . '/' . $renamed);
		$this->platform->appConfig->setValueString('openregister', self::MOVED_FROM_KEY, $renamed);

		return true;
	}//end switchRoot()

	/**
	 * Whether every register with a folder on the current root is switched.
	 *
	 * @return bool
	 */
	private function everyRegisterSwitched(): bool {
		foreach ($this->allRegisters() as $register) {
			$folder = $this->registerFolder(register: $register);
			if ($folder !== null && $this->ledger->isSwitched(registerId: (int)$register->getId(), folderId: (int)$folder->getId()) === false) {
				return false;
			}
		}

		return true;
	}//end everyRegisterSwitched()

	/**
	 * The free name, beside the old root, that the old root is renamed to.
	 *
	 * @param string $oldName The old root's path in the home.
	 *
	 * @return string
	 */
	private function renamedRootName(string $oldName): string {
		$parent = '';
		if (str_contains($oldName, '/') === true) {
			$parent = dirname($oldName) . '/';
		}

		$wanted = sprintf('%s (moved %s)', basename($oldName), (new DateTime())->format('Y-m-d'));
		return $parent . $this->freeName(name: $wanted, parent: $parent);
	}//end renamedRootName()

	/**
	 * Delete the renamed old root, only when every file and folder in it has a switched copy.
	 *
	 * @return array{deleted: bool, path: string|null, unmapped: list<string>}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function purge(): array {
		$path = $this->platform->appConfig->getValueString('openregister', self::MOVED_FROM_KEY, '');
		if ($path === '' || $this->home()->nodeExists($path) === false) {
			return ['deleted' => false, 'path' => null, 'unmapped' => []];
		}

		$tree = $this->home()->get($path);
		$unmapped = $this->unmappedIn(tree: $tree);
		if ($unmapped !== []) {
			return ['deleted' => false, 'path' => $path, 'unmapped' => $unmapped];
		}

		$tree->delete();
		$this->platform->appConfig->deleteKey('openregister', self::MOVED_FROM_KEY);
		return ['deleted' => true, 'path' => $path, 'unmapped' => []];
	}//end purge()

	/**
	 * The paths in the old tree with no switched copy; none when the tree is not a folder.
	 *
	 * @param Node $tree The renamed old root.
	 *
	 * @return list<string>
	 */
	private function unmappedIn(Node $tree): array {
		if ($tree instanceof Folder === false) {
			return [];
		}

		return $this->collectUnmapped(folder: $tree, switched: $this->records->moves->switchedOldIds());
	}//end unmappedIn()

	/**
	 * The target root, refused when missing, not a folder, or on the current root's storage.
	 *
	 * @param DocumentStoreMoveOptions $options The run's switches.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When the target cannot take the documents.
	 */
	private function targetRoot(DocumentStoreMoveOptions $options): Folder {
		$path = $options->targetPath();
		$this->assertTargetPath(path: $path);
		$target = $this->existingFolder(path: $path);
		$current = $this->records->store->rootFolder();
		if ((string)$target->getStorage()->getId() === (string)$current->getStorage()->getId()) {
			throw new RuntimeException(sprintf('The target "%s" is on the same storage as the current root; mount a different store.', $path));
		}

		return $target;
	}//end targetRoot()

	/**
	 * The folder at a path in the home.
	 *
	 * @param string $path The path in the openregister account's home.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When nothing is there, or it is not a folder.
	 */
	private function existingFolder(string $path): Folder {
		$home = $this->home();
		if ($home->nodeExists($path) === false) {
			throw new RuntimeException(sprintf('The target "%s" does not exist: mount the new store for the openregister account first.', $path));
		}

		$target = $home->get($path);
		if ($target instanceof Folder === false) {
			throw new RuntimeException(sprintf('The target "%s" is not a folder.', $path));
		}

		return $target;
	}//end existingFolder()

	/**
	 * Refuse a target path that leaves the home, or is the current root or inside it.
	 *
	 * @param string $path The target's path in the openregister account's home.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the path cannot be a target.
	 */
	private function assertTargetPath(string $path): void {
		if ($path === '' || in_array('..', explode('/', $path), true) === true) {
			throw new RuntimeException('The target must be a folder path in the openregister account\'s home.');
		}

		$root = $this->records->store->root();
		if ($path === $root || str_starts_with($path . '/', $root . '/') === true) {
			throw new RuntimeException('The target must not be the current root or a folder inside it.');
		}
	}//end assertTargetPath()

	/**
	 * Whether the target holds a folder of the register's name that no earlier run of this move made.
	 *
	 * @param Folder           $source The register's folder.
	 * @param DocumentCopyInto $target The target root, in the register's run.
	 *
	 * @return bool
	 */
	private function isForeign(Folder $source, DocumentCopyInto $target): bool {
		if ($target->parent->nodeExists($source->getName()) === false) {
			return false;
		}

		$row = ($target->run->rows[DocumentCopyRun::key(kind: DocumentMove::KIND_FOLDER, oldId: (int)$source->getId())] ?? null);
		return $row === null || (int)$row->getNewId() !== (int)$target->parent->get($source->getName())->getId();
	}//end isForeign()

	/**
	 * Copy one folder into a parent and walk its children.
	 *
	 * @param Folder           $folder The source folder.
	 * @param DocumentCopyInto $into   Where its copy goes, in the register's run.
	 *
	 * @return void
	 */
	private function copyFolder(Folder $folder, DocumentCopyInto $into): void {
		$run = $into->run;
		$copy = $this->folderCopy(name: $folder->getName(), parent: $into->parent);
		$this->ledger->record(run: $run, entry: $this->ledger->verifiedFolder(oldId: (int)$folder->getId(), newId: (int)$copy->getId()));
		$run->map(pair: [$folder, $copy], kind: DocumentReferenceMap::KIND_FOLDER);
		$run->outcome->folders++;
		$this->copyChildren(folder: $folder, into: $into->in(parent: $copy));
	}//end copyFolder()

	/**
	 * Copy a folder's subfolders and files into its copy.
	 *
	 * @param Folder           $folder The source folder.
	 * @param DocumentCopyInto $into   Its copy, in the register's run.
	 *
	 * @return void
	 */
	private function copyChildren(Folder $folder, DocumentCopyInto $into): void {
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof Folder === true) {
				$this->copyFolder(folder: $child, into: $into);
				continue;
			}

			if ($child instanceof File === true) {
				$this->copyFile(file: $child, into: $into);
			}
		}
	}//end copyChildren()

	/**
	 * The folder of that name in the parent, created when there is none.
	 *
	 * @param string $name   The folder's name.
	 * @param Folder $parent Where it goes.
	 *
	 * @return Folder
	 */
	private function folderCopy(string $name, Folder $parent): Folder {
		$copy = null;
		if ($parent->nodeExists($name) === true) {
			$copy = $parent->get($name);
		}

		if ($copy instanceof Folder === false) {
			$copy = $parent->newFolder($name);
		}

		return $copy;
	}//end folderCopy()

	/**
	 * Copy one file with its earlier versions and verify it.
	 *
	 * @param File             $file The source file.
	 * @param DocumentCopyInto $into Where its copy goes, in the register's run.
	 *
	 * @return void
	 */
	private function copyFile(File $file, DocumentCopyInto $into): void {
		$done = $this->verifiedCopy(file: $file, into: $into);
		if ($done !== null) {
			$into->run->map(pair: [$file, $done], kind: DocumentReferenceMap::KIND_FILE);
			return;
		}

		$verified = $this->tryCopy(file: $file, into: $into);
		if ($verified !== null) {
			$this->recordVerifiedFile(run: $into->run, verified: $verified);
		}
	}//end copyFile()

	/**
	 * Copy and verify one file; a failure refuses the register and is recorded.
	 *
	 * @param File             $file The source file.
	 * @param DocumentCopyInto $into Where its copy goes, in the register's run.
	 *
	 * @return array{source: File, copy: File, sha: string}|null Null when the file was refused.
	 */
	private function tryCopy(File $file, DocumentCopyInto $into): ?array {
		$run = $into->run;
		$fileId = (int)$file->getId();
		try {
			$versions = $this->versionsToCarry(file: $file, run: $run);
			if ($versions === null) {
				$this->ledger->record(run: $run, entry: $this->ledger->refusedFile(fileId: $fileId, reason: 'earlier versions and a target that keeps none'));
				return null;
			}

			return $this->copyVerified(file: $file, versions: $versions, into: $into);
		} catch (\Throwable $e) {
			return $this->refuseCopy(file: $file, run: $run, error: $e);
		}
	}//end tryCopy()

	/**
	 * Record a file whose copy failed as refused, in the outcome and in the ledger.
	 *
	 * @param File        $file  The file that was not copied.
	 * @param DocumentCopyRun $run   The move run.
	 * @param \Throwable  $error Why the copy failed.
	 *
	 * @return null Always: the file is not copied.
	 *
	 * @spec exclude Private step of tryCopy(); the failure branch.
	 */
	private function refuseCopy(File $file, DocumentCopyRun $run, \Throwable $error): null {
		$run->outcome->refuse(reason: sprintf('%s: %s', $file->getPath(), $error->getMessage()));
		$this->ledger->record(run: $run, entry: $this->ledger->refusedFile(fileId: (int)$file->getId(), reason: $error->getMessage()));
		return null;
	}//end refuseCopy()

	/**
	 * Write the copy with its earlier versions and check every byte against the source.
	 *
	 * @param File             $file     The source file.
	 * @param list<object>     $versions The earlier versions to carry, oldest first.
	 * @param DocumentCopyInto $into     Where the copy goes, in the register's run.
	 *
	 * @return array{source: File, copy: File, sha: string} The source, its copy and the copy's SHA-256.
	 *
	 * @throws RuntimeException When the copy or one of its versions differs from its source.
	 */
	private function copyVerified(File $file, array $versions, DocumentCopyInto $into): array {
		$copy = $this->writeCopy(file: $file, versions: $versions, into: $into);
		$sha = DocumentStreamHash::sha256(stream: $file->fopen('r'));
		if ($sha !== DocumentStreamHash::sha256(stream: $copy->fopen('r'))) {
			throw new RuntimeException('the copy does not match its source (SHA-256)');
		}

		$this->verifyVersions(source: $versions, copy: $copy);
		return ['source' => $file, 'copy' => $copy, 'sha' => $sha];
	}//end copyVerified()

	/**
	 * Record a verified copy and map the source to it.
	 *
	 * @param DocumentCopyRun                                   $run      The register's run.
	 * @param array{source: File, copy: File, sha: string} $verified What copyVerified() returned.
	 *
	 * @return void
	 */
	private function recordVerifiedFile(DocumentCopyRun $run, array $verified): void {
		$fileId = (int)$verified['source']->getId();
		$reason = null;
		if (isset($run->withoutVersions[$fileId]) === true) {
			$reason = 'moved without its earlier versions';
		}

		$this->ledger->record(run: $run, entry: $this->ledger->verifiedFile(verified: $verified, reason: $reason));
		$run->map(pair: [$verified['source'], $verified['copy']], kind: DocumentReferenceMap::KIND_FILE);
		$run->outcome->files++;
	}//end recordVerifiedFile()

	/**
	 * The copy an earlier run verified, when it is still there.
	 *
	 * @param File             $file The source file.
	 * @param DocumentCopyInto $into Where its copy goes, in the register's run.
	 *
	 * @return File|null
	 */
	private function verifiedCopy(File $file, DocumentCopyInto $into): File|null {
		$row = ($into->run->rows[DocumentCopyRun::key(kind: DocumentMove::KIND_FILE, oldId: (int)$file->getId())] ?? null);
		if ($row === null || $row->getState() !== DocumentMove::STATE_VERIFIED || $row->getNewId() === null) {
			return null;
		}

		$copy = $into->parent->getFirstNodeById((int)$row->getNewId());
		if ($copy instanceof File === false) {
			return null;
		}

		return $copy;
	}//end verifiedCopy()

	/**
	 * The earlier versions to carry, oldest first; null when they stop the register.
	 *
	 * @param File            $file The source file.
	 * @param DocumentCopyRun $run  The register's run.
	 *
	 * @return list<object>|null
	 */
	private function versionsToCarry(File $file, DocumentCopyRun $run): ?array {
		$versions = $this->content->versions->versionsOf(file: $file);
		if ($versions === [] || $run->keepsVersions === true) {
			return $versions;
		}

		if ($run->allowWithoutVersions === false) {
			$run->outcome->refuse(reason: self::keepsNoneReason(file: $file, count: count($versions)));
			return null;
		}

		$run->withoutVersions[(int)$file->getId()] = (int)$file->getId();
		$run->outcome->notes[] = sprintf('%s: moved without its %d earlier versions.', $file->getPath(), count($versions));
		return [];
	}//end versionsToCarry()

	/**
	 * Why a file with earlier versions stops a register whose target keeps none.
	 *
	 * @param File $file  The file.
	 * @param int  $count Its earlier versions.
	 *
	 * @return string
	 */
	private static function keepsNoneReason(File $file, int $count): string {
		return sprintf(
			'%s: has %d earlier versions and the target keeps none; pass --without-earlier-versions to move without them.',
			$file->getPath(),
			$count
		);
	}//end keepsNoneReason()

	/**
	 * Write the earlier versions oldest first, then the current bytes.
	 *
	 * @param File             $file     The source file.
	 * @param list<object>     $versions The earlier versions, oldest first.
	 * @param DocumentCopyInto $into     Where the copy goes, in the register's run.
	 *
	 * @return File The copy.
	 */
	private function writeCopy(File $file, array $versions, DocumentCopyInto $into): File {
		$parent = $into->parent;
		$run = $into->run;
		$slot = new DocumentCopySlot(parent: $parent, name: $file->getName());
		$written = $this->writeVersions(slot: $slot, versions: $versions);
		$copy = $this->writeInto(slot: $slot, copy: $written['copy'], stream: $file->fopen('r'));
		foreach ($written['rows'] as $versionRow) {
			$this->ledger->record(run: $run, entry: $this->ledger->versionEntry(oldId: (int)$file->getId(), newId: (int)$copy->getId(), version: $versionRow));
			$run->outcome->versions++;
		}

		return $copy;
	}//end writeCopy()

	/**
	 * Write the earlier versions oldest first into the copy, starting from a node of that name an earlier run left.
	 *
	 * @param DocumentCopySlot $slot     The copy's folder and name.
	 * @param list<object>     $versions The earlier versions, oldest first.
	 *
	 * @return array{copy: Node|null, rows: list<array{time: int, sha: string}>}
	 */
	private function writeVersions(DocumentCopySlot $slot, array $versions): array {
		$copy = $slot->existing();
		$rows = [];
		foreach ($versions as $version) {
			$copy = $this->writeInto(slot: $slot, copy: $copy, stream: $this->content->versions->read(version: $version));
			$sha = DocumentStreamHash::sha256(stream: $this->content->versions->read(version: $version));
			$rows[] = ['time' => (int)$version->getTimestamp(), 'sha' => $sha];
		}

		return ['copy' => $copy, 'rows' => $rows];
	}//end writeVersions()

	/**
	 * Write bytes into the copy, creating it on the first write.
	 *
	 * @param DocumentCopySlot $slot   The copy's folder and name.
	 * @param Node|null        $copy   The copy so far, or a node of that name an earlier run left.
	 * @param resource         $stream The bytes.
	 *
	 * @return File
	 */
	private function writeInto(DocumentCopySlot $slot, ?Node $copy, $stream): File {
		if ($copy instanceof File === true) {
			$copy->putContent($stream);
			return $copy;
		}

		return $slot->create(stream: $stream);
	}//end writeInto()

	/**
	 * Check the copy's earlier versions against the source's, oldest first.
	 *
	 * @param list<object> $source The source's earlier versions, oldest first.
	 * @param File         $copy   The copy.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a version is missing or differs.
	 */
	private function verifyVersions(array $source, File $copy): void {
		if ($source === []) {
			return;
		}

		$copied = $this->content->versions->versionsOf(file: $copy);
		if (count($copied) < count($source)) {
			throw new RuntimeException(sprintf('%d of its %d earlier versions were kept by the target', count($copied), count($source)));
		}

		foreach ($source as $index => $version) {
			$this->assertVersionMatches(version: $version, copied: $copied[$index]);
		}
	}//end verifyVersions()

	/**
	 * Check one copied earlier version byte for byte against its source.
	 *
	 * @param object $version The source's earlier version.
	 * @param object $copied  The copy's version at the same place.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When they differ.
	 */
	private function assertVersionMatches(object $version, object $copied): void {
		$sourceSha = DocumentStreamHash::sha256(stream: $this->content->versions->read(version: $version));
		if ($sourceSha !== DocumentStreamHash::sha256(stream: $this->content->versions->read(version: $copied))) {
			throw new RuntimeException(sprintf(
				'the earlier version of %s does not match its source (SHA-256)',
				(new DateTime())->setTimestamp((int)$version->getTimestamp())->format('c')
			));
		}
	}//end assertVersionMatches()

	/**
	 * Count what a dry run would move and name what would stop it.
	 *
	 * @param Folder                                                          $folder A source folder.
	 * @param array{target: DocumentMoveTarget, outcome: DocumentMoveOutcome} $dryRun The target and run switches; the counts and refusals.
	 *
	 * @return void
	 */
	private function survey(Folder $folder, array $dryRun): void {
		$dryRun['outcome']->folders++;
		$this->shareCarrier->surveyShares(node: $folder, outcome: $dryRun['outcome']);
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof Folder === true) {
				$this->survey(folder: $child, dryRun: $dryRun);
				continue;
			}

			if ($child instanceof File === true) {
				$this->surveyFile(file: $child, dryRun: $dryRun);
			}
		}
	}//end survey()

	/**
	 * Count one file, its earlier versions and shares in a dry run, and name what would stop it.
	 *
	 * @param File                                                            $file   The file.
	 * @param array{target: DocumentMoveTarget, outcome: DocumentMoveOutcome} $dryRun The target and run switches; the counts and refusals.
	 *
	 * @return void
	 */
	private function surveyFile(File $file, array $dryRun): void {
		['target' => $target, 'outcome' => $outcome] = $dryRun;
		$outcome->files++;
		$versions = $this->surveyVersions(file: $file, dryRun: $dryRun);
		if ($target->keepsVersions === true) {
			foreach ($this->unreadableVersions(file: $file, versions: $versions) as $reason) {
				$outcome->refuse(reason: $reason);
			}
		}

		$this->shareCarrier->surveyShares(node: $file, outcome: $outcome);
	}//end surveyFile()

	/**
	 * Count a file's earlier versions in a dry run, refusing them when the target keeps none and they are not left behind.
	 *
	 * @param File                                                            $file   The file.
	 * @param array{target: DocumentMoveTarget, outcome: DocumentMoveOutcome} $dryRun The target and run switches; the counts and refusals.
	 *
	 * @return list<object> The file's earlier versions.
	 */
	private function surveyVersions(File $file, array $dryRun): array {
		['target' => $target, 'outcome' => $outcome] = $dryRun;
		$versions = $this->content->versions->versionsOf(file: $file);
		$count    = count($versions);
		$outcome->versions += $count;
		if ($count > 0 && $target->keepsVersions === false && $target->options->withoutVersions === false) {
			$outcome->refuse(reason: sprintf('%s: has %d earlier versions and the target keeps none.', $file->getPath(), $count));
		}

		return $versions;
	}//end surveyVersions()

	/**
	 * Name each earlier version a move would carry but cannot read, so the dry run shows it.
	 *
	 * @param File         $file     The file.
	 * @param list<object> $versions Its earlier versions.
	 *
	 * @return list<string> One refusal per unreadable version, in order.
	 */
	private function unreadableVersions(File $file, array $versions): array {
		$reasons = [];
		foreach ($versions as $version) {
			try {
				$stream = $this->content->versions->read(version: $version);
				fclose($stream);
			} catch (\Throwable $e) {
				$reasons[] = sprintf('%s: %s', $file->getPath(), $e->getMessage());
			}
		}

		return $reasons;
	}//end unreadableVersions()

	/**
	 * Collect the paths of the nodes in a tree that have no switched copy, each before its children.
	 *
	 * @param Folder           $folder   The tree.
	 * @param array<int, true> $switched Old node ids with a switched copy.
	 *
	 * @return list<string>
	 */
	private function collectUnmapped(Folder $folder, array $switched): array {
		$unmapped = [];
		foreach ($folder->getDirectoryListing() as $child) {
			if (isset($switched[(int)$child->getId()]) === false) {
				$unmapped[] = $child->getPath();
			}

			if ($child instanceof Folder === true) {
				array_push($unmapped, ...$this->collectUnmapped(folder: $child, switched: $switched));
			}
		}

		return $unmapped;
	}//end collectUnmapped()

	/**
	 * A register's folder, or null when it has none on the current root.
	 *
	 * @param Register $register The register.
	 *
	 * @return Folder|null
	 */
	private function registerFolder(Register $register): ?Folder {
		$folder = $register->getFolder();
		if (is_string($folder) === false || ctype_digit($folder) === false) {
			return null;
		}

		$node = $this->home()->getFirstNodeById((int)$folder);
		if ($node instanceof Folder === false) {
			return null;
		}

		return $node;
	}//end registerFolder()

	/**
	 * Every register, in system context.
	 *
	 * @return list<Register>
	 */
	private function allRegisters(): array {
		return array_values($this->records->registers->findAll(_multitenancy: false));
	}//end allRegisters()

	/**
	 * A name in the home, suffixed when it is taken.
	 *
	 * @param string $name   The wanted name.
	 * @param string $parent The parent path in the home, with trailing slash, or empty.
	 *
	 * @return string
	 */
	private function freeName(string $name, string $parent): string {
		$candidate = $name;
		$suffix = 2;
		while ($this->home()->nodeExists($parent . $candidate) === true) {
			$candidate = sprintf('%s %d', $name, $suffix);
			$suffix++;
		}

		return $candidate;
	}//end freeName()

	/**
	 * The openregister account's home.
	 *
	 * @return Folder
	 */
	private function home(): Folder {
		return $this->platform->rootFolder->getUserFolder(DocumentStore::ACCOUNT);
	}//end home()
}//end class
