import { resolve } from 'node:path';
import * as pagefind from 'pagefind';

// Runs after astro build: indexes every page that marks its body as indexable
// (one index per language) and bundles the search dialog's lazily loaded module.
const root = resolve('dist');
const fail = (step: string, errors: string[]) => {
  if (!errors.length) return;
  console.error(`Search ${step} failed:\n${errors.join('\n')}`);
  process.exit(1);
};

const { index, errors } = await pagefind.createIndex({ excludeSelectors: ['.proof', 'svg'] });
fail('index', errors);
// One page after another in path order: with addDirectory the file system's
// listing order leaks into the index files, which must be the same on every
// build (the CI parity job compares builds byte for byte).
const files = [...new Bun.Glob('**/*.html').scanSync(root)].sort();
for (const file of files) {
  const url = '/' + file.replace(/(^|\/)index\.html$/, '$1');
  fail(`indexing ${file}`, (await index!.addHTMLFile({ url, content: await Bun.file(`${root}/${file}`).text() })).errors);
}
fail('writing', (await index!.writeFiles({ outputPath: `${root}/pagefind` })).errors);
await pagefind.close();

await Bun.build({ entrypoints: ['src/search/dialog.ts'], outdir: root, naming: 'search.js', target: 'browser', format: 'esm', minify: true });
console.log(`Search: ${files.length} pages read, dialog module bundled.`);
