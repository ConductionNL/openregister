/* eslint-disable */
import { useDropZone, useFileDialog } from '@vueuse/core'
import { ref, computed } from 'vue'
import { objectStore } from '../store/store.js'

/**
 * Copy a file from its binary data, keeping name, type and modification time.
 *
 * @param {File} file The file.
 * @return {File} The copy.
 */
function copyFile(file) {
	return new File([file], file.name, {
		type: file.type,
		lastModified: file.lastModified,
	})
}

/**
 * Copy a file and mark it pending, with tags and status as defined
 * (writable, enumerable, not configurable) properties.
 *
 * @param {File} file The file.
 * @param {Array} tags The tags to attach.
 * @return {File} The pending copy.
 */
function pendingCopy(file, tags) {
	const newFile = copyFile(file)
	Object.defineProperty(newFile, 'tags', {
		value: tags,
		writable: true,
		enumerable: true,
	})
	Object.defineProperty(newFile, 'status', {
		value: 'pending',
		writable: true,
		enumerable: true,
	})
	return newFile
}

/**
 * Copy a file and mark it pending, with tags and status as plain properties.
 *
 * @param {File} file The file.
 * @param {Array} tags The tags to attach.
 * @return {File} The pending copy.
 */
function assignedPendingCopy(file, tags) {
	const newFile = copyFile(file)
	newFile.tags = tags
	newFile.status = 'pending'
	return newFile
}

/**
 * The accepted data types as a list, or null when every type is accepted.
 *
 * @param {string|Array<string>|undefined} allowedFileTypes One type or a list.
 * @return {Array<string>|null} The list.
 */
function typeList(allowedFileTypes) {
	if (!allowedFileTypes) {
		return null
	}
	return Array.isArray(allowedFileTypes) ? allowedFileTypes : [allowedFileTypes]
}

/**
 * The file dialog's accept string for the accepted data types.
 *
 * @param {Array<string>|null} dataTypes The accepted types, or null for all.
 * @return {string} The types joined by commas, or '*'.
 */
function acceptOf(dataTypes) {
	return Array.isArray(dataTypes) ? dataTypes.join(',') : '*'
}

/**
 * The list without the file of this name, or null when none is left.
 *
 * @param {Array<File>} list The files.
 * @param {string} name The name of the file to remove.
 * @return {Array<File>|null} The remaining files.
 */
function withoutFile(list, name) {
	const rest = list.filter((file) => file.name !== name)
	return rest.length > 0 ? rest : null
}

/**
 * The selected-files state: the list, the tags new files get, and what a drop does to it.
 *
 * @param {object} options The composable's options.
 * @param {boolean} options.allowMultiple Whether more than one file may be selected.
 * @param {Function} [options.onFileDrop] Called after a drop.
 * @param {Function} [options.onFileSelect] Called after a drop.
 * @return {object} The list ref and its handlers.
 */
function useSelectedFiles({ allowMultiple, onFileDrop, onFileSelect }) {
	const filesList = ref(null)
	let tags = []
	const setTags = (_tags) => {
		tags = _tags
	}

	// Append dropped files not yet in the list, or start a new list
	const merge = (files) => {
		const kept = filesList.value
		if (kept?.length > 0) {
			const added = files.filter(
				(file) => !kept.some((f) => f.name === file.name),
			)
			return [...kept, ...added.map((file) => pendingCopy(file, tags))]
		}
		return Array.from(files, (file) => pendingCopy(file, tags))
	}

	// The file list after a drop
	const select = (files) => {
		const list =
			files instanceof FileList
				? Array.from(files, (file) => assignedPendingCopy(file, tags))
				: files
		if (!allowMultiple) {
			return list.length > 1 ? [list[0]] : list
		}
		return merge(list)
	}

	// Handling of files drop
	const onDrop = (files) => {
		if (!files || files.length === 0) {
			return
		}
		filesList.value = select(files)
		onFileDrop && onFileDrop()
		onFileSelect && onFileSelect()
	}

	const reset = (name = null) => {
		filesList.value = name ? withoutFile(filesList.value, name) : null
	}
	const setFiles = (files) => {
		filesList.value = files
		objectStore.setAttachmentFile(null)
	}

	return { filesList, onDrop, reset, setFiles, setTags }
}

/**
 * Set up the file dialog and hand its picked files to `onDrop`.
 *
 * @spec exclude Generic file-picker plumbing.
 * @param {object} args `{ accept, multiple, onDrop }`.
 * @return {{open: Function}} The dialog opener.
 */
function openFileDialog({ accept, multiple, onDrop }) {
	const { onChange, open } = useFileDialog({ accept, multiple })
	onChange((fileList) => onDrop(fileList))
	return { open }
}

/**
 * Set up the drop zone and the file dialog, both handing their files to `onDrop`.
 *
 * @spec exclude Generic file-picker plumbing.
 * @param {object} dropzone The drop zone element ref.
 * @param {object} dialog `{ accept, multiple, onDrop }`.
 * @return {{isOverDropZone: object, openFileUpload: Function}} The drop state and the dialog opener.
 */
function usePicker(dropzone, dialog) {
	const { isOverDropZone } = useDropZone(dropzone, {
		dataTypes: '*',
		onDrop: dialog.onDrop,
	})
	const { open } = openFileDialog(dialog)
	return { isOverDropZone, openFileUpload: open }
}

/**
 * File selection composable
 * @param {Array} options
 *
 * Special thanks to Github user adamreisnz for creating most of this file
 * https://github.com/adamreisnz
 * https://github.com/vueuse/vueuse/issues/4085
 *
 * @spec exclude Upstream-derived VueUse dropzone/file-dialog wrapper; generic file-picker plumbing not tied to a register-data contract.
 */
export function useFileSelection(options) {
	const { dropzone, allowMultiple, allowedFileTypes } = options
	const dataTypes = computed(() => typeList(allowedFileTypes))
	const accept = computed(() => acceptOf(dataTypes.value))
	const { filesList, onDrop, reset, setFiles, setTags } = useSelectedFiles(options)
	const picker = usePicker(dropzone, {
		accept: accept.value,
		multiple: allowMultiple,
		onDrop,
	})

	return { ...picker, files: filesList, reset, setFiles, setTags }
}
