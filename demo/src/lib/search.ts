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

  // With one capturing group, split() puts the matches at the odd indexes.
  return text
    .split(new RegExp(`(${escaped.join('|')})`, 'giu'))
    .map((part, index) => ({ text: part, marked: index % 2 === 1 }))
    .filter((part) => part.text !== '');
}
