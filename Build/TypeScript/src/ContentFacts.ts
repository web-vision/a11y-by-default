import type { ContentFacts, ImageFact, TableFact } from './types';

export interface HeadingIndexEntry {
  text: string;
  contentElementUid: number;
}

export interface LinkIndexEntry {
  text: string;
  href: string;
  contentElementUid: number;
}

export interface ImageIndexEntry extends ImageFact {
  contentElementUid: number;
}

export interface TableIndexEntry extends TableFact {
  contentElementUid: number;
}

export interface ContentFactsIndex {
  headings: HeadingIndexEntry[];
  links: LinkIndexEntry[];
  images: ImageIndexEntry[];
  tables: TableIndexEntry[];
  /** Every content element of the scanned page, also those without any of the facts above. */
  contentElementUids: ReadonlySet<number>;
  /** The stored texts per content element, for those that have any. */
  storedMarkup: ReadonlyMap<number, readonly string[]>;
  /** The content elements of the page that output raw HTML. */
  rawMarkupUids?: ReadonlySet<number>;
}

export const EMPTY_CONTENT_FACTS_INDEX: ContentFactsIndex = {
  headings: [],
  links: [],
  images: [],
  tables: [],
  contentElementUids: new Set(),
  storedMarkup: new Map(),
  rawMarkupUids: new Set(),
};

export function buildContentFactsIndex(facts: ContentFacts): ContentFactsIndex {
  const contentElementUids = new Set<number>();
  const storedMarkup = new Map<number, readonly string[]>();
  const rawMarkupUids = new Set<number>();
  const index: ContentFactsIndex = {
    headings: [],
    links: [],
    images: [],
    tables: [],
    contentElementUids,
    storedMarkup,
    rawMarkupUids,
  };

  for (const [uidKey, elementFacts] of Object.entries(facts)) {
    const contentElementUid = Number(uidKey);
    contentElementUids.add(contentElementUid);
    if (elementFacts.rawMarkup === true) {
      rawMarkupUids.add(contentElementUid);
    }
    elementFacts.headings.forEach((heading) => index.headings.push({ text: heading.text, contentElementUid }));
    elementFacts.links.forEach((link) => index.links.push({ text: link.text, href: link.href, contentElementUid }));
    elementFacts.images.forEach((image) => index.images.push({ ...image, contentElementUid }));
    elementFacts.tables.forEach((table) => index.tables.push({ ...table, contentElementUid }));
    if (elementFacts.markup !== undefined && elementFacts.markup.length > 0) {
      storedMarkup.set(contentElementUid, elementFacts.markup);
    }
  }

  return index;
}

export function normalizeText(text: string): string {
  return text.trim().replace(/\s+/g, ' ').toLowerCase();
}
