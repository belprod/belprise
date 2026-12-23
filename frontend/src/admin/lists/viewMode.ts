/** List or thumbnails, remembered per list in this browser (3.3); list by default. */
export type ViewMode = 'list' | 'grid';

const PREFIX = 'belprise.view.';

export function readViewMode(list: string, storage: Pick<Storage, 'getItem'> | null = safeStorage()): ViewMode {
  return storage?.getItem(PREFIX + list) === 'grid' ? 'grid' : 'list';
}

export function saveViewMode(list: string, mode: ViewMode, storage: Pick<Storage, 'setItem'> | null = safeStorage()): void {
  try {
    storage?.setItem(PREFIX + list, mode);
  } catch {
    // Private browsing: the choice lasts for the page only.
  }
}

function safeStorage(): Storage | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage;
  } catch {
    return null;
  }
}
