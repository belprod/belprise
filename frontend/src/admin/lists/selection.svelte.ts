/** Checked rows of a list, for the grouped actions (3.3). */
export class Selection {
  ids = $state<number[]>([]);

  get size(): number {
    return this.ids.length;
  }

  has(id: number): boolean {
    return this.ids.includes(id);
  }

  toggle(id: number): void {
    this.ids = this.has(id) ? this.ids.filter((x) => x !== id) : [...this.ids, id];
  }

  /** Keeps only what is still listed (after a search or a reload). */
  keep(visible: number[]): void {
    const set = new Set(visible);
    if (this.ids.some((id) => !set.has(id))) this.ids = this.ids.filter((id) => set.has(id));
  }

  setAll(ids: number[], on: boolean): void {
    this.ids = on ? [...new Set([...this.ids, ...ids])] : this.ids.filter((id) => !ids.includes(id));
  }

  clear(): void {
    this.ids = [];
  }
}
