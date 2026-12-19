/** A part of a text, marked if it is one of the search words. */
export interface TextPart {
  text: string;
  marked: boolean;
}

// indexed_search matches a word as part of an indexed word, case-insensitively,
// so every occurrence inside the text is marked.
export function highlight(text: string, words: string[]): TextPart[] {
  const escaped = words.filter((word) => word !== '').map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
  if (escaped.length === 0) {
    return [{ text, marked: false }];
  }

  return text
    .split(new RegExp(`(${escaped.join('|')})`, 'giu'))
    .filter((part) => part !== '')
    .map((part) => ({ text: part, marked: words.includes(part.toLowerCase()) }));
}
