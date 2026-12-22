/** Files chosen for a transfer (§5.18), folders included, with their relative path. */

export const MAX_FILES = 500;

export interface PickedFile {
  file: File;
  /** "Rushes/A001.mov" for a file inside a dropped folder, else its name */
  path: string;
}

/** Files of an <input type="file" multiple> or <input webkitdirectory>. */
export function fromInput(files: FileList | File[]): PickedFile[] {
  return Array.from(files).map((file) => ({ file, path: file.webkitRelativePath || file.name }));
}

/** Files and folders dropped on the page, folders walked recursively. */
export async function fromDrop(data: DataTransfer): Promise<PickedFile[]> {
  const entries = Array.from(data.items)
    .filter((item) => item.kind === 'file')
    .map((item) => item.webkitGetAsEntry?.() ?? null);
  if (entries.length === 0 || entries.some((entry) => entry === null)) {
    // No entry API (older browsers): plain files only.
    return fromInput(data.files);
  }
  const out: PickedFile[] = [];
  for (const entry of entries as FileSystemEntry[]) {
    await walk(entry, '', out);
  }
  return out;
}

async function walk(entry: FileSystemEntry, prefix: string, out: PickedFile[]): Promise<void> {
  if (out.length > MAX_FILES) return;
  if (entry.isFile) {
    const file = await new Promise<File>((resolve, reject) => (entry as FileSystemFileEntry).file(resolve, reject));
    if (!isJunk(entry.name)) out.push({ file, path: prefix + entry.name });
    return;
  }
  if (!entry.isDirectory) return;
  const reader = (entry as FileSystemDirectoryEntry).createReader();
  // readEntries gives the entries in batches: read until it returns none.
  for (;;) {
    const batch = await new Promise<FileSystemEntry[]>((resolve, reject) => reader.readEntries(resolve, reject));
    if (batch.length === 0) break;
    for (const child of batch) {
      await walk(child, `${prefix}${entry.name}/`, out);
    }
  }
}

/** Files the systems leave in folders, never worth sending. */
export function isJunk(name: string): boolean {
  return name === '.DS_Store' || name === 'Thumbs.db' || name === 'desktop.ini' || name.startsWith('._');
}

/** Adds files to a selection, without the same path twice (the newest wins). */
export function merge(current: PickedFile[], added: PickedFile[]): PickedFile[] {
  const byPath = new Map(current.map((p) => [p.path.toLowerCase(), p]));
  for (const p of added) {
    if (!isJunk(p.file.name)) byPath.set(p.path.toLowerCase(), p);
  }
  return [...byPath.values()];
}

/** Title shown before one is typed: the folder sent whole, else "first file and N others". */
export function defaultTitle(files: PickedFile[]): string {
  if (files.length === 0) return '';
  const first = files[0]!.path;
  const top = first.split('/')[0]!;
  if (first.includes('/') && files.every((f) => f.path.startsWith(`${top}/`))) return top;
  const name = first.split('/').pop()!;
  const others = files.length - 1;
  return others === 0 ? name : `${name} et ${others} ${others === 1 ? 'autre' : 'autres'}`;
}
