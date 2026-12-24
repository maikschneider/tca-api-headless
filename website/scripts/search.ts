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
const added = await index!.addDirectory({ path: root });
fail('indexing', added.errors);
fail('writing', (await index!.writeFiles({ outputPath: `${root}/pagefind` })).errors);
await pagefind.close();

const bundle = await Bun.build({ entrypoints: ['src/search/dialog.ts'], outdir: root, naming: 'search.js', target: 'browser', format: 'esm', minify: true });
if (!bundle.success) fail('bundle', bundle.logs.map(String));
console.log(`Search: ${added.page_count} pages indexed, dialog module bundled.`);
