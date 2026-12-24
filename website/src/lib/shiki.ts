import type { ElementContent } from 'hast';
import type { ShikiTransformer, ThemeRegistration } from 'shiki';
import { codeRuns } from './wrap';

// Wrapped lines hang below their own indentation, so nesting stays readable.
export const hangingIndent = (code: string): ShikiTransformer => {
  const indents = code.split('\n').map((line) => line.length - line.trimStart().length);
  return {
    line(node, line) {
      if (indents[line - 1]) node.properties.style = `--indent:${indents[line - 1]}ch`;
    },
  };
};

// Tokens wrap like Wrap.astro: between words and after slashes.
const wbr: ElementContent = { type: 'element', tagName: 'wbr', properties: {}, children: [] };
const runs = (text: string): ElementContent[] => codeRuns(text).flatMap((run): ElementContent[] => /^\s/.test(run)
  ? [{ type: 'text', value: run }]
  : [{ type: 'element', tagName: 'span', properties: { class: 'run' }, children: [{ type: 'text', value: run }] }, ...(run.endsWith('/') ? [wbr] : [])]);

export const wrapRuns: ShikiTransformer = {
  span(node) {
    node.children = node.children.flatMap((child) => child.type === 'text' ? runs(child.value) : [child]);
  },
};

// Proof tokens by role: ink for structure, process blue for strings, magenta
// for numbers and literals, cyan for type names, muted punctuation, keywords
// and comments. Proof red stays reserved for marks. The theme only assigns the
// roles, as marker colours; base.css colours them in both schemes. A class per
// token instead of two inline colours keeps the proofs, most of every page, small.
const roles = ['ink', 'soft', 'value', 'literal', 'type', 'comment'] as const;
const role = Object.fromEntries(roles.map((name, index) => [name, `#00000${index}`])) as Record<(typeof roles)[number], string>;
const marker = /(?:^|;)\s*color:\s*#00000(\d)\s*(?:;|$)/i;

export const proofTheme: ThemeRegistration = {
  name: 'proof-theme',
  type: 'light',
  colors: { 'editor.background': '#00000000', 'editor.foreground': role.ink },
  tokenColors: [
    { settings: { foreground: role.ink } },
    { scope: ['punctuation', 'meta.brace', 'keyword.operator', 'meta.structure.dictionary.json punctuation'], settings: { foreground: role.soft } },
    { scope: ['string', 'string.quoted', 'string.template'], settings: { foreground: role.value } },
    { scope: ['constant.numeric', 'constant.language'], settings: { foreground: role.literal } },
    { scope: ['support.type.property-name', 'support.type.property-name.json', 'meta.object-literal.key', 'variable.other.property'], settings: { foreground: role.ink } },
    { scope: ['entity.name.type'], settings: { foreground: role.type } },
    { scope: ['keyword', 'storage', 'storage.type', 'storage.modifier', 'support.type.primitive', 'support.type.builtin'], settings: { foreground: role.soft } },
    { scope: ['comment', 'punctuation.definition.comment'], settings: { foreground: role.comment } },
  ],
};

export const tokenRoles: ShikiTransformer = {
  pre(node) {
    node.properties.style = String(node.properties.style ?? '').replace(marker, ';');
  },
  span(node) {
    const style = String(node.properties.style ?? '');
    const index = marker.exec(style)?.[1];
    if (style && index === undefined) throw new Error(`Proof token without a role: ${style}`);
    delete node.properties.style;
    if (index) this.addClassToHast(node, `tk-${roles[Number(index)]}`);
  },
};
