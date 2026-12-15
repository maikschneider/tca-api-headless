// Portable Text as DOM nodes for the browser side of forms, built element by
// element: text reaches the page as text only, never as markup of the editor.
import type { components } from '../api/schema';

type Item = components['schemas']['PortableText'][number];
type Inline = components['schemas']['PortableTextInline'];
type Table = components['schemas']['PortableTextTable'];

const DECORATORS: Record<string, string> = { strong: 'strong', em: 'em', underline: 'u', 'strike-through': 's', sup: 'sup', sub: 'sub', code: 'code' };

export function portableText(blocks: Item[]): HTMLElement[] {
  const nodes: HTMLElement[] = [];
  // The open lists, the one of level n at index n - 1.
  const lists: HTMLElement[] = [];
  for (const block of blocks) {
    if (block._type === 'code') {
      lists.length = 0;
      const code = document.createElement('code');
      if (block.language !== undefined) code.className = `language-${block.language}`;
      code.textContent = block.code;
      const pre = document.createElement('pre');
      pre.append(code);
      nodes.push(pre);
      continue;
    }
    if (block._type === 'table') {
      lists.length = 0;
      nodes.push(table(block));
      continue;
    }
    if (block.listItem === undefined) {
      lists.length = 0;
      const element = document.createElement(block.style === 'normal' ? 'p' : block.style);
      element.append(...spans(block));
      nodes.push(element);
      continue;
    }
    const tag = block.listItem === 'number' ? 'OL' : 'UL';
    const level = Math.max(1, block.level ?? 1);
    lists.length = Math.min(lists.length, level);
    // A list of the other kind on the same level is a new list.
    if (lists.length === level && lists[level - 1].tagName !== tag) {
      lists.length = level - 1;
    }
    while (lists.length < level) {
      const list = document.createElement(tag);
      const parent = lists.at(-1);
      if (parent === undefined) {
        nodes.push(list);
      } else {
        (parent.lastElementChild ?? parent.appendChild(document.createElement('li'))).append(list);
      }
      lists.push(list);
    }
    const item = document.createElement('li');
    item.append(...spans(block));
    lists[level - 1].append(item);
  }

  return nodes;
}

// Header rows in thead, the others in tbody; header cells of a header row head
// their column, the others their row.
function table(block: Table): HTMLTableElement {
  const element = document.createElement('table');
  if (block.caption !== undefined) element.createCaption().append(...spans(block.caption));
  for (const header of [true, false]) {
    const rows = block.rows.filter((row) => row.header === header);
    if (rows.length === 0) continue;
    const section = header ? element.createTHead() : element.createTBody();
    for (const row of rows) {
      const tr = section.insertRow();
      for (const cell of row.cells) {
        const td = document.createElement(cell.header ? 'th' : 'td');
        if (cell.header) td.scope = header ? 'col' : 'row';
        if (cell.colSpan > 1) td.colSpan = cell.colSpan;
        if (cell.rowSpan > 1) td.rowSpan = cell.rowSpan;
        td.append(...spans(cell));
        tr.append(td);
      }
    }
  }

  return element;
}

// The children of a block, table cell or caption: their text with line
// breaks, wrapped in their decorators and links.
export function spans(block: Inline): Node[] {
  const links = new Map(block.markDefs.map((link) => [link._key, link]));
  return block.children.map((span) => {
    let node: Node = lines(span.text);
    for (const mark of span.marks) {
      const link = links.get(mark);
      let element: HTMLElement;
      if (link !== undefined) {
        // The API sends only http(s), mailto and tel URLs; anything else stays text.
        if (!/^(https?|mailto|tel):/i.test(link.href)) continue;
        const anchor = document.createElement('a');
        anchor.href = link.href;
        if (link.target !== null) {
          anchor.target = link.target;
          anchor.rel = 'noopener';
        }
        if (link.title !== null) anchor.title = link.title;
        element = anchor;
      } else if (mark in DECORATORS) {
        element = document.createElement(DECORATORS[mark]);
      } else {
        continue;
      }
      element.append(node);
      node = element;
    }
    return node;
  });
}

function lines(text: string): DocumentFragment {
  const fragment = document.createDocumentFragment();
  text.split('\n').forEach((line, index) => {
    if (index > 0) fragment.append(document.createElement('br'));
    fragment.append(line);
  });
  return fragment;
}
